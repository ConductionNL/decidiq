<?php

/**
 * Decidiq Advisory Vote Service
 *
 * Advisory (non-statutory) citizen votes on a BudgetProposal.
 *
 * Extracted from VotingService so the advisory path — no quorum, no secret
 * ballot, no proxy, voor/tegen only — cannot be confused with, or accidentally
 * mixed into, the statutory VotingRound tallies. That separation is an
 * invariant of the voting-system spec, and it is easier to hold when the two
 * live in different classes.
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
 * @spec openspec/specs/voting-system/spec.md
 * @spec openspec/specs/citizen-participation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * Advisory citizen votes on BudgetProposals, kept separate from the statutory
 * VotingRound tallies.
 *
 * @spec openspec/specs/voting-system/spec.md
 * @spec openspec/specs/citizen-participation/spec.md
 *
 * @psalm-api Built by Nextcloud's container for a routes.php controller, which psalm cannot see.
 */
class AdvisoryVoteService {

	/**
	 * Exact-id scoping for OpenRegister relation filters.
	 *
	 * @var ObjectRelationFilter
	 */
	private ObjectRelationFilter $relationFilter;

	/**
	 * Constructor for AdvisoryVoteService.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
		$this->relationFilter = new ObjectRelationFilter();

	}//end __construct()

	/**
	 * Record one advisory citizen vote and return the recomputed tally.
	 *
	 * The integrity rules are:
	 * - one vote per citizen per proposal (duplicate => RuntimeException);
	 * - atomic upsert via a deterministic @self.slug so concurrent casts converge;
	 * - the proposal tally is recomputed by counting CitizenVote objects, never mixed
	 *   with statutory VotingRound Vote tallies (separation invariant).
	 *
	 * No quorum, no secret ballot, no proxy — voor/tegen only. The caller
	 * (BudgetVotingService) enforces the voting-window guard; this method enforces
	 * the value enum and the one-vote-per-citizen integrity.
	 *
	 * @param string $proposalId The validated BudgetProposal UUID.
	 * @param string $voterId The authenticated citizen NC UID.
	 * @param string $value 'voor' | 'tegen'.
	 *
	 * @return array<string,mixed> ['vote' => <CitizenVote>, 'votesFor' => int, 'votesAgainst' => int].
	 *
	 * @throws \RuntimeException When the proposal is missing or a duplicate vote exists.
	 * @throws \InvalidArgumentException When the value is not voor/tegen.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function applyAdvisoryTally(string $proposalId, string $voterId, string $value): array {
		if (in_array($value, ['voor', 'tegen'], true) === false) {
			throw new InvalidArgumentException("Advisory vote value must be 'voor' or 'tegen'");
		}

		$objectService = $this->objectService();
		$ballot        = ['proposalId' => $proposalId, 'voterId' => $voterId, 'value' => $value];
		$this->assertFirstVote(objectService: $objectService, ballot: $ballot);

		$vote  = self::voteRow(ballot: $ballot);
		$saved = $objectService->saveObject(
			object: $vote,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'citizen-vote'))
		);
		$savedArr = $this->normaliseSaved(saved: $saved, fallback: $vote);

		// Re-tally all CitizenVotes for this proposal (atomic count path) and persist
		// onto the BudgetProposal. CitizenVote objects only — never statutory Votes.
		$tally = $this->tallyAdvisoryProposal(proposalId: $proposalId);

		return [
			'vote' => $savedArr,
			'votesFor' => $tally['votesFor'],
			'votesAgainst' => $tally['votesAgainst'],
		];

	}//end applyAdvisoryTally()

	/**
	 * Refuse a second advisory vote by the same citizen on the same proposal.
	 *
	 * @param object                                                $objectService OpenRegister's object service.
	 * @param array{proposalId: string, voterId: string, value: string} $ballot        The ballot.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the citizen has already voted.
	 */
	private function assertFirstVote(object $objectService, array $ballot): void {
		foreach ($this->existingVotes(objectService: $objectService, ballot: $ballot) as $existingEntity) {
			$existingVote = $existingEntity->jsonSerialize();
			if ((string)($existingVote['voterId'] ?? '') === $ballot['voterId']) {
				throw new RuntimeException('Citizen has already voted on this proposal');
			}
		}
	}//end assertFirstVote()

