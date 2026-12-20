<?php

/**
 * Decidiq Budget Voting Service
 *
 * Participatory-budget proposal submission, staff validation, advisory voting
 * (delegating to the shared tally machinery), and greedy allocation results.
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
 * @spec openspec/specs/citizen-participation/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Exception\ParticipationValidationException;
use OCA\Decidiq\Exception\ParticipationWindowClosedException;
use OCA\Decidiq\Kernel\Contracts\BudgetVotingServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IL10N;
use RuntimeException;

/**
 * Stateless service for participatory-budget proposals + advisory voting.
 *
 * Advisory voting NEVER produces a statutory decision outcome; the tally is
 * delegated to AdvisoryVoteService::applyAdvisoryTally() so there is no parallel
 * tally implementation and citizen tallies stay separate from VotingRound
 * tallies.
 *
 * @spec openspec/specs/citizen-participation/spec.md
 *
 * @psalm-api Reached through its interface from routes.php controllers, which psalm cannot see.
 */
class BudgetVotingService implements BudgetVotingServiceInterface {
	/**
	 * Constructor for BudgetVotingService.
	 *
	 * @param ParticipationLifecycleService $lifecycleService Status/deadline guards
	 * @param AdvisoryVoteService $advisoryVoteService Advisory citizen-vote tally machinery
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function __construct(
		private readonly ParticipationLifecycleService $lifecycleService,
		private readonly AdvisoryVoteService $advisoryVoteService,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Translate a refusal, falling back to the English source.
	 *
	 * @param string $text The English source string.
	 *
	 * @return string The refusal in the reader's language.
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);
	}//end translate()

	/**
	 * Resolve the OpenRegister ObjectService lazily.
	 *
	 * @return object The ObjectService instance.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()

	/**
	 * Normalise a saved ObjectEntity (or array) to an array.
	 *
	 * @param mixed $saved The saveObject() return value.
	 * @param array<string, mixed> $fallback The original payload.
	 *
	 * @return array<string, mixed> The persisted object as an array.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function normaliseSaved(mixed $saved, array $fallback): array {
		return (new SavedObjectNormaliser())->toArray(saved: $saved, fallback: $fallback);
	}//end normaliseSaved()

	/**
	 * Submit a budget proposal during a round's submission phase.
	 *
	 * Validates server-side that the round accepts proposals (status +
	 * deadline) and that requestedAmount is positive and within totalAmount.
	 *
	 * @param string $budgetId The ParticipatoryBudget round UUID.
	 * @param string $title The proposal title.
	 * @param string $description The proposal description.
	 * @param float $requested The requested amount.
	 * @param string $submitterId The citizen's NC UID.
	 * @param string $category Optional category.
	 *
	 * @return array<string, mixed> The created BudgetProposal object.
	 *
	 * @throws RuntimeException When the round is missing.
	 * @throws ParticipationWindowClosedException When the round is not accepting proposals (HTTP 400).
	 * @throws ParticipationValidationException When the amount is not positive or exceeds the round (HTTP 422).
	 * @throws InvalidArgumentException When the title is empty.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	public function submitProposal(
		string $budgetId,
		string $title,
		string $description,
		float $requested,
		string $submitterId,
		string $category = '',
	): array {
		$title = trim($title);
		if ($title === '') {
			throw new InvalidArgumentException($this->translate(text: 'Proposal title must not be empty'));
		}

		$objectService = $this->objectService();
		$round         = $this->openRound(objectService: $objectService, budgetId: $budgetId);
		self::assertRequestedAmount(round: $round, requested: $requested);

		$proposal = self::proposalRecord(
			budgetId: $budgetId,
			fields: [
				'title' => $title,
				'description' => $description,
				'requestedAmount' => $requested,
				'submitter' => $submitterId,
			]
		);

		if ($category !== '') {
			$proposal['category'] = $category;
		}

		$saved = $objectService->saveObject(
			object: $proposal,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'budget-proposal'))
		);

		return $this->normaliseSaved(saved: $saved, fallback: $proposal);
	}//end submitProposal()

	/**
	 * Read a participatory budget round that accepts proposals.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $budgetId      The ParticipatoryBudget round UUID.
	 *
	 * @return array<string, mixed> The round.
	 *
	 * @throws RuntimeException When the round is missing.
	 * @throws ParticipationWindowClosedException When the round is not accepting proposals (HTTP 400).
	 */
	private function openRound(object $objectService, string $budgetId): array {
		$roundEntity = $objectService->find(id: $budgetId, options: new ObjectFindOptions(register: 'decidiq', schema: 'participatory-budget'));
		if ($roundEntity === null) {
			throw new RuntimeException($this->translate(text: 'The participatory budget was not found.'));
		}

		$round = $roundEntity->jsonSerialize();
		if ($this->lifecycleService->budgetAcceptsProposals(round: $round) === false) {
			throw new ParticipationWindowClosedException(message: $this->translate(text: 'This budget round is not open for proposal submission'));
		}

		return $round;
	}//end openRound()

