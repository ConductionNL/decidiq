<?php

/**
 * Decidiq Vote Cast Parts
 *
 * The collaborators of the cast-a-vote path, built together.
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
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The eligibility guard, the seat-holder guard and the ballot factory of
 * VoteCastingService. The ballot factory owns the token secret; the guard
 * uses the same one.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
class VoteCastParts {

	/**
	 * Fail-closed eligibility rules a cast must pass.
	 *
	 * @var VoteCastGuard
	 */
	public readonly VoteCastGuard $guard;

	/**
	 * Assembles the ballot payload.
	 *
	 * @var VoteBallotFactory
	 */
	public readonly VoteBallotFactory $ballots;

	/**
	 * Refuses a member whose seat a substitute holds, and a non-voting
	 * participant who holds no seat (bodies-substitute-mandate-swap).
	 *
	 * @var SeatHolderGuard
	 */
	public readonly SeatHolderGuard $seats;

	/**
	 * Logs a cast vote to the activity feed.
	 *
	 * @var VoteCastActivity
	 */
	public readonly VoteCastActivity $activity;

	/**
	 * Constructor for VoteCastParts.
	 *
	 * @param LoggerInterface        $logger              The logger
	 * @param ParticipantResolver    $participantResolver Resolves a meeting's participants
	 * @param AmendmentOrderService  $amendmentOrder      Resolves the meeting behind a round
	 * @param ObjectRelationFilter   $relationFilter      Exact-id scoping for relation-filtered result sets
	 * @param ObjectServiceInterface $objectService       OpenRegister's published object service
	 * @param ContainerInterface     $container           DI container
	 * @param IL10N|null             $l10n                Translates the guards' refusals
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function __construct(
		LoggerInterface $logger,
		ParticipantResolver $participantResolver,
		AmendmentOrderService $amendmentOrder,
		ObjectRelationFilter $relationFilter,
		ObjectServiceInterface $objectService,
		ContainerInterface $container,
		?IL10N $l10n=null,
	) {
		$this->ballots = new VoteBallotFactory(container: $container, logger: $logger);
		$this->guard   = new VoteCastGuard(
			container: $container,
			logger: $logger,
			relationFilter: $relationFilter,
			tokens: $this->ballots->tokens(),
			participantResolver: $participantResolver,
			amendmentOrder: $amendmentOrder,
			objectService: $objectService,
			l10n: $l10n
		);
		$this->seats   = new SeatHolderGuard(
			amendmentOrder: $amendmentOrder,
			participantResolver: $participantResolver,
			objectService: $objectService,
			logger: $logger,
			l10n: $l10n
		);
		$this->activity = new VoteCastActivity(container: $container);

	}//end __construct()

	/**
	 * Check a ballot against its round's voting method and answer the value
	 * to store: `ranked` for a full ranking on a ranked-choice round, the
	 * value as cast on any other round (REQ-PRF-002).
	 *
	 * @param array<string,mixed> $round The open round.
	 * @param string $value The value cast.
	 * @param array<int, mixed>|null $ranking The ranking cast, or null.
	 *
	 * @return string The value to store.
	 *
	 * @throws InvalidArgumentException When the ballot does not fit the round.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-002-members-rank-candidates-in-order-of-preference-when-voting
	 */
	public function ballotValue(array $round, string $value, ?array $ranking): string {
		return (new RankedBallotRules())->ballotValue(round: $round, value: $value, ranking: $ranking);
	}//end ballotValue()
}//end class
