<?php

/**
 * Decidiq Voting Behaviour Service
 *
 * Service for computing voting behaviour statistics aggregated from Vote objects.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\VotingBehaviourServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSlugResolverInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Override;

/**
 * Stateless service computing voting behaviour statistics on-demand from Vote objects.
 *
 * Traversal path for closed voting rounds:
 *   governanceBodyId → motions (relations.governance-body = $bodyId)
 *   → voting-rounds (relations.motion = $motionId)
 *   → votes (relations.voting-round = $roundId, relations.participant = $participantId)
 *
 * This mirrors the schema design: voting-rounds are linked to a motion (not directly
 * to a governance-body), and votes are linked to a round and a participant via
 * their relations array — there are no scalar foreign-key fields.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
 */
class VotingBehaviourService implements VotingBehaviourServiceInterface {

	/**
	 * The canonical slug of the register this service reads.
	 *
	 * Canonical, and not what the reads use. The four `setRegister()` calls
	 * below named `'decidiq'` directly, which is the CURRENT slug and therefore
	 * wrong on every instance that has not yet run this app's own
	 * `Repair\MigrateRegisterSlug`. That is the same defect as pinning the old
	 * slug, pointed at the other half of the estate: the read matches nothing
	 * and returns an empty set, and empty statistics are what a participant who
	 * has never voted legitimately has.
	 *
	 * @var string
	 */
	private const BEHAVIOUR_REGISTER = 'decidiq';

	/**
	 * Constructor for VotingBehaviourService.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param RegisterSlugResolverInterface $slugResolver Which slug the decidiq register answers
	 *                                                    to on THIS instance
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterSlugResolverInterface $slugResolver,
	) {
	}//end __construct()

	/**
	 * The slug the behaviour register answers to here.
	 *
	 * Throws rather than returning a default, because every caller of this
	 * service is reporting counts. A default would put a wrong slug into a read
	 * whose empty result is indistinguishable from an honest zero, which is the
	 * whole reason the resolution exists. `DoesNotExistException` is what
	 * `VotingBehaviourController` already translates into a status the caller
	 * can act on.
	 *
	 * @return string The register slug to read with.
	 *
	 * @throws DoesNotExistException When the register is not on this instance
	 *                               under any slug it has answered to.
	 */
	private function registerSlug(): string {
		$resolution = $this->slugResolver->resolve(canonical: self::BEHAVIOUR_REGISTER);

		// Both halves are deliberate. `isResolved()` is the contract's own way
		// of asking the question and is what a reader should see. The explicit
		// null check is for the analyser: `isResolved()` is DEFINED as
		// `slug !== null`, but psalm cannot see through the method call, so
		// without it `$resolution->slug` stays `?string` against a `string`
		// return. Suppressing that instead would have hidden a real nullable,
		// which is the one thing this contract exists to make impossible to
		// ignore.
		//
		// WHEN THIS CAN BE SIMPLIFIED, and what it needs. openregister#3582
		// proposes `@psalm-assert-if-true !null $this->slug` on `isResolved()`,
		// which makes the narrowing real. Measured against a patched contract:
		// it narrows for `if (isResolved() === false) { throw; }` followed by a
		// read, and it does NOT narrow a copy taken BEFORE the branch, because
		// nothing can narrow a value retroactively.
		//
		// So the annotation alone will not be enough here. The line below reads
		// the property before the check, and deleting `|| $slug === null` while
		// leaving that order would simply move the nullable somewhere psalm has
		// stopped looking. Move the read AFTER the branch first, then re-run the
		// trace, then delete.
		$slug = $resolution->slug;
		if ($resolution->isResolved() === false || $slug === null) {
			throw new DoesNotExistException(
				'The decidiq register is not on this instance under any of its known slugs ('
				. implode(', ', $resolution->candidates) . ').'
			);
		}

		return $slug;
	}//end registerSlug()

