<?php

/**
 * Decidiq Agenda Authorization Guard
 *
 * Answers the two authorization questions the agenda endpoints ask before they
 * do any work: "is there an authenticated user?" and "may this user act as
 * chair/secretary on this meeting (or is an instance admin)?".
 *
 * Extracted from AgendaController so the controller stays a thin REST surface:
 * the session, group-manager, participant-resolver and OpenRegister
 * object-service dependencies live here instead, keeping the controller inside
 * the PHPMD CouplingBetweenObjects budget. Behaviour, response bodies and
 * status codes are unchanged.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\AgendaAuthorizationGuardInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUserSession;
use Override;

/**
 * Authentication + chair/secretary authorization for the agenda endpoints.
 *
 * Every method returns null when the caller is allowed to proceed and a ready
 * JSONResponse when it is not, so callers can `if ($denied !== null) return
 * $denied;` — fail-closed by construction.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
 *
 * Declarative expression tried (object-access-contract): `{"governanceBody": {"$memberOf": {"schema":
 * "participant", "property": "governanceBody", "match": "nextcloudUserId", "where": {"role": {"$in":
 * ["chair", "secretary"]}}}}}` on the meeting.
 * Why it fails:
 * - the guarded actions write agenda items, and an agenda item carries only its meeting: the rule needs two
 *   hops (agenda item -> meeting -> body) where `$memberOf` compares one property of the object itself.
 * - a participant without `nextcloudUserId` is matched on its owner, a fallback one `match` field cannot
 *   express.
 *
 * @psalm-api Bound to AgendaAuthorizationGuardInterface in ContractBindings and built by the container, which psalm cannot see.
 */
class AgendaAuthorizationGuard implements AgendaAuthorizationGuardInterface {
	use TranslatesText;

	/**
	 * Construct the AgendaAuthorizationGuard.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service
	 * @param IUserSession $userSession The current user session
	 * @param IGroupManager $groupManager Group manager for admin checks
	 * @param ParticipantResolver $participantResolver Participant resolver for meeting-based access checks
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ParticipantResolver $participantResolver,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Verify a user is authenticated.
	 *
	 * @return JSONResponse|null Null if authenticated, 401 JSONResponse if not.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	#[Override]
	public function requireUser(): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		return null;
	}//end requireUser()

	/**
	 * Verify the current user is an admin or holds a chair/secretary role for a meeting.
	 *
	 * @param string $meetingId UUID of the meeting to check
	 *
	 * @return JSONResponse|null Null if authorised, 401/403 JSONResponse if not.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	#[Override]
	public function requireChairOrAdmin(string $meetingId): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->mayRunMeeting(userId: $user->getUID(), meetingId: $meetingId) === true) {
			return null;
		}

		return new JSONResponse(
			['message' => $this->translate(text: 'Chair or secretary role required for this meeting')],
			Http::STATUS_FORBIDDEN
		);

	}//end requireChairOrAdmin()

	/**
	 * Whether the user is an administrator or holds the chair or secretary role of the meeting.
	 *
	 * @param string $userId    The Nextcloud user id.
	 * @param string $meetingId UUID of the meeting.
	 *
	 * @return bool True when the user may run the meeting.
	 */
	private function mayRunMeeting(string $userId, string $meetingId): bool {
		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		return $this->participantResolver->hasRole(
			meetingId: $meetingId,
			nextcloudUid: $userId,
			roles: ['chair', 'secretary'],
		) === true;
	}//end mayRunMeeting()

	/**
	 * Resolve an agenda item's meeting and authorise the caller against it.
	 *
	 * Returns a 404 when the item does not exist and a 403 when its meeting
	 * cannot be resolved, mirroring the behaviour the agenda endpoints had when
	 * this lived inline in the controller.
	 *
	 * @param string $agendaItemId UUID of the AgendaItem
	 *
	 * @return JSONResponse|null Null if authorised, 401/403/404 JSONResponse if not.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	#[Override]
	public function requireChairOrAdminForAgendaItem(string $agendaItemId): ?JSONResponse {
		// Resolve the meeting for authorization; 404 if item does not exist.
		$item = $this->objectService->find($agendaItemId);
		if ($item === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Agenda item not found.')], Http::STATUS_NOT_FOUND);
		}

		$meetingId = $this->meetingOf(item: $item);

		if ($meetingId === '') {
			return new JSONResponse(
				['message' => 'Could not resolve meeting for authorization.'],
				Http::STATUS_FORBIDDEN
			);
		}

		return $this->requireChairOrAdmin(meetingId: $meetingId);
	}//end requireChairOrAdminForAgendaItem()

	/**
	 * The meeting an agenda item belongs to: its `meeting` property, or the
	 * `meeting` relation OpenRegister records for it; '' when neither is set.
	 *
	 * @param ObjectEntityInterface $item The agenda item.
	 *
	 * @return string
	 */
	private function meetingOf(ObjectEntityInterface $item): string {
		$ref = ($item->getObject()['meeting'] ?? null);
		if (($ref === null || $ref === '')) {
			$ref = ($item->jsonSerialize()['@self']['relations']['meeting'] ?? null);
		}

		if (is_array($ref) === true) {
			$ref = ($ref['id'] ?? ($ref['uuid'] ?? null));
		}

		if (is_scalar($ref) === false) {
			return '';
		}

		return trim((string)$ref);
	}//end meetingOf()
}//end class
