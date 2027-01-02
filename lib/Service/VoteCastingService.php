<?php

/**
 * Decidiq Vote Casting Service
 *
 * Implements the cast-a-vote path: round state guard, meeting membership,
 * proxy rules, duplicate detection and the idempotent ballot write.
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
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The cast-a-vote path, extracted from VotingService.
 *
 * VotingService::castVote() was a 229-line method with a cyclomatic complexity
 * of 33 and an NPath complexity above three million. This class is now only the
 * orchestration and the duplicate-ballot lookup: the eligibility rules live in
 * VoteCastGuard and the payload assembly in VoteBallotFactory.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
class VoteCastingService {

	/**
	 * The guards and the ballot factory of the cast path.
	 *
	 * @var VoteCastParts
	 */
	private readonly VoteCastParts $parts;

	/**
	 * Constructor for the VoteCastingService.
	 *
	 * @param LoggerInterface $logger The logger
	 * @param ParticipantResolver $participantResolver Resolves a meeting's participants
	 * @param AmendmentOrderService $amendmentOrder Resolves the meeting behind a round
	 * @param ObjectRelationFilter $relationFilter Exact-id scoping for relation-filtered result sets
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service (ADR-084)
	 * @param ContainerInterface $container DI container — VoterTokenSecret, VoteBallotFactory and VoteCastGuard still resolve through it
	 * @param RecusalGuard $recusal Keeps a member recused on the matter out of the vote (bod-10)
	 * @param IL10N|null $l10n Translates the guards' refusals
	 * @param VoteCastActivity|null $activity Logs a cast vote to the activity feed
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-10-10-bodies-substitute-mandate-swap/specs/meeting-attendees/spec.md#requirement-req-msw-002-while-a-substitution-is-active-the-substitute-votes-for-the-seat
	 */
	public function __construct(
		LoggerInterface $logger,
		ParticipantResolver $participantResolver,
		AmendmentOrderService $amendmentOrder,
		private readonly ObjectRelationFilter $relationFilter,
		private readonly ObjectServiceInterface $objectService,
		ContainerInterface $container,
		private readonly RecusalGuard $recusal,
		?IL10N $l10n=null,
		private readonly ?VoteCastActivity $activity=null,
	) {
		$this->parts = new VoteCastParts(
			logger: $logger,
			participantResolver: $participantResolver,
			amendmentOrder: $amendmentOrder,
			relationFilter: $relationFilter,
			objectService: $objectService,
			container: $container,
			l10n: $l10n
		);

	}//end __construct()

	/**
	 * Cast a vote in a VotingRound.
	 *
	 * Checks the round is open, verifies the participant is a member of the
	 * meeting that owns the round (#300), prevents duplicates (overwrites
	 * existing vote), and enforces one-proxy-per-round for proxy votes. A
	 * refusal (the round is not open, the caller is not a meeting member, or
	 * the proxy rules are violated) is a RuntimeException from the guards.
	 *
	 * @param VoteCast    $cast      The ballot: round, caster, choice and proxy
	 * @param string|null $callerUid The authenticated Nextcloud UID of the casting user
	 *
	 * @return array<string,mixed> The created/updated Vote object
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 * @spec openspec/specs/user-settings/spec.md
	 * @spec openspec/specs/motion-amendment/spec.md
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-002-members-rank-candidates-in-order-of-preference-when-voting
	 * @spec openspec/changes/archive/2026-10-10-bodies-substitute-mandate-swap/specs/meeting-attendees/spec.md#requirement-req-msw-002-while-a-substitution-is-active-the-substitute-votes-for-the-seat
	 */
	public function castVote(VoteCast $cast, ?string $callerUid = null): array {
		$round = $this->parts->guard->loadOpenRound(votingRoundId: $cast->votingRoundId);

		// A ranked-choice round takes a full ranking and stores value `ranked`;
		// any other round refuses a ranking (REQ-PRF-002). Checked before
		// anything is read or written for the ballot.
		$cast = $cast->forRound(
			value: $this->parts->ballotValue(round: $round, value: $cast->value(), ranking: $cast->ranking()),
			isSecret: (bool)($round['isSecret'] ?? false)
		);

		$this->assertMayCast(round: $round, cast: $cast, callerUid: $callerUid);

		return $this->persistVote(round: $round, cast: $cast);
	}//end castVote()

	/**
	 * The id the signed-in user votes under in an open round, or null when the
	 * round is not open or the user is not in its meeting's electorate.
	 *
	 * @param string $roundId      The voting round.
	 * @param string $nextcloudUid The signed-in user.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	public function casterOf(string $roundId, string $nextcloudUid): ?string {
		try {
			$round = $this->parts->guard->loadOpenRound(votingRoundId: $roundId);
		} catch (RuntimeException) {
			return null;
		}

		return $this->parts->guard->casterIn(round: $round, nextcloudUid: $nextcloudUid);
	}//end casterOf()

	/**
	 * Refuse a ballot the caster may not cast: not a member, no seat, recused, or a proxy without a grant.
	 *
	 * @param array<string, mixed> $round     The open voting round.
	 * @param VoteCast             $cast      The ballot.
	 * @param string|null          $callerUid The signed-in user, for the proxy grant check.
	 *
	 * @return void
	 */
	private function assertMayCast(array $round, VoteCast $cast, ?string $callerUid): void {
		$this->parts->guard->assertMeetingMembership(round: $round, participantId: $cast->participantId);
		$this->parts->seats->assertHoldsSeat(round: $round, participantId: $cast->participantId);

		// The ballot counts for the delegator on a proxy vote, for the caster
		// otherwise; a member recused on the matter does not vote (bod-10).
		$this->recusal->assertNotRecused(round: $round, participantId: $cast->ballotOwner());

		$this->assertProxyGrant(round: $round, cast: $cast, callerUid: $callerUid);
	}//end assertMayCast()

	/**
	 * For a proxy ballot: the delegator granted the caster the vote and has not voted already.
	 *
	 * @param array<string, mixed> $round     The open voting round.
	 * @param VoteCast             $cast      The ballot.
	 * @param string|null          $callerUid The signed-in user.
	 *
	 * @return void
	 */
	private function assertProxyGrant(array $round, VoteCast $cast, ?string $callerUid): void {
		if ($cast->isDelegated() === false) {
			return;
		}

		$delegatorId = (string)$cast->delegatorId();
		$guard       = $this->parts->guard;
		$guard->assertGrant(round: $round, participantId: $cast->participantId, delegatorId: $delegatorId, callerUid: $callerUid);
		$guard->assertNotAlreadyRegistered(votingRoundId: $cast->votingRoundId, delegatorId: $delegatorId, isSecret: $cast->isSecret());
	}//end assertProxyGrant()

	/**
	 * Build the vote record and save it.
	 *
	 * @param array<string, mixed> $round The open voting round.
	 * @param VoteCast             $cast  The ballot, already fitted to the round.
	 *
	 * @return array<string, mixed> The saved vote
	 */
	private function persistVote(array $round, VoteCast $cast): array {
		$vote = $this->parts->ballots->buildVote(
			cast: $cast,
			existingVote: $this->existingOwnVote(cast: $cast),
			votingMethod: (string)($round['votingMethod'] ?? '')
		);

		$saved = $this->objectService()->saveObject(
			object: $vote,
			options: (new RegisterOptions())->save(schema: 'vote')
		);

		// The saveObject() call returns an ObjectEntity; normalise to satisfy the `: array` return type.
		$result = $this->normaliseSaved(saved: $saved, fallback: $vote);
		$this->activity?->publish(round: $round, vote: $result);

		return $result;
	}//end persistVote()

	/**
	 * The ballot this cast overwrites, when there is one.
	 *
	 * A proxy ballot never overwrites: assertNotAlreadyRegistered() has just
	 * refused any earlier proxy ballot for the delegator, and the holder's own
	 * ballot is a different vote that must survive (a holder casts their own
	 * vote and the one they were given).
	 *
	 * @param VoteCast $cast The settled ballot
	 *
	 * @return array<string,mixed>|null The existing own vote, or null.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function existingOwnVote(VoteCast $cast): ?array {
		if ($cast->isDelegated() === true) {
			return null;
		}

		return $this->findExistingVote(cast: $cast);
	}//end existingOwnVote()

	/**
	 * Find this participant's existing own ballot in the round, when there is one.
	 *
	 * For secret rounds the participant relation is suppressed for anonymity,
	 * so dedup is keyed on a deterministic voterToken instead. Proxy ballots
	 * the participant cast for someone else are not their own ballot and are
	 * skipped, so an own vote never overwrites a proxy vote.
	 *
	 * @param VoteCast $cast The settled ballot
	 *
	 * @return array<string,mixed>|null The existing vote, or null.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function findExistingVote(VoteCast $cast): ?array {
		foreach ($this->existingVoteEntities(cast: $cast) as $entity) {
			$vote = $entity->jsonSerialize();
			if ((bool)($vote['isProxy'] ?? false) === true) {
				continue;
			}

			return $vote;
		}

		return null;
	}//end findExistingVote()

	/**
	 * Query the ballot entities that would collide with this cast.
	 *
	 * @param VoteCast $cast The settled ballot
	 *
	 * @return array<int, mixed> The colliding vote entities.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function existingVoteEntities(VoteCast $cast): array {
		if ($cast->isSecret() === true) {
			return $this->votesInRound(
				votingRoundId: $cast->votingRoundId,
				extraFilters: [
					'voterToken' => $this->parts->ballots->tokens()->voterToken(
						participantId: $cast->participantId,
						votingRoundId: $cast->votingRoundId
					),
				]
			);
		}

		// Scope to this round in the query, then to this participant in PHP, to
		// get an exact dedup match.
		//
		// The participant leg is deliberately NOT a second relation filter. Both
		// legs would have to be keyed `_relations.relations` (see
		// ObjectRelationFilter) and would collide into a single array key, so one
		// of the two ids would be silently dropped — a dedup check that quietly
		// stops deduping. matching() below re-checks the participant on the round
		// -scoped set, which is exact and cannot collide.
		return $this->relationFilter->matching(
			entities: $this->votesInRound(votingRoundId: $cast->votingRoundId, extraFilters: []),
			schema: 'participant',
			targetId: $cast->participantId
		);

	}//end existingVoteEntities()

	/**
	 * Fetch the votes of one round, scoped to that round exactly.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param array<string, mixed> $extraFilters Additional OpenRegister filters
	 *
	 * @return array<int, mixed> The matching vote entities.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function votesInRound(string $votingRoundId, array $extraFilters): array {
		$objectService = $this->objectService();
		$objectService->setRegister('decidiq');
		$objectService->setSchema('vote');

		return $this->relationFilter->matching(
			entities: $objectService->findAll(
				[
					'filters' => array_merge(
						$this->relationFilter->filterFor(targetId: $votingRoundId),
						$extraFilters
					),
				]
			),
			schema: 'voting-round',
			targetId: $votingRoundId
		);

	}//end votesInRound()

	/**
	 * Normalise the result of ObjectService::saveObject() to an array.
	 *
	 * @param mixed $saved The value returned by saveObject()
	 * @param array<string, mixed> $fallback The original object payload
	 *
	 * @return array<string, mixed> The persisted object as an array.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function normaliseSaved(mixed $saved, array $fallback): array {
		if (is_object($saved) === true && method_exists($saved, 'jsonSerialize') === true) {
			return $saved->jsonSerialize();
		}

		if (is_array($saved) === true) {
			return $saved;
		}

		return $fallback;
	}//end normaliseSaved()

	/**
	 * Resolve OpenRegister ObjectService.
	 *
	 * @return object The OpenRegister ObjectService.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()
}//end class