	/**
	 * Resolve OpenRegister ObjectService.
	 *
	 * @return object
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()

	/**
	 * Get voting behaviour statistics for a participant across all closed VotingRounds.
	 *
	 * Aggregates vote counts, participation rate, and proxy behaviour from all Vote
	 * objects linked to the participant in closed voting rounds of the given governance body.
	 *
	 * Traversal:
	 *   1. Find all motions with relations.governance-body = $governanceBodyId
	 *   2. For each motion, find all closed voting-rounds with relations.motion = $motionId
	 *   3. For each closed round, find votes with
	 *      relations.voting-round = $roundId AND relations.participant = $participantId
	 *
	 * @param string $participantId The participant UUID
	 * @param string $governanceBodyId The governance body UUID
	 *
	 * @return array<string,mixed> Statistics array with totalRounds, participated, participationRate,
	 *                             votesFor, votesAgainst, votesAbstain, proxiesGiven, proxiesReceived
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	#[Override]
	public function getStats(string $participantId, string $governanceBodyId): array {
		$closedRounds = $this->closedRoundsForBody(governanceBodyId: $governanceBodyId);
		$totalRounds = count($closedRounds);
		$tally = $this->tallyRounds(rounds: $closedRounds, participantId: $participantId);

		return array_merge(
			[
				'participantId' => $participantId,
				'governanceBodyId' => $governanceBodyId,
				'totalRounds' => $totalRounds,
				'participated' => $tally['participated'],
				'participationRate' => self::participationRate(participated: $tally['participated'], totalRounds: $totalRounds),
			],
			[
				'votesFor' => $tally['votesFor'],
				'votesAgainst' => $tally['votesAgainst'],
				'votesAbstain' => $tally['votesAbstain'],
				'proxiesGiven' => $tally['proxiesGiven'],
				'proxiesReceived' => $tally['proxiesReceived'],
			]
		);

	}//end getStats()

	/**
	 * The participant's tally over the closed rounds; a round without an id
	 * is skipped.
	 *
	 * @param array<int, array<string, mixed>> $rounds        The closed rounds.
	 * @param string                           $participantId The participant.
	 *
	 * @return array<string, int> The tally.
	 */
	private function tallyRounds(array $rounds, string $participantId): array {
		$tally = [
			'participated' => 0,
			'votesFor' => 0,
			'votesAgainst' => 0,
			'votesAbstain' => 0,
			'proxiesGiven' => 0,
			'proxiesReceived' => 0,
		];

		foreach ($rounds as $round) {
			$roundId = ($round['id'] ?? ($round['uuid'] ?? null));
			if ($roundId === null) {
				continue;
			}

			$this->accumulateRound(
				tally: $tally,
				roundId: (string)$roundId,
				participantId: $participantId
			);
		}

		return $tally;
	}//end tallyRounds()

	/**
	 * Participation as a percentage of the closed rounds, to one decimal.
	 *
	 * @param int $participated The rounds the participant took part in.
	 * @param int $totalRounds  The closed rounds.
	 *
	 * @return float The rate, 0 without closed rounds.
	 */
	private static function participationRate(int $participated, int $totalRounds): float {
		if ($totalRounds === 0) {
			return 0.0;
		}

		return round((((float)$participated / (float)$totalRounds) * 100.0), 1);
	}//end participationRate()

	/**
	 * The closed voting rounds of every motion of a governance body.
	 *
	 * @param string $governanceBodyId The governance body UUID
	 *
	 * @return array<int,array<string,mixed>> The closed rounds.
	 */
	private function closedRoundsForBody(string $governanceBodyId): array {
		$closedRounds = [];
		foreach ($this->motionsForBody(governanceBodyId: $governanceBodyId) as $motion) {
			$closedRounds = array_merge(
				$closedRounds,
				$this->closedRoundsForMotion(motionId: $motion['id'])
			);
		}

		return $closedRounds;
	}//end closedRoundsForBody()

	/**
	 * The motions of a governance body that carry an id, as `decision` objects (ADR-005).
	 *
	 * @param string $governanceBodyId The governance body UUID
	 *
	 * @return array<int,array<string,mixed>> Each motion, with its id under `id`.
	 */
	private function motionsForBody(string $governanceBodyId): array {
		$objectService = $this->objectService();
		$objectService->setRegister($this->registerSlug());
		$objectService->setSchema('decision');
		$motionEntities = $objectService->findAll(
			[
				'filters' => array_merge(
					['_relations.governance-body' => $governanceBodyId],
					['decisionType' => 'motion']
				),
			]
		);

		$motions = [];
		foreach ($motionEntities as $motionEntity) {
			$motion   = $motionEntity->jsonSerialize();
			$motionId = ($motion['id'] ?? ($motion['uuid'] ?? null));
			if ($motionId === null) {
				continue;
			}

			$motion['id'] = (string)$motionId;
			$motions[]    = $motion;
		}

		return $motions;
	}//end motionsForBody()

	/**
	 * The votes a participant cast in the closed rounds of a governance body, newest round first.
	 *
	 * @param string $participantId    The participant UUID
	 * @param string $governanceBodyId The governance body UUID
	 *
	 * @return array<int,array<string,mixed>> One row per vote, see VotingHistoryRows::row()
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 */
	#[Override]
	public function getHistory(string $participantId, string $governanceBodyId): array {
		$builder = new VotingHistoryRows();
		$rows    = [];
		foreach ($this->motionsForBody(governanceBodyId: $governanceBodyId) as $motion) {
			foreach ($this->closedRoundsForMotion(motionId: $motion['id']) as $round) {
				$roundId = ($round['id'] ?? ($round['uuid'] ?? null));
				if ($roundId === null) {
					continue;
				}

				foreach ($this->participantVotes(roundId: (string)$roundId, participantId: $participantId) as $vote) {
					$rows[] = $builder->row(round: $round, motion: $motion, vote: $vote);
				}
			}
		}

		return $builder->newestFirst(rows: $rows);
	}//end getHistory()