	/**
	 * Refuse a requested amount that is not positive or exceeds the round's total.
	 *
	 * @param array<string, mixed> $round     The round.
	 * @param float                $requested The requested amount.
	 *
	 * @return void
	 *
	 * @throws ParticipationValidationException When the amount is not positive or exceeds the round (HTTP 422).
	 */
	private static function assertRequestedAmount(array $round, float $requested): void {
		if ($requested <= 0) {
			throw new ParticipationValidationException(message: 'requestedAmount must be a positive number');
		}

		$total = (float)($round['totalAmount'] ?? 0);
		if ($total > 0 && $requested > $total) {
			throw new ParticipationValidationException(message: 'requestedAmount exceeds the round total amount');
		}
	}//end assertRequestedAmount()

	/**
	 * A new submitted proposal of a round, with zero votes.
	 *
	 * @param string               $budgetId The ParticipatoryBudget round UUID.
	 * @param array<string, mixed> $fields   Title, description, requestedAmount and submitter.
	 *
	 * @return array<string, mixed>
	 */
	private static function proposalRecord(string $budgetId, array $fields): array {
		return $fields + [
			'status' => 'submitted',
			'votesFor' => 0,
			'votesAgainst' => 0,
			// The schema's own reference to the round. `relations` below is not a
			// BudgetProposal property: OpenRegister keeps it only until the next
			// save, and validateProposal() saves the proposal again. Without this
			// field castAdvisoryVote() could not find the round after validation
			// and refused every vote as "voting is closed".
			'participatoryBudget' => $budgetId,
			'relations' => [
				['register' => 'decidiq', 'schema' => 'participatory-budget', 'id' => $budgetId],
			],
		];
	}//end proposalRecord()

	/**
	 * Staff-validate a submitted proposal (submitted -> validated | rejected).
	 *
	 * Only 'validated' proposals are votable.
	 *
	 * @param string $proposalId The proposal UUID.
	 * @param bool $approve True to validate, false to reject.
	 *
	 * @return array<string, mixed> The updated proposal object.
	 *
	 * @throws RuntimeException When the proposal is not found.
	 * @throws InvalidArgumentException When the proposal is not in 'submitted'.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function validateProposal(string $proposalId, bool $approve): array {
		$objectService = $this->objectService();
		$entity = $objectService->find(id: $proposalId, options: new ObjectFindOptions(register: 'decidiq', schema: 'budget-proposal'));
		if ($entity === null) {
			throw new RuntimeException($this->translate(text: 'The budget proposal was not found.'));
		}

		$proposal = $entity->jsonSerialize();
		if ((string)($proposal['status'] ?? '') !== 'submitted') {
			throw new InvalidArgumentException($this->translate(text: 'Only a submitted proposal can be validated or rejected'));
		}

		$proposal['status'] = 'rejected';
		if ($approve === true) {
			$proposal['status'] = 'validated';
		}

		// The review outcome is a trusted write (BudgetProposalTallyGuardListener).
		$saved = ProposalTallyWriteScope::run(
			write: fn (): mixed => $objectService->saveObject(
				object: $proposal,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'budget-proposal'))
			)
		);

		return $this->normaliseSaved(saved: $saved, fallback: $proposal);
	}//end validateProposal()

	/**
	 * Cast one advisory vote on a validated proposal during the voting window.
	 *
	 * Enforces the window guard (round in 'voting' + before votingDeadline,
	 * server-side) and that the proposal is 'validated', then delegates the
	 * one-vote integrity + atomic tally to the shared AdvisoryVoteService.
	 *
	 * The window guard fails CLOSED: an unresolvable or missing round is
	 * refused, not waved through.
	 *
	 * @param string $proposalId The BudgetProposal UUID.
	 * @param string $voterId The authenticated citizen NC UID.
	 * @param string $value 'voor' | 'tegen'.
	 *
	 * @return array<string, mixed> ['vote' => ..., 'votesFor' => int, 'votesAgainst' => int].
	 *
	 * @throws RuntimeException When the proposal is missing or not validated.
	 * @throws ParticipationWindowClosedException When the round cannot be established or is not in its voting window (HTTP 400).
	 * @throws InvalidArgumentException When the value is invalid.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/participation-and-engagement-authorization/spec.md#requirement-req-part-102-the-advisory-voting-window-guard-fails-closed
	 */
	public function castAdvisoryVote(string $proposalId, string $voterId, string $value): array {
		$objectService = $this->objectService();
		$entity = $objectService->find(id: $proposalId, options: new ObjectFindOptions(register: 'decidiq', schema: 'budget-proposal'));
		if ($entity === null) {
			throw new RuntimeException($this->translate(text: 'The budget proposal was not found.'));
		}

		$proposal = $entity->jsonSerialize();
		if ((string)($proposal['status'] ?? '') !== 'validated') {
			throw new RuntimeException($this->translate(text: 'Only validated proposals can be voted on'));
		}

		// The voting-window guard FAILS CLOSED. Both of these used to be silent
		// `if (... !== null)` skips, which made the window guard conditional on
		// the very data an attacker would be probing: a proposal whose round
		// could not be resolved — no `relations` entry and no flat
		// `participatoryBudget`, or a round row that has since been deleted —
		// accepted votes forever, long after `votingDeadline`, because the only
		// code that could have said no never ran. "The round could not be
		// established" is not "the round is open".
		$budgetId = $this->resolveBudgetId(proposal: $proposal);
		if ($budgetId === null) {
			throw new ParticipationWindowClosedException(message: $this->translate(text: 'Voting is closed for this budget round'));
		}

		$roundEntity = $objectService->find(id: $budgetId, options: new ObjectFindOptions(register: 'decidiq', schema: 'participatory-budget'));
		if ($roundEntity === null) {
			throw new ParticipationWindowClosedException(message: $this->translate(text: 'Voting is closed for this budget round'));
		}

		$round = $roundEntity->jsonSerialize();
		if ($this->lifecycleService->budgetAcceptsVotes(round: $round) === false) {
			throw new ParticipationWindowClosedException(message: $this->translate(text: 'Voting is closed for this budget round'));
		}

		return $this->advisoryVoteService->applyAdvisoryTally(proposalId: $proposalId, voterId: $voterId, value: $value);
	}//end castAdvisoryVote()

