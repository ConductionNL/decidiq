<?php

/**
 * Decidiq MCP Meeting Gate
 *
 * Single entry point for the "load a meeting and prove the caller may touch
 * it" step that every meeting-scoped MCP tool performs before doing work.
 *
 * @category Mcp
 * @package  OCA\Decidiq\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mcp-tools/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Mcp;

use OCA\Decidiq\Kernel\Contracts\ParticipantResolverInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Loads a meeting and enforces per-object authorisation for MCP tools.
 *
 * Extracted from DecidiqToolProvider so the argument -> load -> not_found ->
 * authorise ladder is written once instead of three times, and so the
 * authorisation helpers stay a testable unit of their own.
 *
 * Auth design (OWASP A01:2021 / ADR-005):
 * - isChairOrAdmin() / isParticipantOrAdmin() return bool — they do NOT return
 *   true unconditionally and are NOT wrapped in catch(\Throwable).
 * - isAdmin() uses IGroupManager::isAdmin() (NC system admin) as the admin gate.
 *
 * @psalm-api Reached through McpMeetingTools and McpActionItemTools, which DecidiqToolProvider dispatches to by tool id.
 *
 * @spec openspec/specs/mcp-tools/spec.md
 */
class McpMeetingGate {

	/**
	 * Resolves which meetings the caller may see when scope=all.
	 *
	 * @var McpMeetingScopeResolver
	 */
	private readonly McpMeetingScopeResolver $scopeResolver;

