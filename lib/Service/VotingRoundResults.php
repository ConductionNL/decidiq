<?php

/**
 * Decidiq Voting Round Results
 *
 * Counting and result computation for a voting round: the ballot tally, the
 * chair-entered show-of-hands tally, and the rule-aware outcome that both share.
 * The applied rules and the computed base are persisted on the round alongside
 * the counts so the decision stays auditable.
 *
 * The round saves skip RBAC (`_rbac: false`): they run only on the close and
 * tally-entry paths, behind VotingRoundGuard (the meeting's chair or
 * secretary), and those people hold no OpenRegister update right on a round
 * they did not open; a secretary's tally entry was a 500.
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

use OCA\Decidiq\Support\RegisterOptions;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IL10N;
use RuntimeException;

/**
 * Rule-aware tallying for a voting round, extracted from VotingService.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
class VotingRoundResults {
	use TranslatesParameterisedText;


	/**
	 * Pure, rule-aware result computation.
	 *
	 * @var VotingResultCalculator
	 */
	private readonly VotingResultCalculator $calculator;

	/**
	 * Exact-id scoping for OpenRegister relation-filtered result sets.
	 *
	 * @var ObjectRelationFilter
	 */
	private readonly ObjectRelationFilter $relationFilter;

	/**
	 * Resolves the meeting that owns a round through the motion/amendment chain.
	 *
	 * @var AmendmentOrderService
	 */
	private readonly AmendmentOrderService $amendmentOrder;

	/**
	 * ObjectEntity -> array normalisation for save results.
	 *
	 * @var SavedObjectNormaliser
	 */
	private readonly SavedObjectNormaliser $normaliser;

	/**
	 * Constructor for VotingRoundResults.
	 *
	 * @param MotionService $motionService The motion service (subject chain resolution)
	 * @param ParticipantResolver $participantResolver Meeting-attendance resolver
	 * @param ObjectServiceInterface $objectService OpenRegister's published object contract (ADR-084)
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function __construct(
		MotionService $motionService,
		private readonly ParticipantResolver $participantResolver,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
	) {
		$this->calculator = new VotingResultCalculator();
		$this->relationFilter = new ObjectRelationFilter();
		// Same ADR-084 leftover as VotingRoundOpener: `container: $container`
		// named an argument AmendmentOrderService no longer declares AND a
		// variable this constructor no longer receives, so every tally request
		// fatalled on construction.
		$this->amendmentOrder = new AmendmentOrderService(
			motionService: $motionService,
			objectService: $objectService
		);
		$this->normaliser = new SavedObjectNormaliser();

	}//end __construct()

	/**
	 * Compute the rule-aware voting result for a set of counts.
	 *
	 * @param int $for Weighted for-votes
	 * @param int $against Weighted against-votes
	 * @param int $abstain Weighted abstentions
	 * @param array<string,mixed> $round The voting round (rules + chairCastingVote are read from it)
	 *
	 * @return array{result: string, base: int, voteThreshold: string, abstentionHandling: string, tieBreakRule: string}
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function compute(int $for, int $against, int $abstain, array $round): array {
		return $this->calculator->compute(for: $for, against: $against, abstain: $abstain, round: $round);
	}//end compute()

	/**
	 * Tally all votes in a VotingRound and update the round with counts and result.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array<string,mixed> Tally with votesFor, votesAgainst, votesAbstain, total, base, result and applied rules
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
	 */
	public function tally(string $votingRoundId): array {
		// Load the round first — the configured rules drive the result computation.
		$round = $this->loadRound(votingRoundId: $votingRoundId);
		if ($round !== null && (new RankedBallotRules())->isRanked(round: $round) === true) {
			return $this->rankedTally(round: $round, votingRoundId: $votingRoundId);
		}

		$counts = $this->countVotes(voteEntities: $this->ballotsInRound(votingRoundId: $votingRoundId));
		if ($round !== null && ($round['votingMethod'] ?? '') === 'show-of-hands') {
			// A show-of-hands round has no vote objects: the chair's saved totals
			// are the count, so closing computes the result from them instead of
			// recounting to zero (voting-named-paper-vote-entry D4, REQ-NPV-005).
			$counts = self::storedTotals(round: $round);
		}

		$computed = $this->compute(
			for: $counts['votesFor'],
			against: $counts['votesAgainst'],
			abstain: $counts['votesAbstain'],
			round: ($round ?? [])
		);

		// Update VotingRound with tally + the applied rules and base (audit trail).
		$this->persistOutcome(round: $round, counts: $counts, computed: $computed);

		return [
			'votesFor' => $counts['votesFor'],
			'votesAgainst' => $counts['votesAgainst'],
			'votesAbstain' => $counts['votesAbstain'],
			'total' => ($counts['votesFor'] + $counts['votesAgainst'] + $counts['votesAbstain']),
			'base' => $computed['base'],
			'voteThreshold' => $computed['voteThreshold'],
			'abstentionHandling' => $computed['abstentionHandling'],
			'tieBreakRule' => $computed['tieBreakRule'],
			'result' => $computed['result'],
		];

	}//end tally()

	/**
	 * The running counts of an open round, read from its ballots, without
	 * persisting anything (vot-14, #1375).
	 *
	 * The round's own votesFor / votesAgainst / votesAbstain are written only
	 * when the round is closed (or a show-of-hands tally is entered), so a
	 * panel that polls the round object reads zero for the whole vote. This
	 * counts the ballots cast so far instead. A show-of-hands round has no
	 * ballots: the chair-entered counts on the round are returned.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array{votesFor: int, votesAgainst: int, votesAbstain: int, cast: int}|null The counts, or null when the round cannot be read
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function liveCounts(string $votingRoundId): ?array {
		$round = $this->loadRound(votingRoundId: $votingRoundId);
		if ($round === null) {
			return null;
		}

		if (($round['votingMethod'] ?? '') === 'show-of-hands') {
			$counts = [
				'votesFor' => (int)($round['votesFor'] ?? 0),
				'votesAgainst' => (int)($round['votesAgainst'] ?? 0),
				'votesAbstain' => (int)($round['votesAbstain'] ?? 0),
			];
			return $counts + ['cast' => array_sum($counts)];
		}

		$ballots = $this->ballotsInRound(votingRoundId: $votingRoundId);
		$counts = $this->countVotes(voteEntities: $ballots);

		// A ranked ballot is none of for / against / abstain: count it as cast.
		return $counts + ['cast' => (array_sum($counts) + self::rankedCount(ballots: $ballots))];

	}//end liveCounts()

	/**
	 * How many members are invited to a round and how many have voted: counts only, no ballot, voter or value.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array{invited: int, voted: int}|null The counts, or null when the round cannot be read
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function distribution(string $votingRoundId): ?array {
		$round = $this->loadRound(votingRoundId: $votingRoundId);
		$live  = $this->liveCounts(votingRoundId: $votingRoundId);
		if ($round === null || $live === null) {
			return null;
		}

		$meetingId = $this->amendmentOrder->resolveMeetingIdForRound(round: $round);
		$invited   = 0;
		if ($meetingId !== null) {
			$invited = $this->countActive(participants: $this->participantResolver->resolveMeetingParticipants(meetingId: $meetingId));
		}

		return ['invited' => $invited, 'voted' => $live['cast']];

	}//end distribution()

	/**
	 * A voting round as a row, or null when it does not exist.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array<string,mixed>|null The serialised voting round
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function roundRow(string $votingRoundId): ?array {
		return $this->loadRound(votingRoundId: $votingRoundId);

	}//end roundRow()

	/**
	 * How many of the ballots are ranked ballots.
	 *
	 * @param array<int, mixed> $ballots The vote entities of a round
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return int
	 */
	private static function rankedCount(array $ballots): int {
		$ranked = 0;
		foreach ($ballots as $voteEntity) {
			if (($voteEntity->jsonSerialize()['value'] ?? '') === RankedBallotRules::VALUE) {
				$ranked++;
			}
		}

		return $ranked;
	}//end rankedCount()

	/**
	 * Count a ranked-choice round with a Borda count and store the ranking.
	 *
	 * The for, against and abstain counts stay at zero: a ranked ballot is
	 * none of those. `result` is adopted with one winner, tied when two or
	 * more options share the top score, and invalid with no ballots, so the
	 * closer moves the motion exactly as it does for any other round.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param string $votingRoundId The round's UUID.
	 *
	 * @return array<string,mixed> The tally, with rankingResult and winningOption.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
	 */
	private function rankedTally(array $round, string $votingRoundId): array {
		$votes = [];
		foreach ($this->ballotsInRound(votingRoundId: $votingRoundId) as $voteEntity) {
			$votes[] = $voteEntity->jsonSerialize();
		}

		$outcome = (new RankedBallotRules())->countRankings(round: $round, votes: $votes);
		$this->saveRankedRound(round: $round, outcome: $outcome);

		return $this->rankedSummary(round: $round, outcome: $outcome);
	}//end rankedTally()

	/**
	 * Store the ranked result on the voting round; a ranking has no for, against or abstain counts.
	 *
	 * @param array<string, mixed> $round   The voting round
	 * @param array<string, mixed> $outcome What the ranked ballot rules counted
	 *
	 * @return void
	 */
	private function saveRankedRound(array $round, array $outcome): void {
		$round['votesFor']      = 0;
		$round['votesAgainst']  = 0;
		$round['votesAbstain']  = 0;
		$round['result']        = $outcome['result'];
		$round['rankingResult'] = $outcome['rankingResult'];
		$round['winningOption'] = $outcome['winningOption'];
		$this->objectService()->saveObject(
			object: $round,
			options: (new RegisterOptions())->save(schema: 'voting-round'),
			_rbac: false
		);
	}//end saveRankedRound()

	/**
	 * The tally answered for a ranked round.
	 *
	 * @param array<string, mixed> $round   The voting round
	 * @param array<string, mixed> $outcome What the ranked ballot rules counted
	 *
	 * @return array<string, mixed>
	 */
	private function rankedSummary(array $round, array $outcome): array {
		return array_fill_keys(['votesFor', 'votesAgainst', 'votesAbstain'], 0) + [
			'total' => $outcome['counted'],
			'base' => $outcome['counted'],
			'voteThreshold' => ($round['voteThreshold'] ?? null),
			'abstentionHandling' => ($round['abstentionHandling'] ?? null),
			'tieBreakRule' => ($round['tieBreakRule'] ?? null),
			'result' => $outcome['result'],
			'rankingResult' => $outcome['rankingResult'],
			'winningOption' => $outcome['winningOption'],
			'tiedOptions' => $outcome['tiedOptions'],
		];
	}//end rankedSummary()

	/**
	 * Record a show-of-hands tally for an open VotingRound.
	 *
	 * Only valid for rounds with votingMethod == 'show-of-hands'. Saves the
	 * chair-entered counts directly as aggregate totals and computes the result
	 * against the same configured threshold / abstention / tie-break rules as a
	 * ballot round.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param int $votesFor Count of raised hands for
	 * @param int $votesAgainst Count of raised hands against
	 * @param int $votesAbstain Count of abstentions
	 *
	 * @return array<string,mixed> Updated VotingRound data
	 *
	 * @throws RuntimeException When the round is not found or is not a show-of-hands round
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	public function saveShowOfHands(string $votingRoundId, int $votesFor, int $votesAgainst, int $votesAbstain): array {
		$round = $this->loadRound(votingRoundId: $votingRoundId);
		if ($round === null) {
			throw new RuntimeException('Voting round not found.');
		}

		if (($round['votingMethod'] ?? '') !== 'show-of-hands') {
			throw new RuntimeException('saveShowOfHandsTally is only valid for show-of-hands rounds');
		}

		// #302: Validate submitted counts against the actual participant count for the meeting.
		$this->assertWithinAttendance(round: $round, submittedTotal: ($votesFor + $votesAgainst + $votesAbstain));

		$counts = ['votesFor' => $votesFor, 'votesAgainst' => $votesAgainst, 'votesAbstain' => $votesAbstain];
		$computed = $this->compute(for: $votesFor, against: $votesAgainst, abstain: $votesAbstain, round: $round);
		$round = $this->withOutcome(round: $round, counts: $counts, computed: $computed);

		$saved = $this->objectService()->saveObject(
			object: $round,
			options: (new RegisterOptions())->save(schema: 'voting-round'),
			_rbac: false
		);

		// The saveObject() call returns an ObjectEntity; normalise to satisfy the `: array` return type.
		return $this->normaliser->toArray(saved: $saved, fallback: $round);
	}//end saveShowOfHands()

	/**
	 * Return every ballot that genuinely belongs to the given round.
	 *
	 * The filter is keyed via {@see ObjectRelationFilter::filterFor()}, NOT on the
	 * `voting-round` schema slug: Decidiq writes ballots with a structured
	 * `relations` array, which OpenRegister flattens to `_relations` keys of the
	 * form `relations.<n>.id`, so a slug-keyed filter matched zero rows and every
	 * tally computed 0/0/0 on a healthy 200. The filter pins the related id but
	 * not the related SCHEMA, so the result set is still re-checked here.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array<int,mixed> The Vote ObjectEntity result set
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function ballotsInRound(string $votingRoundId): array {
		$objectService = $this->objectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('vote');

		return $this->relationFilter->matching(
			entities: $objectService->findAll(
				['filters' => $this->relationFilter->filterFor(targetId: $votingRoundId)]
			),
			schema: 'voting-round',
			targetId: $votingRoundId
		);

	}//end ballotsInRound()

	/**
	 * The totals a show-of-hands round holds, as saved by the chair.
	 *
	 * @param array<string, mixed> $round The voting round.
	 *
	 * @return array{votesFor: int, votesAgainst: int, votesAbstain: int}
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-005-closing-a-show-of-hands-round-keeps-the-totals-the-chair-entered
	 */
	private static function storedTotals(array $round): array {
		return [
			'votesFor' => (int)($round['votesFor'] ?? 0),
			'votesAgainst' => (int)($round['votesAgainst'] ?? 0),
			'votesAbstain' => (int)($round['votesAbstain'] ?? 0),
		];
	}//end storedTotals()

	/**
	 * Sum the weighted for / against / abstain counts of a ballot set.
	 *
	 * @param array<int,mixed> $voteEntities The Vote ObjectEntity result set
	 *
	 * @return array{votesFor: int, votesAgainst: int, votesAbstain: int} The weighted counts
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function countVotes(array $voteEntities): array {
		$for = 0;
		$against = 0;
		$abstain = 0;

		foreach ($voteEntities as $voteEntity) {
			$vote = $voteEntity->jsonSerialize();
			$val = ($vote['value'] ?? '');
			$weight = (int)($vote['weight'] ?? 1);
			if ($val === 'for') {
				$for += $weight;
			} elseif ($val === 'against') {
				$against += $weight;
			} elseif ($val === 'abstain') {
				$abstain += $weight;
			}
		}

		return ['votesFor' => $for, 'votesAgainst' => $against, 'votesAbstain' => $abstain];
	}//end countVotes()

	/**
	 * Persist the tally and the applied rules onto the round (audit trail).
	 *
	 * @param array<string,mixed>|null $round The serialised voting round, or null when unknown
	 * @param array<string,int> $counts The weighted counts
	 * @param array<string,mixed> $computed The computed outcome
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function persistOutcome(?array $round, array $counts, array $computed): void {
		if ($round === null) {
			return;
		}

		$this->objectService()->saveObject(
			object: $this->withOutcome(round: $round, counts: $counts, computed: $computed),
			options: (new RegisterOptions())->save(schema: 'voting-round'),
			_rbac: false
		);

	}//end persistOutcome()

	/**
	 * Stamp the counts, the result, the base and the applied rules onto a round.
	 *
	 * @param array<string,mixed> $round The serialised voting round
	 * @param array<string,int> $counts The weighted counts
	 * @param array<string,mixed> $computed The computed outcome
	 *
	 * @return array<string,mixed> The round with the outcome applied
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function withOutcome(array $round, array $counts, array $computed): array {
		$round['votesFor'] = $counts['votesFor'];
		$round['votesAgainst'] = $counts['votesAgainst'];
		$round['votesAbstain'] = $counts['votesAbstain'];
		$round['result'] = $computed['result'];
		$round['voteBase'] = $computed['base'];
		$round['voteThreshold'] = $computed['voteThreshold'];
		$round['abstentionHandling'] = $computed['abstentionHandling'];
		$round['tieBreakRule'] = $computed['tieBreakRule'];

		return $round;
	}//end withOutcome()

	/**
	 * Refuse a show-of-hands tally that exceeds the meeting's active attendance (#302).
	 *
	 * The round relates to a motion (or an amendment, resolved through its parent
	 * motion), which relates to a meeting. When the meeting cannot be resolved, or
	 * it has no active participants, there is nothing to validate against.
	 *
	 * @param array<string,mixed> $round The serialised voting round
	 * @param int $submittedTotal The chair-entered total
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the submitted total exceeds the active attendance
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function assertWithinAttendance(array $round, int $submittedTotal): void {
		$meetingId = $this->amendmentOrder->resolveMeetingIdForRound(round: $round);
		if ($meetingId === null) {
			return;
		}

		// Count only active participants (leftAt is null) via canonical resolver.
		$meetingParticipants = $this->participantResolver->resolveMeetingParticipants(meetingId: $meetingId);
		$activeCount = $this->countActive(participants: $meetingParticipants);

		if ($activeCount > 0 && $submittedTotal > $activeCount) {
			throw new RuntimeException(
				$this->translate(
					text: 'The entered counts (%1$d) exceed the number of active participants (%2$d)',
					parameters: [$submittedTotal, $activeCount]
				)
			);
		}

	}//end assertWithinAttendance()

	/**
	 * Count the participants that have not left the meeting.
	 *
	 * @param array<int,array<string,mixed>> $participants The resolved meeting participants
	 *
	 * @return int The number of active participants
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function countActive(array $participants): int {
		$active = 0;
		foreach ($participants as $participant) {
			if (($participant['leftAt'] ?? null) === null) {
				$active++;
			}
		}

		return $active;
	}//end countActive()

	/**
	 * Load a voting round, or null when it does not exist.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array<string,mixed>|null The serialised voting round
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function loadRound(string $votingRoundId): ?array {
		$entity = $this->objectService()->find(id: $votingRoundId, options: (new RegisterOptions())->find(schema: 'voting-round'));
		if ($entity === null) {
			return null;
		}

		return $entity->jsonSerialize();
	}//end loadRound()

	/**
	 * Resolve OpenRegister ObjectService.
	 *
	 * @return object The OpenRegister ObjectService
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()
}//end class
