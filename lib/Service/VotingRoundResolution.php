<?php

/**
 * Decidiq Voting Round Resolution
 *
 * What the opener settled before a round is written: the effective rules,
 * whether quorum was met, and the eligible preset participants.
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
 * @spec openspec/specs/voting-system/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * The settled facts a voting round is written with, and the payload they
 * write for a request.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
final class VotingRoundResolution {

	/**
	 * Constructor for a VotingRoundResolution.
	 *
	 * @param array<string>             $rules          The effective voting rules
	 * @param bool                      $quorumWith     Whether quorum was met when the round opened
	 * @param array<int|string, string> $participantIds Eligible preset participant UUIDs
	 * @param int                       $eligibleVoters How many members could vote when the round opened (REQ-MSM-003)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function __construct(
		public readonly array $rules,
		public readonly bool $quorumWith,
		public readonly array $participantIds,
		public readonly int $eligibleVoters = 0,
	) {
	}//end __construct()

	/**
	 * Assemble the VotingRound payload that gets persisted.
	 *
	 * The round carries its meeting, so rules that hold per meeting (the
	 * per-holder proxy cap) can find every round of that meeting.
	 *
	 * @param VotingRoundRequest $request The request: subject, method, secrecy, deadline and revote
	 *
	 * @return array<string,mixed> The voting-round payload
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/voting-system/spec.md#requirement-proxy-voting
	 */
	public function roundPayload(VotingRoundRequest $request): array {
		$rules = $this->rules;
		$relations = [['register' => 'decidiq', 'schema' => $request->rules()->subjectType, 'id' => $request->motionId]];
		foreach ($this->participantIds as $uuid) {
			$relations[] = ['register' => 'decidiq', 'schema' => 'participant', 'id' => $uuid];
		}

		$round = [
			'votingMethod' => $request->votingMethod,
			'isSecret' => $request->isSecret,
			'openedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'closedAt' => $request->closedAt(),
			'quorumWith' => $this->quorumWith,
			'result' => null,
			'votesFor' => 0,
			'votesAgainst' => 0,
			'votesAbstain' => 0,
			'voteThreshold' => $rules['voteThreshold'],
			'abstentionHandling' => $rules['abstentionHandling'],
			'tieBreakRule' => $rules['tieBreakRule'],
			'relations' => $relations,
		];

		$round += self::deadlineOf(closedAt: $request->closedAt());
		$round += self::electorateOf(eligibleVoters: $this->eligibleVoters);

		if ($request->meetingId !== '') {
			$round['meeting'] = $request->meetingId;
		}

		if ($request->isFreshRound() === false) {
			$round['revoteOfRound'] = $request->revoteOfRoundId();
		}

		return $round;
	}//end roundPayload()

	/**
	 * A preset closing time is also the round's voting deadline: the 24-hour
	 * reminder job and the dashboard read votingDeadline (#1379).
	 *
	 * @param string|null $closedAt The preset closing time, if any
	 *
	 * @return array<string, string> `votingDeadline`, or nothing
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private static function deadlineOf(?string $closedAt): array {
		if ($closedAt === null || $closedAt === '') {
			return [];
		}

		return ['votingDeadline' => $closedAt];
	}//end deadlineOf()

	/**
	 * An absolute-majority round records its electorate; other rounds carry
	 * no count (REQ-MSM-003).
	 *
	 * @param int $eligibleVoters Members who could vote when the round opened, 0 when not counted
	 *
	 * @return array<string, int> `eligibleVoters`, or nothing
	 *
	 * @spec openspec/specs/motion-status-management/spec.md#requirement-req-msm-003-majority-rule-is-configurable-per-governancebody
	 */
	private static function electorateOf(int $eligibleVoters): array {
		if ($eligibleVoters <= 0) {
			return [];
		}

		return ['eligibleVoters' => $eligibleVoters];
	}//end electorateOf()
}//end class