	/**
	 * The closed voting rounds of one motion.
	 *
	 * @param string $motionId The motion UUID
	 *
	 * @return array<int, array<string,mixed>> The closed rounds.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function closedRoundsForMotion(string $motionId): array {
		$objectService = $this->objectService();
		$objectService->setRegister($this->registerSlug());
		$objectService->setSchema('voting-round');
		$roundEntities = $objectService->findAll(
			['filters' => ['_relations.motion' => $motionId]]
		);

		$closed = [];
		foreach ($roundEntities as $roundEntity) {
			$round = $roundEntity->jsonSerialize();
			// Only include closed rounds. `isset()` is already false for null,
			// so the `!== null` this replaces could never be reached as false.
			if (isset($round['closedAt']) === true) {
				$closed[] = $round;
			}
		}

		return $closed;
	}//end closedRoundsForMotion()

	/**
	 * Fold one closed round's ballots into the running tally.
	 *
	 * @param array<string,int> $tally The running tally, updated in place
	 * @param string $roundId The voting round UUID
	 * @param string $participantId The participant UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function accumulateRound(array &$tally, string $roundId, string $participantId): void {
		$votes = $this->participantVotes(roundId: $roundId, participantId: $participantId);
		if (count($votes) > 0) {
			$tally['participated']++;
			foreach ($votes as $vote) {
				$this->accumulateVote(tally: $tally, vote: $vote);
			}
		}

		// Count proxies received: find proxy votes in this round where this
		// participant was the delegator (a relation entry with type='delegator').
		$tally['proxiesReceived'] += $this->proxiesReceived(
			roundId: $roundId,
			participantId: $participantId
		);

	}//end accumulateRound()

	/**
	 * Fold one ballot's value and proxy status into the running tally.
	 *
	 * @param array<string,int> $tally The running tally, updated in place
	 * @param array<string,mixed> $vote The ballot
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function accumulateVote(array &$tally, array $vote): void {
		$countKey = match (($vote['value'] ?? null)) {
			'for' => 'votesFor',
			'against' => 'votesAgainst',
			'abstain' => 'votesAbstain',
			default => null,
		};

		if ($countKey !== null) {
			$tally[$countKey]++;
		}

		// An isProxy=true ballot means this participant voted as proxy on
		// behalf of someone else (they cast the proxy, i.e. proxiesGiven).
		if ((bool)($vote['isProxy'] ?? false) === true) {
			$tally['proxiesGiven']++;
		}

	}//end accumulateVote()

	/**
	 * The participant's own ballots in one round.
	 *
	 * @param string $roundId The voting round UUID
	 * @param string $participantId The participant UUID
	 *
	 * @return array<int, array<string,mixed>> The ballots.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function participantVotes(string $roundId, string $participantId): array {
		$objectService = $this->objectService();
		$objectService->setRegister($this->registerSlug());
		$objectService->setSchema('vote');
		$voteEntities = $objectService->findAll(
			[
				'filters' => [
					'_relations.voting-round' => $roundId,
					'_relations.participant' => $participantId,
				],
			]
		);

		return array_map(static fn ($e) => $e->jsonSerialize(), $voteEntities);
	}//end participantVotes()

	/**
	 * How many proxy votes in one round name this participant as delegator.
	 *
	 * @param string $roundId The voting round UUID
	 * @param string $participantId The participant UUID
	 *
	 * @return int The number of proxies received.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function proxiesReceived(string $roundId, string $participantId): int {
		$objectService = $this->objectService();
		$objectService->setRegister($this->registerSlug());
		$objectService->setSchema('vote');
		$proxyVoteEntities = $objectService->findAll(
			[
				'filters' => [
					'_relations.voting-round' => $roundId,
					'isProxy' => true,
				],
			]
		);

		$received = 0;
		foreach ($proxyVoteEntities as $proxyVoteEntity) {
			$proxyVote = $proxyVoteEntity->jsonSerialize();
			if ($this->namesDelegator(relations: ($proxyVote['relations'] ?? []), participantId: $participantId) === true) {
				$received++;
			}
		}

		return $received;
	}//end proxiesReceived()

	/**
	 * Whether a vote's relations name the participant as delegator.
	 *
	 * @param mixed $relations The vote's relations structure
	 * @param string $participantId The participant UUID
	 *
	 * @return bool True when the participant is the delegator.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function namesDelegator(mixed $relations, string $participantId): bool {
		foreach (($relations ?? []) as $rel) {
			if ($this->isDelegatorRelation(rel: $rel, participantId: $participantId) === true) {
				return true;
			}
		}

		return false;
	}//end namesDelegator()

	/**
	 * Whether one relations entry marks the participant as the delegator.
	 *
	 * @param mixed  $rel           One relations entry
	 * @param string $participantId The participant UUID
	 *
	 * @return bool True when the entry names the participant as delegator.
	 */
	private function isDelegatorRelation(mixed $rel, string $participantId): bool {
		return (is_array($rel) === true
			&& ($rel['schema'] ?? '') === 'participant'
			&& ($rel['id'] ?? '') === $participantId
			&& ($rel['type'] ?? '') === 'delegator');
	}//end isDelegatorRelation()
}//end class
