<?php

/**
 * Decidiq Vote Cast Guard
 *
 * Enforces everything a cast vote must satisfy before a ballot is written: the
 * round is open, the caster is a member of the owning meeting, the caster holds
 * a formal proxy grant from the claimed delegator, and no proxy has already
 * been registered for that delegator in the round.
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
 * @spec openspec/specs/user-settings/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\NotificationPreferenceServiceInterface;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Fail-closed eligibility rules for the vote-casting path.
 *
 * Extracted from VotingService::castVote(), where these checks were roughly a
 * hundred lines of nested branching inside a 229-line method. Every rejection
 * throws — this class never returns a "permitted" boolean the caller could
 * forget to check.
 *
 * @spec openspec/specs/voting-system/spec.md
 * @spec openspec/specs/user-settings/spec.md
 *
 * Declarative expression tried (object-access-contract): `{"meeting": {"$memberOf": {"schema":
 * "participant", "property": "meeting", "match": "nextcloudUserId"}}}` on the ballot.
 * Why it fails:
 * - the ballot does not exist yet when the guard runs, and what it checks (round open, a formal proxy grant
 *   from the claimed delegator, no earlier proxy in the round) are write invariants across several objects,
 *   not access to one object's own data.
 */
class VoteCastGuard {
	use TranslatesParameterisedText;


	/**
	 * The rejection used for both the secret and the open one-proxy-per-round check.
	 *
	 * @var string
	 */
	private const ALREADY_REGISTERED = 'A proxy vote is already registered for this participant in this voting round.';

	/**
	 * Constructor for the VoteCastGuard.
	 *
	 * @param ContainerInterface $container The DI container (for ObjectService)
	 * @param LoggerInterface $logger The logger
	 * @param ObjectRelationFilter $relationFilter Exact-id scoping for relation-filtered result sets
	 * @param VoterTokenSecret $tokens Derives the secret-ballot delegator token
	 * @param ParticipantResolver $participantResolver Resolves a meeting's participants
	 * @param AmendmentOrderService $amendmentOrder Resolves the meeting behind a round
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ObjectRelationFilter $relationFilter,
		private readonly VoterTokenSecret $tokens,
		private readonly ParticipantResolver $participantResolver,
		private readonly AmendmentOrderService $amendmentOrder,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Load a voting round and assert it is currently accepting votes.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array<string,mixed> The open voting round.
	 *
	 * @throws RuntimeException When the round is missing, closed or not yet opened.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function loadOpenRound(string $votingRoundId): array {
		$roundEntity = $this->objectService->find(id: $votingRoundId, options: new ObjectFindOptions(register: 'decidiq', schema: 'voting-round'));
		if ($roundEntity === null) {
			throw new RuntimeException('Voting round not found.');
		}

		$round = $roundEntity->jsonSerialize();
		$this->assertCastable(round: $round);

		return $round;
	}//end loadOpenRound()

	/**
	 * Refuse a round that is closed, not yet opened or written.
	 *
	 * @param array<string,mixed> $round The voting round
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the round cannot take a meeting cast.
	 */
	private function assertCastable(array $round): void {
		// Closing stamps closedAt with the current second, so a cast in that same
		// second is already late: the round is closed from its closedAt on.
		if (($round['closedAt'] ?? null) !== null && strtotime($round['closedAt']) <= time()) {
			throw new RuntimeException($this->translate(text: 'The voting round is closed.'));
		}

		if (($round['openedAt'] ?? null) === null) {
			throw new RuntimeException($this->translate(text: 'The voting round has not been opened yet.'));
		}

		// A written round is answered by its electorate snapshot only and never
		// reaches the meeting-participant path (voting-written-resolution, D3).
		if (($round['procedure'] ?? 'in-meeting') === 'written') {
			throw new RuntimeException('A written round is answered by the members it was put to, not as a meeting participant');
		}
	}//end assertCastable()

