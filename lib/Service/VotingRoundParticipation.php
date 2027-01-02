<?php

/**
 * Decidiq Voting Round Participation
 *
 * How many of the members a round was opened to have voted, and the manual
 * reminder to the ones who have not. Counts only: no ballot value and no voter
 * is ever returned.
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
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Participation counts of an open round and the chair's reminder to non-voters.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
class VotingRoundParticipation {

	/**
	 * Constructor for VotingRoundParticipation.
	 *
	 * @param VotingRoundResults     $results   Reads the round and counts its ballots
	 * @param VotingReminderAudience $audience  Resolves the members and the ones who have not voted
	 * @param ContainerInterface     $container DI container (lazy-loads OpenRegister's notification service)
	 * @param LoggerInterface        $logger    The logger
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	public function __construct(
		private readonly VotingRoundResults $results,
		private readonly VotingReminderAudience $audience,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The number of invited members and of ballots cast in a round.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array{invited: int, voted: int}|null The counts, or null when the round does not exist
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md#requirement-req-rbd-002-votinground-panel-shows-a-live-distribution-progress-counter
	 */
	public function distribution(string $votingRoundId): ?array {
		$round = $this->results->findRound(votingRoundId: $votingRoundId);
		$live  = $this->results->liveCounts(votingRoundId: $votingRoundId);
		if ($round === null || $live === null) {
			return null;
		}

		$invited = count($this->audience->memberUserIds(round: $round));

		return [
			'invited' => $invited,
			'voted'   => $live['cast'],
		];
	}//end distribution()

	/**
	 * Remind the members who have not voted yet.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return int|null How many members were reminded, or null when the round does not exist
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md#requirement-req-rbd-003-chair-or-secretary-can-send-a-repeat-notification-to-non-voters
	 */
	public function remind(string $votingRoundId): ?int {
		$round = $this->results->findRound(votingRoundId: $votingRoundId);
		if ($round === null) {
			return null;
		}

		if ($this->isClosed(round: $round) === true) {
			return 0;
		}

		$objectService       = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$notificationService = $this->container->get('OpenRegisterNotificationService');
		$pending = $this->audience->pendingUserIds(objectService: $objectService, round: $round, roundId: $votingRoundId);

		$sent = 0;
		foreach ($pending as $uid) {
			$sent += $this->remindOne(notificationService: $notificationService, uid: $uid, votingRoundId: $votingRoundId);
		}

		$this->logger->info('Decidiq: manual voting reminder sent', ['roundId' => $votingRoundId, 'sent' => $sent, 'pending' => count($pending)]);

		return $sent;
	}//end remind()

	/**
	 * Whether the round's closing time has passed; an unreadable value counts as closed.
	 *
	 * @param array<string, mixed> $round The round payload
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	private function isClosed(array $round): bool {
		$closedAt = (string)($round['closedAt'] ?? '');
		if ($closedAt === '') {
			return false;
		}

		try {
			return (new DateTimeImmutable($closedAt))->getTimestamp() <= time();
		} catch (Throwable) {
			return true;
		}
	}//end isClosed()

	/**
	 * Remind one member: 1 when the notification went out, 0 (logged) when it failed.
	 *
	 * @param object $notificationService OpenRegister's notification service
	 * @param string $uid                 The member's Nextcloud user id
	 * @param string $votingRoundId       The voting round UUID
	 *
	 * @return int
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	private function remindOne(object $notificationService, string $uid, string $votingRoundId): int {
		try {
			$notificationService->sendNotification(
				userId: $uid,
				title: 'Your vote is still open',
				message: 'A voting round is open and your vote has not been cast yet.',
				deepLink: '/voting-rounds/' . $votingRoundId
			);
			return 1;
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: manual voting reminder failed', ['roundId' => $votingRoundId, 'uid' => $uid, 'exception' => $e->getMessage()]);
			return 0;
		}
	}//end remindOne()
}//end class