	/**
	 * Constructor for the McpMeetingGate.
	 *
	 * @param IUserSession $userSession The current user session
	 * @param IGroupManager $groupManager The group manager (for admin checks)
	 * @param LoggerInterface $logger The PSR-3 logger
	 * @param ParticipantResolverInterface $participantResolver Participant resolver for meeting-based access checks
	 * @param McpSourceFormatter $formatter Builds the error envelopes
	 * @param McpArgumentValidator $validator Validates the meetingUuid argument
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
		private readonly ParticipantResolverInterface $participantResolver,
		private readonly McpSourceFormatter $formatter,
		private readonly McpArgumentValidator $validator,
		private readonly ObjectServiceInterface $objectService,
	) {
		$this->scopeResolver = new McpMeetingScopeResolver(
			objectService: $objectService,
			groupManager: $groupManager,
			logger: $logger
		);

	}//end __construct()

	/**
	 * Nextcloud UID of the current caller, or an empty string when anonymous.
	 *
	 * @return string The caller UID.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function currentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end currentUserId()

	/**
	 * The forbidden envelope for a caller without a session user.
	 *
	 * Tools that scope their results by the caller use this to refuse instead
	 * of running an unscoped query.
	 *
	 * @return array<string, mixed>|null The error envelope, or null when a user is signed in.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function signedOutError(): ?array {
		if ($this->currentUserId() !== '') {
			return null;
		}

		return $this->formatter->error(code: 'forbidden', message: 'Sign in to use this tool.');
	}//end signedOutError()

	/**
	 * Return the set of meeting UUIDs the caller may see, or null for admins.
	 *
	 * @param string $userId Nextcloud UID of the caller
	 *
	 * @return array<string>|null Set of meeting UUIDs, or null for unrestricted admin.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function callerMeetingUuids(string $userId): ?array {
		return $this->scopeResolver->callerMeetingUuids(userId: $userId);
	}//end callerMeetingUuids()

	/**
	 * Validate, load and authorise a meeting in one step.
	 *
	 * On success returns `['meeting' => array, 'userId' => string, 'uuid' => string]`.
	 * On any failure returns `['error' => array]` carrying the MCP error envelope.
	 * Checks run in the documented order: missing argument, malformed UUID,
	 * then per-object authorisation (design D4). Only a system admin is told a
	 * meeting does not exist; anyone else gets the same forbidden answer for an
	 * unknown meeting as for one they may not see (REQ-DMCP-007).
	 *
	 * @param mixed $meetingUuid The raw meetingUuid argument
	 * @param string $requirement Either "chair" or "participant"
	 *
	 * @return array<string, mixed> Either the resolved meeting or an error envelope.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function authorise(mixed $meetingUuid, string $requirement): array {
		$argumentError = $this->validator->validateMeetingUuid(meetingUuid: $meetingUuid);
		if ($argumentError !== null) {
			return ['error' => $argumentError];
		}

		$uuid   = (string)$meetingUuid;
		$lookup = $this->meetingOrError(meetingUuid: $uuid);
		if (isset($lookup['error']) === true) {
			return $lookup;
		}

		$meeting = $lookup['meeting'];
		$userId  = $this->currentUserId();
		if ($meeting === null) {
			return ['error' => $this->unknownMeetingError(requirement: $requirement, userId: $userId)];
		}

		if ($this->isGranted(requirement: $requirement, meetingUuid: $uuid, meeting: $meeting, userId: $userId) === false) {
			return ['error' => $this->denialError(requirement: $requirement)];
		}

		return ['meeting' => $meeting, 'userId' => $userId, 'uuid' => $uuid];

	}//end authorise()

	/**
	 * The meeting (null when it does not exist), or the error a failed lookup answers with.
	 *
	 * @param string $meetingUuid The meeting UUID
	 *
	 * @return array{meeting?: array<string, mixed>|null, error?: array<string, mixed>} The meeting, or the error.
	 */
	private function meetingOrError(string $meetingUuid): array {
		try {
			return ['meeting' => $this->loadMeeting(meetingUuid: $meetingUuid)];
		} catch (DoesNotExistException) {
			// OpenRegister's find() throws for an unknown id instead of returning null.
			return ['meeting' => null];
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq MCP: meeting lookup failed',
				['meetingUuid' => $meetingUuid, 'exception' => $e->getMessage()]
			);
			return ['error' => $this->formatter->error(code: 'internal_error', message: 'Failed to load the meeting. See server log for details.')];
		}
	}//end meetingOrError()

	/**
	 * Fetch a meeting object from OpenRegister.
	 *
	 * @param string $meetingUuid The meeting UUID
	 *
	 * @return array<string, mixed>|null The meeting data, or null when absent.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function loadMeeting(string $meetingUuid): ?array {
		$meetingEntity = $this->objectService->find(id: $meetingUuid, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		if ($meetingEntity === null) {
			return null;
		}

		return $meetingEntity->jsonSerialize();
	}//end loadMeeting()

	/**
	 * Check whether the calling user is the meeting chair or a system admin.
	 *
	 * Auth design (OWASP A01:2021 / ADR-005):
	 * - The chair is identified by the 'chair' field in the meeting object.
	 * - Admin is resolved via IGroupManager::isAdmin() (NC system admin group).
	 * - This helper MUST actually run — it does not return true unconditionally.
	 *
	 * @param array<string, mixed> $meeting The meeting data array
	 * @param string $userId The calling user ID
	 *
	 * @return bool True when the user is authorised.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function isChairOrAdmin(array $meeting, string $userId): bool {
		$verdict = $this->blankOrAdminVerdict(userId: $userId);
		if ($verdict !== null) {
			return $verdict;
		}

		$chairUserId = $meeting['chair'] ?? null;
		if ($chairUserId !== null && (string)$chairUserId === $userId) {
			return true;
		}

		return false;
	}//end isChairOrAdmin()

	/**
	 * Check whether the calling user is a participant of the meeting or a system admin.
	 *
	 * Auth design (OWASP A01:2021 / ADR-005):
	 * - Participation is resolved through the canonical schema path
	 *   meeting -> governanceBody -> participants (ParticipantResolver), because
	 *   the meeting object's own `participants` array is unreliable.
	 * - Admin is resolved via IGroupManager::isAdmin() (NC system admin group).
	 * - This helper MUST actually run — it does not return true unconditionally.
	 *
	 * @param string $meetingUuid The meeting UUID
	 * @param string $userId The calling user ID
	 *
	 * @return bool True when the user is authorised.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function isParticipantOrAdmin(string $meetingUuid, string $userId): bool {
		$verdict = $this->blankOrAdminVerdict(userId: $userId);
		if ($verdict !== null) {
			return $verdict;
		}

		return $this->participantResolver->isParticipant(
			meetingId: $meetingUuid,
			nextcloudUid: $userId,
		);

	}//end isParticipantOrAdmin()

	/**
	 * The verdict that needs no meeting: false for an empty user id, true for a system admin, null otherwise.
	 *
	 * @param string $userId The calling user ID
	 *
	 * @return bool|null The verdict, or null when the meeting decides.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function blankOrAdminVerdict(string $userId): ?bool {
		if ($userId === '') {
			return false;
		}

		if ($this->isAdmin(userId: $userId) === true) {
			return true;
		}

		return null;
	}//end blankOrAdminVerdict()

	/**
	 * Check whether the user is a Nextcloud system administrator.
	 *
	 * @param string $userId The Nextcloud user ID
	 *
	 * @return bool True when the user is a system admin.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function isAdmin(string $userId): bool {
		return $this->groupManager->isAdmin($userId);
	}//end isAdmin()

	/**
	 * Dispatch to the authorisation helper the requirement names.
	 *
	 * @param string $requirement Either "chair" or "participant"
	 * @param string $meetingUuid The meeting UUID
	 * @param array<string, mixed> $meeting The meeting data array
	 * @param string $userId The calling user ID
	 *
	 * @return bool True when the user satisfies the requirement.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function isGranted(string $requirement, string $meetingUuid, array $meeting, string $userId): bool {
		return match ($requirement) {
			'chair' => $this->isChairOrAdmin(meeting: $meeting, userId: $userId),
			default => $this->isParticipantOrAdmin(meetingUuid: $meetingUuid, userId: $userId),
		};

	}//end isGranted()

	/**
	 * The answer for a meeting id that matches no meeting.
	 *
	 * @param string $requirement Either "chair" or "participant"
	 * @param string $userId The calling user ID
	 *
	 * @return array<string, mixed> The not_found envelope for a system admin, the forbidden envelope otherwise.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function unknownMeetingError(string $requirement, string $userId): array {
		if ($userId !== '' && $this->isAdmin(userId: $userId) === true) {
			return $this->formatter->error(code: 'not_found', message: 'Meeting not found.');
		}

		return $this->denialError(requirement: $requirement);

	}//end unknownMeetingError()

	/**
	 * The forbidden envelope when a requirement is not satisfied.
	 *
	 * @param string $requirement Either "chair" or "participant"
	 *
	 * @return array<string, mixed> The error envelope.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function denialError(string $requirement): array {
		return $this->formatter->error(
			code: 'forbidden',
			message: $this->denialMessage(requirement: $requirement)
		);

	}//end denialError()

	/**
	 * The message returned when a requirement is not satisfied.
	 *
	 * @param string $requirement Either "chair" or "participant"
	 *
	 * @return string The denial message.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function denialMessage(string $requirement): string {
		return match ($requirement) {
			'chair' => 'Only the chair or an admin can start this meeting.',
			default => 'You are not a participant of this meeting.',
		};

	}//end denialMessage()
}//end class