	/**
	 * Verify the participant belongs to the meeting that owns the round (#300).
	 *
	 * The round is linked to a Motion (or an Amendment, which resolves through
	 * its parent motion); the Motion is linked to a Meeting via its relations.
	 * When no meeting can be resolved the membership check is skipped — there is
	 * nothing to check against.
	 *
	 * @param array<string,mixed> $round The voting round
	 * @param string $participantId The casting participant UUID
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the participant is not a meeting member.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function assertMeetingMembership(array $round, string $participantId): void {
		$meetingId = $this->amendmentOrder->resolveMeetingIdForRound(round: $round);
		if ($meetingId === null) {
			return;
		}

		$meetingParticipants = $this->participantResolver->resolveMeetingParticipants(meetingId: $meetingId);
		$memberIds = array_column($meetingParticipants, 'id');
		if (in_array($participantId, $memberIds, true) === false) {
			throw new RuntimeException($this->translate(text: 'This participant is not a member of the meeting.'));
		}

	}//end assertMeetingMembership()

	/**
	 * The id the caller votes under in the round's meeting: their participant
	 * row, or the row their active membership of the body gives them.
	 *
	 * @param array<string, mixed> $round        The voting round.
	 * @param string               $nextcloudUid The signed-in user.
	 *
	 * @return string|null The id, or null when the caller is not in the meeting's electorate.
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	public function casterIn(array $round, string $nextcloudUid): ?string {
		$meetingId = $this->amendmentOrder->resolveMeetingIdForRound(round: $round);
		if ($meetingId === null || $nextcloudUid === '') {
			return null;
		}

		$rows = array_filter(
			$this->participantResolver->resolveMeetingParticipants(meetingId: $meetingId),
			fn (array $row): bool => $this->participantResolver->accountOf(row: $row) === $nextcloudUid
		);
		$ids  = array_values(array_filter(array_map(static fn (array $row): string => (string)($row['id'] ?? ''), $rows)));

		return ($ids[0] ?? null);
	}//end casterIn()

	/**
	 * Assert the caster holds a formal proxy from the claimed delegator.
	 *
	 * User-settings spec — "Delegate cannot vote without explicit proxy": an
	 * absence delegation (configured in personal settings) covers notifications
	 * and read access only. When the caster IS the configured absence delegate
	 * of the claimed delegator, the rejection names that fact and points at the
	 * formal proxy (volmacht) granting process. The formal grant check stays
	 * authoritative either way — both branches deny the vote.
	 *
	 * @param array<string, mixed> $round The voting round
	 * @param string $participantId The casting participant UUID
	 * @param string $delegatorId The claimed delegator UUID
	 * @param string|null $callerUid The casting user's Nextcloud UID, when known
	 *
	 * @return void
	 *
	 * @throws RuntimeException When no formal proxy grant exists.
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	public function assertGrant(array $round, string $participantId, string $delegatorId, ?string $callerUid): void {
		if ($this->grantExists(round: $round, participantId: $participantId, delegatorId: $delegatorId) === true) {
			return;
		}

		if ($this->hasAbsenceDelegation(delegatorId: $delegatorId, participantId: $participantId, callerUid: $callerUid) === true) {
			throw new RuntimeException(
				$this->translate(text: 'Delegation does not include voting rights. A formal proxy (volmacht) is required for voting.')
				. ' Grant one via the voting round proxy process (POST /apps/decidiq/api/voting-rounds/{id}/proxy).'
			);
		}

		throw new RuntimeException(
			$this->translate(text: 'No valid proxy found: the participant has not received a proxy from this grantor.')
		);

	}//end assertGrant()

	/**
	 * Assert no proxy vote is already registered for this delegator in this round.
	 *
	 * For secret rounds participant relations are suppressed for anonymity, so
	 * the check is keyed on the deterministic delegatorToken (HMAC) instead of
	 * the delegator's participant id.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param string $delegatorId The claimed delegator UUID
	 * @param bool $isSecret Whether the round is a secret ballot
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a proxy is already registered.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function assertNotAlreadyRegistered(string $votingRoundId, string $delegatorId, bool $isSecret): void {
		$registered = match ($isSecret) {
			true => $this->secretProxyRegistered(votingRoundId: $votingRoundId, delegatorId: $delegatorId),
			false => $this->openProxyRegistered(votingRoundId: $votingRoundId, delegatorId: $delegatorId),
		};
		if ($registered === true) {
			throw new RuntimeException($this->translate(text: self::ALREADY_REGISTERED));
		}

	}//end assertNotAlreadyRegistered()

	/**
	 * Whether a secret-ballot proxy vote for this delegator token exists in the round.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param string $delegatorId The claimed delegator UUID
	 *
	 * @return bool True when a vote with the delegator token exists.
	 */
	private function secretProxyRegistered(string $votingRoundId, string $delegatorId): bool {
		$existing = $this->votesInRound(
			votingRoundId: $votingRoundId,
			extraFilters: [
				'delegatorToken' => $this->tokens->delegatorToken(
					delegatorId: $delegatorId,
					votingRoundId: $votingRoundId
				),
			]
		);

		return empty($existing) === false;

	}//end secretProxyRegistered()

