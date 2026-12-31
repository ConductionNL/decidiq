<?php

/**
 * Decidiq Publication Staff Guard
 *
 * Answers the one authorisation question every publication endpoint asks: does
 * the acting user hold chair/secretary authority on the meeting a publication
 * source object belongs to?
 *
 * Extracted from PublicationController so the OpenRegister lookup and the
 * role-resolution collaborators live with the policy they implement rather than
 * with HTTP response building. The controller keeps only the mapping from a
 * denial to its HTTP status.
 *
 * Fails CLOSED: an unresolvable meeting is never authorised.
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
 * @spec openspec/specs/public-publication/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\PublicationStaffGuardInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IGroupManager;
use OCP\IUserSession;
use Override;

/**
 * Per-object staff authority for the publication endpoints. Fail-closed.
 *
 * @spec openspec/specs/public-publication/spec.md
 *
 * Declarative expression tried (object-access-contract): the same chair/secretary `$memberOf` rule as
 * MinutesAccessGuard, on each publication source schema.
 * Why it fails:
 * - the source is a meeting, a decision, minutes or an incoming document (whose meeting sits behind its
 *   agenda item), so the meeting sits at a different depth per source, and a source carries only its meeting,
 *   so the rule needs two hops (a source -> meeting -> body) where `$memberOf` compares one property of the
 *   object itself.
 * - a participant without `nextcloudUserId` is matched on its owner, a fallback one `match` field cannot
 *   express.
 *
 * @psalm-api Reached through PublicationStaffGuardInterface from routes.php controllers, which psalm cannot see.
 */
class PublicationStaffGuard implements PublicationStaffGuardInterface {

	/**
	 * Outcome: the caller does not hold the required authority.
	 */
	public const FORBIDDEN = 'forbidden';

	/**
	 * Constructor for PublicationStaffGuard.
	 *
	 * @param ObjectServiceInterface $objectService OR object service
	 * @param ParticipantResolver $participantResolver Role resolution
	 * @param IUserSession $userSession Current user session
	 * @param IGroupManager $groupManager Group manager for admin checks
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ParticipantResolver $participantResolver,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {

	}//end __construct()

	/**
	 * Resolve the acting user's UID.
	 *
	 * The publication actions raise their own 401 before asking either check
	 * below, which is why those may treat the session user as present.
	 *
	 * @return string|null The UID, or null when no user is signed in
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	#[Override]
	public function currentUid(): ?string {
		return $this->userSession->getUser()?->getUID();
	}//end currentUid()

	/**
	 * Per-object staff check keyed by a publication source object.
	 *
	 * Admin passes. Otherwise the caller must hold a chair/secretary role on the
	 * meeting linked to the source object (decision/agenda/minutes).
	 *
	 * @param string $sourceType One of decision|agenda|minutes
	 * @param string $sourceId UUID of the source object
	 *
	 * @return string One of self::ALLOWED or self::FORBIDDEN
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	#[Override]
	public function checkSource(string $sourceType, string $sourceId): string {
		$userId = $this->userSession->getUser()->getUID();
		if ($this->groupManager->isAdmin($userId) === true) {
			return self::ALLOWED;
		}

		$meetingId = $this->resolveMeetingId(sourceType: $sourceType, sourceId: $sourceId);
		if ($this->holdsStaffRole(meetingId: $meetingId, userId: $userId) === true) {
			return self::ALLOWED;
		}

		return self::FORBIDDEN;
	}//end checkSource()

	/**
	 * Per-object staff check keyed by an existing PublicationRecord.
	 *
	 * @param string $recordId UUID of the PublicationRecord
	 *
	 * @return string One of self::ALLOWED, self::FORBIDDEN or self::RECORD_NOT_FOUND
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	#[Override]
	public function checkRecord(string $recordId): string {
		$userId = $this->userSession->getUser()->getUID();
		if ($this->groupManager->isAdmin($userId) === true) {
			return self::ALLOWED;
		}

		$record = $this->objectService->find(id: $recordId, options: new ObjectFindOptions(register: 'decidiq', schema: 'publication-record'));
		if ($record === null) {
			return self::RECORD_NOT_FOUND;
		}

		$data = $record->jsonSerialize();
		$sourceType = (string)($data['sourceType'] ?? '');
		$sourceId = (string)($data['sourceObject'] ?? '');

		$meetingId = $this->resolveMeetingId(sourceType: $sourceType, sourceId: $sourceId);
		if ($this->holdsStaffRole(meetingId: $meetingId, userId: $userId) === true) {
			return self::ALLOWED;
		}

		return self::FORBIDDEN;
	}//end checkRecord()

	/**
	 * Decide whether a user holds chair/secretary authority on a meeting.
	 *
	 * @param string|null $meetingId The resolved meeting UUID, or null
	 * @param string $userId Nextcloud UID of the acting user
	 *
	 * @return bool True when the user holds the role; false when it cannot be established
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	private function holdsStaffRole(?string $meetingId, string $userId): bool {
		if ($meetingId === null) {
			return false;
		}

		return $this->participantResolver->hasRole(
			meetingId: $meetingId,
			nextcloudUid: $userId,
			roles: ['chair', 'secretary']
		);

	}//end holdsStaffRole()

	/**
	 * Resolve the meeting UUID a source object is associated with.
	 *
	 * For agenda the source IS a meeting; for minutes/decision it is resolved
	 * from the relations map.
	 *
	 * @param string $sourceType One of decision|agenda|minutes
	 * @param string $sourceId UUID of the source object
	 *
	 * @return string|null The meeting UUID, or null when it cannot be resolved
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	private function resolveMeetingId(string $sourceType, string $sourceId): ?string {
		if (in_array($sourceType, ['agenda', 'activity'], true) === true) {
			return $sourceId;
		}

		if ($sourceType === 'incoming-document') {
			return $this->incomingDocumentMeetingId(sourceId: $sourceId);
		}

		return $this->meetingIdOfSource(sourceType: $sourceType, sourceId: $sourceId);
	}//end resolveMeetingId()

	/**
	 * The meeting UUID a decision or minutes source points at.
	 *
	 * @param string $sourceType The source type (minutes, else decision).
	 * @param string $sourceId The source object id.
	 *
	 * @return string|null
	 */
	private function meetingIdOfSource(string $sourceType, string $sourceId): ?string {
		$schema = 'decision';
		if ($sourceType === 'minutes') {
			$schema = 'minutes';
		}

		$entity = $this->objectService->find(id: $sourceId, options: new ObjectFindOptions(register: 'decidiq', schema: $schema));
		if ($entity === null) {
			return null;
		}

		return self::meetingIdOf(data: $entity->jsonSerialize());
	}//end meetingIdOfSource()

