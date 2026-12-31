<?php

/**
 * Decidiq Minutes Access Guard
 *
 * The two per-object authorisation questions every Minutes endpoint asks:
 * "may this caller act as chair/secretary on the linked meeting?" and "is this
 * caller a participant of it at all?".
 *
 * Extracted from MinutesController so the correction endpoints — which live in
 * MinutesCorrectionController — enforce the SAME guard implementation rather
 * than a copy. A duplicated authorisation check is a check that can silently
 * drift, so there is exactly one here.
 *
 * Fails CLOSED: an unresolvable meeting is 403 for every non-admin.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\MinutesAccessGuardInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUserSession;
use Override;

/**
 * Per-object authorisation for the Minutes endpoints. Fail-closed.
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 *
 * Declarative expression tried (object-access-contract): `{"meeting": {"$memberOf": {"schema":
 * "participant", "property": "meeting", "match": "nextcloudUserId", "where": {"role": {"$in": ["chair",
 * "secretary"]}}}}}` on minutes.
 * Why it fails:
 * - participant rows link to the governance body, not to the meeting, and a minutes record carries only its
 *   meeting, so the rule needs two hops (a minutes record -> meeting -> body) where `$memberOf` compares one
 *   property of the object itself.
 * - a participant without `nextcloudUserId` is matched on its owner, a fallback one `match` field cannot
 *   express.
 *
 * @psalm-api Reached through MinutesAccessGuardInterface, so psalm sees no caller of its public methods.
 */
class MinutesAccessGuard implements MinutesAccessGuardInterface {
	/**
	 * Constructor for MinutesAccessGuard.
	 *
	 * @param ObjectServiceInterface $objectService OR object service
	 * @param ParticipantResolver $participantResolver Role resolution
	 * @param IUserSession $userSession Current user session
	 * @param IGroupManager $groupManager Group manager for admin checks
	 *
	 * @return void
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ParticipantResolver $participantResolver,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {

	}//end __construct()

	/**
	 * Require chair, secretary, or NC admin authority on a Minutes record.
	 *
	 * Resolves the associated meeting via the minutes relations map and checks
	 * participant records for a chair or secretary role, mirroring
	 * AgendaController.
	 *
	 * @param string $minutesId UUID of the Minutes object
	 *
	 * @return JSONResponse|null Null if authorised, a 401/403 JSONResponse otherwise.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions/tasks.md#task-1
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	#[Override]
	public function requireChairOrAdmin(string $minutesId): ?JSONResponse {
		$userId = $this->currentUid();
		if ($userId === null) {
			return new JSONResponse(['message' => 'Unauthenticated.'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->groupManager->isAdmin($userId) === true) {
			return null;
		}

		return $this->chairOrSecretaryRefusal(minutesId: $minutesId, userId: $userId);

	}//end requireChairOrAdmin()

	/**
	 * Refuse a non-admin caller who is neither chair nor secretary of the minutes' meeting.
	 *
	 * @param string $minutesId The minutes record.
	 * @param string $userId    The signed-in caller.
	 *
	 * @return JSONResponse|null The 403, or null when the caller may act.
	 */
	private function chairOrSecretaryRefusal(string $minutesId, string $userId): ?JSONResponse {
		// A missing Minutes object is the caller's 404 to raise, not this
		// guard's 403 — return null so the action can produce it.
		$minutesEntity = $this->objectService->find(id: $minutesId, options: new ObjectFindOptions(register: 'decidiq', schema: 'minutes'));
		if ($minutesEntity === null) {
			return null;
		}

		$meetingId = $this->meetingIdFrom(minutes: $minutesEntity->jsonSerialize());
		if ($meetingId === null) {
			return self::forbidden(message: 'Forbidden: could not resolve meeting for authorisation.');
		}

		if ($this->participantResolver->hasRole(meetingId: $meetingId, nextcloudUid: $userId, roles: ['chair', 'secretary']) === true) {
			return null;
		}

		return self::forbidden(message: 'Forbidden: chair or secretary role required for this minutes record.');

	}//end chairOrSecretaryRefusal()