	/**
	 * Whether an open-ballot proxy vote naming this delegator exists in the round.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param string $delegatorId The claimed delegator UUID
	 *
	 * @return bool True when a proxy vote carries this delegator relation.
	 */
	private function openProxyRegistered(string $votingRoundId, string $delegatorId): bool {
		$existingProxies = $this->votesInRound(votingRoundId: $votingRoundId, extraFilters: ['isProxy' => true]);
		foreach ($existingProxies as $proxyVoteEntity) {
			$proxyVote = $proxyVoteEntity->jsonSerialize();
			foreach (($proxyVote['relations'] ?? []) as $rel) {
				if ($this->isDelegatorRelation(relation: $rel, delegatorId: $delegatorId) === true) {
					return true;
				}
			}
		}

		return false;

	}//end openProxyRegistered()

	/**
	 * Whether the round carries a Proxy note granting this delegation.
	 *
	 * @param array<string, mixed> $round The voting round
	 * @param string $participantId The casting participant UUID
	 * @param string $delegatorId The claimed delegator UUID
	 *
	 * @return bool True when a formal grant is present.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function grantExists(array $round, string $participantId, string $delegatorId): bool {
		foreach (($round['notes'] ?? []) as $note) {
			if (($note['title'] ?? '') !== 'Proxy') {
				continue;
			}

			$body = json_decode($note['body'] ?? '{}', true);
			if (($body['fromParticipantId'] ?? '') === $delegatorId
				&& ($body['toParticipantId'] ?? '') === $participantId
			) {
				return true;
			}
		}

		return false;
	}//end grantExists()

	/**
	 * Whether one relation entry marks the given participant as delegator.
	 *
	 * @param mixed $relation One entry of a vote's relations structure
	 * @param string $delegatorId The claimed delegator UUID
	 *
	 * @return bool True when the relation is this delegator's delegator link.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	private function isDelegatorRelation(mixed $relation, string $delegatorId): bool {
		if (is_array($relation) === false) {
			return false;
		}

		return ($relation['schema'] ?? '') === 'participant'
			&& ($relation['id'] ?? '') === $delegatorId
			&& ($relation['type'] ?? '') === 'delegator';

	}//end isDelegatorRelation()

	/**
	 * Whether the caster is the configured absence delegate of the delegator.
	 *
	 * Matches the stored delegate identifier against both the caster's
	 * participant UUID and their Nextcloud UID (the settings UI stores NC
	 * UIDs). Fail-closed for the gate's purpose: when the preference service
	 * is unavailable the method returns false and the caller falls back to
	 * the generic no-proxy rejection — the vote is denied either way.
	 *
	 * @param string $delegatorId The claimed delegator (participant UUID or NC UID)
	 * @param string $participantId The casting participant UUID
	 * @param string|null $callerUid The casting user's Nextcloud UID, when known
	 *
	 * @return bool True when an absence delegation is configured.
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function hasAbsenceDelegation(string $delegatorId, string $participantId, ?string $callerUid): bool {
		try {
			$prefService = $this->container->get(NotificationPreferenceServiceInterface::class);
			if ($prefService instanceof NotificationPreferenceServiceInterface === false) {
				return false;
			}

			return $this->delegatedTo(
				prefService: $prefService,
				delegatorId: $delegatorId,
				delegateIds: [$participantId, $callerUid]
			);
		} catch (Throwable $e) {
			// Both outcomes deny the vote; this only selects the error text.
			$this->logger->debug('Decidiq: delegation consult failed', ['error' => $e->getMessage()]);
		}

		return false;
	}//end hasAbsenceDelegation()

	/**
	 * Whether the delegator has an active delegation to any of the given delegate ids.
	 *
	 * @param NotificationPreferenceServiceInterface $prefService The preference service
	 * @param string $delegatorId The claimed delegator
	 * @param array<int, string|null> $delegateIds Candidate delegate ids (null or empty are skipped)
	 *
	 * @return bool True when one candidate holds an active delegation.
	 */
	private function delegatedTo(NotificationPreferenceServiceInterface $prefService, string $delegatorId, array $delegateIds): bool {
		foreach ($delegateIds as $delegateId) {
			if ($delegateId === null || $delegateId === '') {
				continue;
			}

			if ($prefService->hasActiveDelegationTo(delegatorId: $delegatorId, delegateId: $delegateId) === true) {
				return true;
			}
		}

		return false;

	}//end delegatedTo()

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
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('vote');

		return $this->relationFilter->matching(
			entities: $this->objectService->findAll(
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
}//end class
