<?php

/**
 * Decidiq Meeting Rule Source
 *
 * Reads the rules a voting round takes from its meeting's type and body.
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
 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use Closure;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Throwable;

/**
 * The meeting's governance body, its type's vote threshold, and whether its
 * members reach the quorum (BodyQuorum over the body's participants).
 *
 * Every lookup fails soft to "not set": a missing body or type never blocks
 * a round, and a missing meeting fails the quorum closed.
 *
 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
 */
final class MeetingRuleSource {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService       Reads meeting, type and body
	 * @param ParticipantResolver    $participantResolver Resolves the meeting's body and participants
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ParticipantResolver $participantResolver,
	) {
	}//end __construct()

	/**
	 * Whether the members present reach the meeting's quorum.
	 *
	 * @param string $meetingId The meeting
	 *
	 * @return bool False when the meeting cannot be read
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
	 * @spec openspec/specs/meeting-attendees/spec.md#requirement-req-mapm-001-attendance-is-recorded-per-meeting
	 * @spec openspec/changes/archive/2026-10-10-bodies-substitute-mandate-swap/specs/meeting-attendees/spec.md#requirement-req-msw-002-while-a-substitution-is-active-the-substitute-votes-for-the-seat
	 */
	public function quorumMet(string $meetingId): bool {
		$entity = $this->objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		if ($entity === null) {
			return false;
		}

		// This meeting's attendance records decide who is present; without
		// any, the participant's own attendanceStatus does (pla-09).
		$attendance = new MeetingAttendanceReader(objectService: $this->objectService);

		return (new BodyQuorum())->isMet(
			meeting: (array)$entity->jsonSerialize(),
			body: $this->loadBody(bodyId: $this->bodyIdOf(meetingId: $meetingId)),
			participants: (new SubstitutionResolver(objectService: $this->objectService))->seatsForQuorum(
				meetingId: $meetingId,
				participants: $attendance->overlay(
					participants: $this->participantResolver->resolveMeetingParticipants(meetingId: $meetingId),
					statuses: $attendance->statusesFor(meetingId: $meetingId)
				)
			)
		);

	}//end quorumMet()

	/**
	 * The participants who vote for these seats in the meeting: a member whose
	 * seat a substitute holds resolves to the substitute (a voting group preset
	 * follows the swap, REQ-MSW-002).
	 *
	 * @param string       $meetingId      The meeting
	 * @param list<string> $participantIds The preset's participants
	 *
	 * @return list<string> In the preset's order, without duplicates
	 *
	 * @spec openspec/changes/archive/2026-10-10-bodies-substitute-mandate-swap/specs/meeting-attendees/spec.md#requirement-req-msw-002-while-a-substitution-is-active-the-substitute-votes-for-the-seat
	 */
	public function seatHoldersFor(string $meetingId, array $participantIds): array {
		if ($participantIds === []) {
			return [];
		}

		$substitutions = new SubstitutionResolver(objectService: $this->objectService);
		$holders = [];
		foreach ($participantIds as $participantId) {
			$holders[] = $substitutions->seatHolderFor(meetingId: $meetingId, participantId: (string)$participantId);
		}

		return array_values(array_unique($holders));

	}//end seatHoldersFor()

	/**
	 * The governance body of the meeting, or null (fails soft).
	 *
	 * @param string $meetingId The meeting
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
	 */
	public function bodyIdOf(string $meetingId): ?string {
		if ($meetingId === '') {
			return null;
		}

		try {
			return $this->participantResolver->resolveGovernanceBodyId(meetingId: $meetingId);
		} catch (Throwable) {
			return null;
		}

	}//end bodyIdOf()

	/**
	 * How many members could vote when an absolute-majority round opens: its
	 * eligible preset participants, else the body's current members without
	 * those recused on the round's matter. 0 under any other threshold, where
	 * nothing is read (REQ-MSM-003, REQ-COIR-002).
	 *
	 * @param string                                                 $meetingId    The meeting
	 * @param array<string, mixed>                                   $resolution   The round's rules and presets (eligible, excluded)
	 * @param (Closure(array<int, string>): array<int, string>)|null $recusedAmong The recused among the given ids; null counts none out
	 *
	 * @return int
	 *
	 * @throws \RuntimeException When `$recusedAmong` cannot read the declarations.
	 *
	 * @spec openspec/specs/motion-status-management/spec.md#requirement-req-msm-003-majority-rule-is-configurable-per-governancebody
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 */
	public function eligibleVoters(string $meetingId, array $resolution, ?Closure $recusedAmong=null): int {
		if (($resolution['rules']['voteThreshold'] ?? null) !== 'absolute-majority') {
			return 0;
		}

		$presetIds = (array)($resolution['presets']['eligible'] ?? []);
		if ($presetIds !== []) {
			return count($presetIds);
		}

		$members = $this->currentMembers(meetingId: $meetingId);
		if ($recusedAmong === null || $members === []) {
			return count($members);
		}

		$ids = array_values(array_filter(array_map(self::idOf(...), $members), static fn (string $id): bool => $id !== ''));
		$recused = array_intersect(array_unique($recusedAmong($ids)), $ids);

		return max(0, count($members) - count($recused));
	}//end eligibleVoters()

	/**
	 * The body's current members (no leftAt), as the quorum counts them; none
	 * when they cannot be read, so an absolute majority fails closed.
	 *
	 * @param string $meetingId The meeting
	 *
	 * @return array<int, array<array-key, mixed>>
	 *
	 * @spec openspec/specs/motion-status-management/spec.md#requirement-req-msm-003-majority-rule-is-configurable-per-governancebody
	 */
	private function currentMembers(string $meetingId): array {
		try {
			$participants = $this->participantResolver->resolveMeetingParticipants(meetingId: $meetingId);
		} catch (Throwable) {
			return [];
		}

		return array_values(
			array_filter($participants, static fn (mixed $row): bool => is_array($row) === true && ($row['leftAt'] ?? null) === null)
		);
	}//end currentMembers()

	/**
	 * A participant row's id, or '' when it carries none.
	 *
	 * @param array<array-key, mixed> $row The participant
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return (string)($row['id'] ?? $row['uuid'] ?? $row['@self']['id'] ?? '');
	}//end idOf()

	/**
	 * The vote threshold the meeting's type sets, or null (fails soft). It
	 * comes after the chair's own pick and before the body's template.
	 *
	 * @param string $meetingId The meeting
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
	 */
	public function meetingTypeThreshold(string $meetingId): ?string {
		try {
			$type = $this->meetingTypeOf(meetingId: $meetingId);
		} catch (Throwable) {
			return null;
		}

		return self::thresholdOf(type: $type);
	}//end meetingTypeThreshold()

	/**
	 * The meeting type of a meeting, or an empty array when it names none.
	 *
	 * @param string $meetingId The meeting
	 *
	 * @return array<array-key, mixed>
	 *
	 * @throws Throwable When OpenRegister cannot read the meeting or its type.
	 */
	private function meetingTypeOf(string $meetingId): array {
		$meeting = (array)$this->objectService->find(
			id: $meetingId,
			options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting')
		)?->jsonSerialize();
		$typeId = self::typeIdOf(meeting: $meeting);
		if ($typeId === '') {
			return [];
		}

		return (array)$this->objectService->find(
			id: $typeId,
			options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting-type')
		)?->jsonSerialize();
	}//end meetingTypeOf()

	/**
	 * The id of a meeting's type, given as an id or an embedded object; '' when none.
	 *
	 * @param array<array-key, mixed> $meeting The meeting
	 *
	 * @return string
	 */
	private static function typeIdOf(array $meeting): string {
		$typeId = ($meeting['type'] ?? null);
		if (is_array($typeId) === true) {
			$typeId = ($typeId['id'] ?? null);
		}

		if (is_string($typeId) === false) {
			return '';
		}

		return $typeId;
	}//end typeIdOf()

	/**
	 * A meeting type's default vote threshold, or null when it sets none.
	 *
	 * @param array<array-key, mixed> $type The meeting type
	 *
	 * @return string|null
	 */
	private static function thresholdOf(array $type): ?string {
		$threshold = ($type['defaultVoteThreshold'] ?? null);
		if (is_string($threshold) === false || $threshold === '') {
			return null;
		}

		return $threshold;
	}//end thresholdOf()

	/**
	 * The governance body as an array, or null (fails soft).
	 *
	 * @param string|null $bodyId The body
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
	 */
	private function loadBody(?string $bodyId): ?array {
		if ($bodyId === null) {
			return null;
		}

		$entity = $this->findBody(bodyId: $bodyId);
		if ($entity === null) {
			return null;
		}

		return (array)$entity->jsonSerialize();
	}//end loadBody()

	/**
	 * Find the body entity, or null when it cannot be read.
	 *
	 * @param string $bodyId The body id
	 *
	 * @return object|null
	 */
	private function findBody(string $bodyId): ?object {
		try {
			return $this->objectService->find(id: $bodyId, options: new ObjectFindOptions(register: 'decidiq', schema: 'governance-body'));
		} catch (Throwable) {
			return null;
		}
	}//end findBody()
}//end class