	/**
	 * Compute the greedy allocation result for a closed budget round.
	 *
	 * Ranks validated proposals by votesFor descending (votesAgainst then
	 * requestedAmount as deterministic tiebreakers) and funds them greedily
	 * while the running total stays within totalAmount. Funded proposals are
	 * marked 'awarded'; the rest remain 'validated'. Advisory only — never
	 * produces a statutory decision.
	 *
	 * @param string $budgetId The ParticipatoryBudget round UUID.
	 *
	 * @return array<string, mixed> Allocation summary with ranked proposals.
	 *
	 * @throws RuntimeException When the round is not found.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function calculateAllocation(string $budgetId): array {
		$objectService = $this->objectService();
		$roundEntity = $objectService->find(id: $budgetId, options: new ObjectFindOptions(register: 'decidiq', schema: 'participatory-budget'));
		if ($roundEntity === null) {
			throw new RuntimeException($this->translate(text: 'The participatory budget was not found.'));
		}

		$round = $roundEntity->jsonSerialize();
		$total = (float)($round['totalAmount'] ?? 0);

		$proposals = $this->fetchValidatedProposals(budgetId: $budgetId);

		usort($proposals, static fn (array $a, array $b): int => self::compareProposals(a: $a, b: $b));

		$allocated = 0.0;
		$ranked = [];
		foreach ($proposals as $index => $proposal) {
			$requested = (float)($proposal['requestedAmount'] ?? 0);
			$funded = false;
			if ($total <= 0 || ($allocated + $requested) <= $total) {
				$funded = true;
				$allocated += $requested;
			}

			if ($funded === true) {
				$this->persistAward(objectService: $objectService, proposal: $proposal);
			}

			$ranked[] = $this->rankedRow(proposal: $proposal, placing: ['rank' => ($index + 1), 'funded' => $funded]);
		}//end foreach

		return [
			'budgetId' => $budgetId,
			'totalAmount' => $total,
			'allocatedAmount' => $allocated,
			'proposalCount' => count($ranked),
			'proposals' => $ranked,
		];

	}//end calculateAllocation()

	/**
	 * One proposal's row in the ranked allocation.
	 *
	 * @param array<string, mixed>           $proposal The validated proposal
	 * @param array{rank: int, funded: bool} $placing  Its 1-based rank and whether the budget funds it
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function rankedRow(array $proposal, array $placing): array {
		return [
			'rank' => $placing['rank'],
			'proposalId' => (string)($proposal['id'] ?? $proposal['uuid'] ?? ''),
			'title' => (string)($proposal['title'] ?? ''),
			'requestedAmount' => (float)($proposal['requestedAmount'] ?? 0),
			'votesFor' => (int)($proposal['votesFor'] ?? 0),
			'votesAgainst' => (int)($proposal['votesAgainst'] ?? 0),
			'funded' => $placing['funded'],
		];
	}//end rankedRow()

	/**
	 * Ranking order: most votes for first, then fewest votes against, then the smallest request.
	 *
	 * @param array<string, mixed> $a A proposal.
	 * @param array<string, mixed> $b Another proposal.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private static function compareProposals(array $a, array $b): int {
		$forCmp = ((int)($b['votesFor'] ?? 0) <=> (int)($a['votesFor'] ?? 0));
		if ($forCmp !== 0) {
			return $forCmp;
		}

		$againstCmp = ((int)($a['votesAgainst'] ?? 0) <=> (int)($b['votesAgainst'] ?? 0));
		if ($againstCmp !== 0) {
			return $againstCmp;
		}

		return ((float)($a['requestedAmount'] ?? 0) <=> (float)($b['requestedAmount'] ?? 0));
	}//end compareProposals()

	/**
	 * Persist the award decision on a funded proposal that has an id.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $proposal      The funded proposal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function persistAward(object $objectService, array $proposal): void {
		if ((string)($proposal['id'] ?? $proposal['uuid'] ?? '') === '') {
			return;
		}

		$proposal['status'] = 'awarded';
		ProposalTallyWriteScope::run(
			write: fn (): mixed => $objectService->saveObject(
				object: $proposal,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'budget-proposal'))
			)
		);
	}//end persistAward()

	/**
	 * Fetch all validated/awarded proposals for a round.
	 *
	 * A BudgetProposal names its round through the FLAT `participatoryBudget`
	 * property — that is the field the portal contribution provider writes
	 * (`PortalContributionProvider::citizenActions()`, createBudgetProposal) and
	 * the one `resolveBudgetId()` falls back to. OpenRegister keys the
	 * `_relations` JSONB by that same property name, so `participatoryBudget` is
	 * the filter that matches. `_relations.participatory-budget` — the schema
	 * SLUG, which this call site used to hand-write — matches no key at all and
	 * returned zero rows on a healthy HTTP 200, so calculateAllocation() ranked an
	 * empty list and publishBudgetResults() published `proposals: []` with
	 * `participationCount: 0` for every round. relatesToBudget() below still
	 * re-checks each row, so the structured-relations write shape is not lost.
	 *
	 * @param string $budgetId The round UUID.
	 *
	 * @return array<int, array<string, mixed>> The proposal objects.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function fetchValidatedProposals(string $budgetId): array {
		$objectService = $this->objectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('budget-proposal');
		$entities = $objectService->findAll(['filters' => ['participatoryBudget' => $budgetId]]);

		$result = [];
		foreach ($entities as $entity) {
			$proposal = $entity->jsonSerialize();
			if ($this->relatesToBudget(proposal: $proposal, budgetId: $budgetId) === false) {
				continue;
			}

			$status = (string)($proposal['status'] ?? '');
			if (in_array($status, ['validated', 'awarded', 'voting'], true) === true) {
				$result[] = $proposal;
			}
		}

		return $result;
	}//end fetchValidatedProposals()

	/**
	 * Whether a proposal genuinely references the given budget round.
	 *
	 * @param array<string, mixed> $proposal The proposal object.
	 * @param string $budgetId The round UUID.
	 *
	 * @return bool True when the proposal belongs to the round.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function relatesToBudget(array $proposal, string $budgetId): bool {
		return ($this->resolveBudgetId(proposal: $proposal) === $budgetId);
	}//end relatesToBudget()

	/**
	 * Resolve the parent ParticipatoryBudget UUID from a proposal.
	 *
	 * @param array<string, mixed> $proposal The proposal object.
	 *
	 * @return string|null The round UUID, or null when unresolved.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function resolveBudgetId(array $proposal): ?string {
		$related = $this->budgetIdFromRelations(relations: ($proposal['relations'] ?? []));
		if ($related !== null) {
			return $related;
		}

		$flat = ($proposal['participatoryBudget'] ?? null);
		if (is_string($flat) === true && $flat !== '') {
			return $flat;
		}

		if (is_array($flat) === true) {
			$id = ($flat['id'] ?? $flat['uuid'] ?? '');
			if ($id !== '') {
				return (string)$id;
			}
		}

		return null;
	}//end resolveBudgetId()

	/**
	 * Resolve the ParticipatoryBudget UUID from a proposal's relations.
	 *
	 * @param mixed $relations The proposal's relations collection.
	 *
	 * @return string|null The budget UUID, or null when no usable relation exists.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function budgetIdFromRelations(mixed $relations): ?string {
		foreach ($relations as $relation) {
			if (is_array($relation) === false || ($relation['schema'] ?? '') !== 'participatory-budget') {
				continue;
			}

			$id = ($relation['id'] ?? null);
			if ($id !== null && $id !== '') {
				return (string)$id;
			}
		}

		return null;
	}//end budgetIdFromRelations()
}//end class