	/**
	 * A 403 with one message.
	 *
	 * @param string $message Why the caller is refused.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function forbidden(string $message): JSONResponse {
		return new JSONResponse(['message' => $message], Http::STATUS_FORBIDDEN);

	}//end forbidden()

	/**
	 * Require that the caller is a participant of the meeting linked to the
	 * Minutes record (any role), a chair/secretary, or an NC admin.
	 *
	 * Used by the correction-suggestion endpoint: per the resolution-minutes
	 * spec, every meeting participant may suggest corrections during review,
	 * while resolution of suggestions stays chair/secretary-gated. Fails
	 * CLOSED: an unresolvable meeting yields 403 for non-admins.
	 *
	 * @param string $minutesId UUID of the Minutes object
	 *
	 * @return JSONResponse|null Null if authorised, a 401/403 JSONResponse otherwise.
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	#[Override]
	public function requireParticipant(string $minutesId): ?JSONResponse {
		$userId = $this->currentUid();
		if ($userId === null) {
			return self::refusal(message: 'Unauthenticated.', status: Http::STATUS_UNAUTHORIZED);
		}

		if ($this->groupManager->isAdmin($userId) === true) {
			return null;
		}

		return $this->participantRefusal(minutesId: $minutesId, userId: $userId);

	}//end requireParticipant()

	/**
	 * Refuse a user who is not a participant of the minutes' meeting.
	 *
	 * @param string $minutesId UUID of the Minutes object
	 * @param string $userId    The Nextcloud user
	 *
	 * @return JSONResponse|null A 403 response, or null when the user may proceed
	 */
	private function participantRefusal(string $minutesId, string $userId): ?JSONResponse {
		$meetingId = $this->resolveMeetingId(minutesId: $minutesId);
		if ($meetingId === null) {
			return self::forbidden(message: 'Forbidden: could not resolve meeting for authorisation.');
		}

		if ($this->participantResolver->isParticipant(meetingId: $meetingId, nextcloudUid: $userId) === true) {
			return null;
		}

		return self::forbidden(message: 'Forbidden: meeting participation required to suggest corrections.');
	}//end participantRefusal()

	/**
	 * A refusal response with the given status.
	 *
	 * @param string $message The message
	 * @param int    $status  The HTTP status
	 *
	 * @return JSONResponse
	 */
	private static function refusal(string $message, int $status): JSONResponse {
		return new JSONResponse(['message' => $message], $status);
	}//end refusal()

	/**
	 * Resolve the linked meeting UUID from a Minutes record.
	 *
	 * @param string $minutesId UUID of the Minutes object
	 *
	 * @return string|null The meeting UUID, or null when not resolvable
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	public function resolveMeetingId(string $minutesId): ?string {
		$minutesEntity = $this->objectService->find(id: $minutesId, options: new ObjectFindOptions(register: 'decidiq', schema: 'minutes'));
		if ($minutesEntity === null) {
			return null;
		}

		return $this->meetingIdFrom(minutes: $minutesEntity->jsonSerialize());
	}//end resolveMeetingId()

	/**
	 * Resolve the acting user's UID.
	 *
	 * @return string|null The UID, or null when no user is signed in
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	private function currentUid(): ?string {
		return $this->userSession->getUser()?->getUID();
	}//end currentUid()

	/**
	 * Read the linked meeting UUID out of a serialised Minutes object.
	 *
	 * @param array<string,mixed> $minutes The serialised Minutes object
	 *
	 * @return string|null The meeting UUID, or null when not resolvable
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	private function meetingIdFrom(array $minutes): ?string {
		$meetingId = ($minutes['relations']['meeting'] ?? $minutes['meeting'] ?? null);
		if (is_array($meetingId) === true) {
			$meetingId = ($meetingId['id'] ?? null);
		}

		if (is_string($meetingId) === false || $meetingId === '') {
			return null;
		}

		return $meetingId;
	}//end meetingIdFrom()
}//end class