	/**
	 * The meeting UUID a decision or minutes object points at, from its relations map or its own field.
	 *
	 * @param array<string, mixed> $data The serialised object.
	 *
	 * @return string|null The meeting UUID, or null when it has none
	 */
	private static function meetingIdOf(array $data): ?string {
		$meetingRelation = ($data['relations']['meeting'] ?? $data['relations']['Meeting'] ?? $data['meeting'] ?? null);
		if (is_array($meetingRelation) === true) {
			$meetingRelation = ($meetingRelation['id'] ?? ($meetingRelation[0] ?? null));
		}

		if (is_string($meetingRelation) === true && $meetingRelation !== '') {
			return $meetingRelation;
		}

		return null;
	}//end meetingIdOf()

	/**
	 * The meeting of the "lijst ingekomen stukken" agenda item an incoming document is placed on.
	 *
	 * @param string $sourceId UUID of the IngekomenStuk
	 *
	 * @return string|null The meeting UUID, or null when the document is not placed
	 *
	 * @spec openspec/changes/archive/2026-11-24-toezeggingen-ingekomen-stukken/specs/ingekomen-stukken-register/spec.md#requirement-req-005-public-publication-with-woo-aware-anonymisation
	 */
	private function incomingDocumentMeetingId(string $sourceId): ?string {
		$stuk = $this->objectService->find(id: $sourceId, options: new ObjectFindOptions(register: 'decidiq', schema: 'ingekomen-stuk'));
		$agendaItemId = (string)($stuk?->jsonSerialize()['listAgendaItem'] ?? '');
		if ($agendaItemId === '') {
			return null;
		}

		$agendaItem = $this->objectService->find(id: $agendaItemId, options: new ObjectFindOptions(register: 'decidiq', schema: 'agenda-item'));
		$meetingId  = (string)($agendaItem?->jsonSerialize()['meeting'] ?? '');
		if ($meetingId === '') {
			return null;
		}

		return $meetingId;
	}//end incomingDocumentMeetingId()
}//end class