	/**
	 * The citizen's earlier votes on the proposal.
	 *
	 * Duplicate detection — reuse the relation filter (the statutory dedup path):
	 * scope to the proposal, then to the voterId.
	 *
	 * The filter key comes from ObjectRelationFilter::filterFor(), NOT from the
	 * schema slug. `_relations.budget-proposal` — what this call site used to
	 * hand-write — can never match: OpenRegister keys the `_relations` JSONB by
	 * the property path it walked (`relations.0.id`), never by the related
	 * schema's slug, so the query returned ZERO rows on a healthy HTTP 200 and
	 * this guard let every duplicate through. Measured on a live instance:
	 * voting twice as the same user produced two CitizenVote rows sharing one
	 * idempotency slug, both answered 201.
	 *
	 * @param object                                                $objectService OpenRegister's object service.
	 * @param array{proposalId: string, voterId: string, value: string} $ballot        The ballot.
	 *
	 * @return array<int, object>
	 */
	private function existingVotes(object $objectService, array $ballot): array {
		$objectService->setRegister('decidiq');
		$objectService->setSchema('citizen-vote');

		return $this->relationFilter->matching(
			entities: $objectService->findAll(
				[
					'filters' => ($this->relationFilter->filterFor(targetId: $ballot['proposalId']) + ['voterId' => $ballot['voterId']]),
				]
			),
			schema: 'budget-proposal',
			targetId: $ballot['proposalId']
		);
	}//end existingVotes()

	/**
	 * The CitizenVote row, with a deterministic slug for an atomic upsert (same idempotency strategy as castVote()).
	 *
	 * @param array{proposalId: string, voterId: string, value: string} $ballot The ballot.
	 *
	 * @return array<string, mixed>
	 */
	private static function voteRow(array $ballot): array {
		$proposalId = $ballot['proposalId'];

		return [
			'@self' => ['slug' => 'cvote-' . substr($proposalId, 0, 8) . '-' . substr(hash('sha256', $ballot['voterId']), 0, 16)],
			'voteValue' => $ballot['value'],
			'voterId' => $ballot['voterId'],
			'proposalId' => $proposalId,
			'weight' => 1,
			'isProxy' => false,
			'castAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'relations' => [
				['register' => 'decidiq', 'schema' => 'budget-proposal', 'id' => $proposalId],
			],
		];
	}//end voteRow()

	/**
	 * Recount advisory CitizenVotes for a BudgetProposal and persist the tally.
	 *
	 * @param string $proposalId The BudgetProposal UUID.
	 *
	 * @return array{votesFor:int,votesAgainst:int} The recomputed advisory tally.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function tallyAdvisoryProposal(string $proposalId): array {
		$objectService = $this->objectService();

		$objectService->setRegister('decidiq');
		$objectService->setSchema('citizen-vote');
		// Same correction as applyAdvisoryTally(): the filter key is
		// ObjectRelationFilter::filterFor()'s, not the schema slug. With
		// `_relations.budget-proposal` this query returned nothing, so every
		// advisory tally wrote back votesFor=0 / votesAgainst=0 over real votes.
		$voteEntities = $this->relationFilter->matching(
			entities: $objectService->findAll(['filters' => $this->relationFilter->filterFor(targetId: $proposalId)]),
			schema: 'budget-proposal',
			targetId: $proposalId
		);

		[$for, $against] = self::countVotes(voteEntities: $voteEntities);
		$this->writeTally(proposalId: $proposalId, tally: ['votesFor' => $for, 'votesAgainst' => $against]);

		return [
			'votesFor' => $for,
			'votesAgainst' => $against,
		];

	}//end tallyAdvisoryProposal()

	/**
	 * Count the voor and tegen votes among citizen votes.
	 *
	 * @param iterable<mixed> $voteEntities The proposal's CitizenVote entities
	 *
	 * @return array{0: int, 1: int} Votes for, votes against.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private static function countVotes(iterable $voteEntities): array {
		$counts = ['voor' => 0, 'tegen' => 0];
		foreach ($voteEntities as $voteEntity) {
			$val = (string)($voteEntity->jsonSerialize()['voteValue'] ?? '');
			if (isset($counts[$val]) === true) {
				$counts[$val]++;
			}
		}

		return [$counts['voor'], $counts['tegen']];
	}//end countVotes()

	/**
	 * Write the recounted tally onto the budget proposal, when it exists.
	 *
	 * @param string                                  $proposalId The BudgetProposal UUID
	 * @param array{votesFor: int, votesAgainst: int} $tally      The recount
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function writeTally(string $proposalId, array $tally): void {
		$objectService  = $this->objectService();
		$proposalEntity = $objectService->find(id: $proposalId, options: new ObjectFindOptions(register: 'decidiq', schema: 'budget-proposal'));
		if ($proposalEntity === null) {
			return;
		}

		$proposal = array_merge($proposalEntity->jsonSerialize(), $tally);
		// The recount is a trusted write (BudgetProposalTallyGuardListener).
		ProposalTallyWriteScope::run(
			write: fn (): mixed => $objectService->saveObject(
				object: $proposal,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'budget-proposal'))
			)
		);
	}//end writeTally()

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

	/**
	 * Normalise the result of ObjectService::saveObject() to an array.
	 *
	 * @param mixed $saved The value returned by saveObject().
	 * @param array<string, mixed> $fallback The original object payload.
	 *
	 * @return array<string, mixed> The persisted object as an array.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function normaliseSaved(mixed $saved, array $fallback): array {
		return (new SavedObjectNormaliser())->toArray(saved: $saved, fallback: $fallback);
	}//end normaliseSaved()
}//end class
