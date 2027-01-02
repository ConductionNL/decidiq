<?php

/**
 * Decidiq Voting Deadline Reminder Service
 *
 * Finds open voting rounds whose deadline falls within the next 24 hours
 * and notifies participants who have not voted yet
 * (nextcloud-integration spec, notification requirement).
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
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use Closure;
use DateTimeImmutable;
use OCA\Decidiq\Kernel\Contracts\VotingDeadlineReminderServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * 24-hour pre-deadline voting reminders.
 *
 * Selection contract: a round needs a reminder when it is open (no
 * closedAt, or a closedAt the chair preset for a moment still ahead), its
 * deadline (votingDeadline, else that preset closedAt) falls within the next
 * REMINDER_WINDOW seconds (and has not already passed), and it has no
 * deadlineReminderSentAt marker. After sending, the marker is stamped via
 * saveObject so the hourly job never reminds twice.
 *
 * Audience: the members of the round's meeting minus those whose ballot is
 * already on file, resolved by VotingReminderAudience.
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * @psalm-api Reached through VotingDeadlineReminderServiceInterface, so psalm sees no caller of its public methods.
 */
class VotingDeadlineReminderService implements VotingDeadlineReminderServiceInterface {

	/**
	 * Reminder window before the deadline, in seconds (24 hours).
	 *
	 * @var int
	 */
	public const REMINDER_WINDOW = 86400;

	/**
	 * Resolves the members a round's reminder goes to.
	 *
	 * @var VotingReminderAudience
	 */
	private readonly VotingReminderAudience $audience;

	/**
	 * Constructor for VotingDeadlineReminderService.
	 *
	 * @param ContainerInterface $container DI container (lazy-loads OpenRegister services)
	 * @param LoggerInterface $logger The logger
	 * @param VotingReminderAudience|null $audience Who a reminder goes to (built from the container when omitted)
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		?VotingReminderAudience $audience = null,
	) {
		$this->audience = ($audience ?? new VotingReminderAudience(container: $container, logger: $logger));
	}//end __construct()

	/**
	 * Pure window check: is the deadline within (0, REMINDER_WINDOW] of now?
	 *
	 * @param string $deadline ISO-8601 deadline timestamp
	 * @param int $now Current unix timestamp
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return bool True when the deadline is upcoming within the window
	 */
	public function isWithinReminderWindow(string $deadline, int $now): bool {
		if ($deadline === '') {
			return false;
		}

		try {
			$timestamp = (new DateTimeImmutable($deadline))->getTimestamp();
		} catch (Throwable) {
			return false;
		}

		$delta = ($timestamp - $now);
		return ($delta > 0 && $delta <= self::REMINDER_WINDOW);
	}//end isWithinReminderWindow()

	/**
	 * Find open voting rounds that need a deadline reminder now.
	 *
	 * @param int $now Current unix timestamp
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return array<int, array<string, mixed>> Round payloads needing a reminder
	 */
	public function findRoundsNeedingReminder(int $now): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			// The register and schema belong INSIDE `filters`: as top-level config
			// keys OpenRegister ignores them, so the scan matched nothing (#1379).
			$rows = $objectService->findAll(
				[
					'filters' => [
						'register' => 'decidiq',
						'schema' => 'voting-round',
					],
				]
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: failed to scan voting rounds for deadline reminders',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		$due = [];
		foreach ($rows as $entity) {
			$row = $this->audience->rowToArray(entity: $entity);
			if ($row !== null && $this->roundNeedsReminder(row: $row, now: $now) === true) {
				$due[] = $row;
			}
		}

		return $due;
	}//end findRoundsNeedingReminder()

	/**
	 * Whether one voting-round row is still open, unreminded, and inside the window.
	 *
	 * A closing time the chair sets when opening the round is stored as
	 * closedAt (VoteCastGuard refuses ballots after it) and mirrored to
	 * votingDeadline. A closedAt that is still ahead therefore means "closes
	 * then", not "closed", and serves as the deadline when votingDeadline is
	 * absent (rounds opened before the mirror existed) (#1379).
	 *
	 * Note `($x ?? '') === ''` is already true for a missing OR null value, so
	 * no separate null test is needed on either marker.
	 *
	 * @param array<string, mixed> $row One voting-round payload
	 * @param int $now Current unix timestamp
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return bool True when this round needs a deadline reminder
	 */
	private function roundNeedsReminder(array $row, int $now): bool {
		$closedAt = (string)($row['closedAt'] ?? '');
		$alreadySent = (($row['deadlineReminderSentAt'] ?? '') !== '');
		if ($alreadySent === true || $this->isClosed(closedAt: $closedAt, now: $now) === true) {
			return false;
		}

		$deadline = (string)($row['votingDeadline'] ?? '');
		if ($deadline === '') {
			$deadline = $closedAt;
		}

		return $this->isWithinReminderWindow(deadline: $deadline, now: $now);

	}//end roundNeedsReminder()

	/**
	 * Whether a round's closedAt marks it closed at $now.
	 *
	 * Empty means open; an unparseable value is treated as closed so a
	 * malformed round never triggers a reminder.
	 *
	 * @param string $closedAt The round's closedAt value
	 * @param int $now Current unix timestamp
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return bool True when the round is closed
	 */
	private function isClosed(string $closedAt, int $now): bool {
		if ($closedAt === '') {
			return false;
		}

		try {
			return (new DateTimeImmutable($closedAt))->getTimestamp() <= $now;
		} catch (Throwable) {
			return true;
		}

	}//end isClosed()

	/**
	 * Send the reminder for one round and stamp the sent marker.
	 *
	 * Audience: meeting participants who have not cast a vote in this
	 * round yet (motion → meeting → participants walk; participants
	 * without a nextcloudUserId link are skipped).
	 *
	 * @param array<string, mixed> $round Round payload (from findRoundsNeedingReminder)
	 * @param int $now Current unix timestamp (marker value)
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return int Number of reminder notifications sent
	 */
	public function remindRound(array $round, int $now): int {
		$roundId = self::roundIdOf(round: $round);
		if ($roundId === '' || class_exists('OCA\OpenRegister\Service\ObjectService') === false) {
			return 0;
		}

		try {
			return $this->remindLoaded(round: $round, now: $now);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: deadline reminder failed for round',
				['roundId' => $roundId, 'exception' => $e->getMessage()]
			);
			return 0;
		}//end try

	}//end remindRound()

	/**
	 * Remind the members who have not voted yet, now, at the chair's or secretary's request.
	 *
	 * Unlike remindRound() this does not stamp the deadline-reminder marker, so the
	 * automatic reminder before the deadline still runs.
	 *
	 * @param array<string, mixed> $round The voting round row (with an id)
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return int Number of reminder notifications sent
	 */
	public function remindPending(array $round): int {
		$roundId = self::roundIdOf(round: $round);
		if ($roundId === '' || class_exists('OCA\\OpenRegister\\Service\\ObjectService') === false) {
			return 0;
		}

		try {
			return $this->notifyPending(round: $round, roundId: $roundId);
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: requested reminder failed for round', ['roundId' => $roundId, 'exception' => $e->getMessage()]);
			return 0;
		}

	}//end remindPending()

	/**
	 * Send the reminder to every member of the round who has not voted.
	 *
	 * @param array<string, mixed> $round   The voting round row
	 * @param string               $roundId UUID of the round
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return int Notifications successfully sent
	 */
	private function notifyPending(array $round, string $roundId): int {
		$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		$sender        = $this->reminderSender(notificationService: $this->container->get('OpenRegisterNotificationService'), roundId: $roundId);

		return array_sum(array_map($sender, $this->audience->pendingUserIds(objectService: $objectService, round: $round, roundId: $roundId)));

	}//end notifyPending()

	/**
	 * The id of a voting round row.
	 *
	 * @param array<string, mixed> $round The round row
	 *
	 * @return string The id, or '' when it has none
	 */
	private static function roundIdOf(array $round): string {
		return (string)($round['id'] ?? ($round['@self']['id'] ?? ''));
	}//end roundIdOf()

	/**
	 * Remind a round's pending voters and stamp the round as reminded.
	 *
	 * @param array<string, mixed> $round The voting round row (with an id)
	 * @param int                  $now   Current unix timestamp
	 *
	 * @return int Notifications successfully sent
	 */
	private function remindLoaded(array $round, int $now): int {
		$roundId = self::roundIdOf(round: $round);
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$notificationService = $this->container->get('OpenRegisterNotificationService');

		$pending = $this->audience->pendingUserIds(objectService: $objectService, round: $round, roundId: $roundId);
		$sent = array_sum(array_map($this->reminderSender(notificationService: $notificationService, roundId: $roundId), $pending));

		$this->stampReminded(objectService: $objectService, round: array_replace($round, ['deadlineReminderSentAt' => gmdate('Y-m-d\TH:i:s\Z', $now)]));

		$this->logger->info(
			'Decidiq: voting deadline reminders sent',
			['roundId' => $roundId, 'sent' => $sent, 'pending' => count($pending)]
		);

		return $sent;
	}//end remindLoaded()

	/**
	 * A sender that reminds one voter of the round and answers 1 when the
	 * notification went out, 0 (logged) when it failed.
	 *
	 * @param object $notificationService OpenRegister's notification service
	 * @param string $roundId             UUID of the round
	 *
	 * @return Closure(string): int
	 */
	private function reminderSender(object $notificationService, string $roundId): Closure {
		return fn (string $uid): int => $this->tryReminder(
			send: static fn () => $notificationService->sendNotification(
				userId: $uid,
				title: 'Voting deadline approaching',
				message: 'A voting round closes within 24 hours and your vote has not been cast yet.',
				deepLink: '/voting-rounds/' . $roundId
			),
			logContext: ['roundId' => $roundId, 'uid' => $uid]
		);
	}//end reminderSender()

	/**
	 * Send one reminder: 1 when it went out, 0 (logged) when it failed.
	 *
	 * @param Closure              $send       Sends the notification
	 * @param array<string, mixed> $logContext Round and user, for the failure log
	 *
	 * @return int
	 */
	private function tryReminder(Closure $send, array $logContext): int {
		try {
			$send();
			return 1;
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: deadline reminder notification failed',
				$logContext + ['exception' => $e->getMessage()]
			);
			return 0;
		}
	}//end tryReminder()

	/**
	 * Save the round with its reminder marker.
	 *
	 * The marker is stamped even when the audience was empty: the round was
	 * evaluated and must not be re-scanned every hour until the deadline.
	 *
	 * @param object               $objectService OpenRegister's ObjectService
	 * @param array<string, mixed> $round         The round with its marker
	 *
	 * @return void
	 */
	private function stampReminded(object $objectService, array $round): void {
		$objectService->saveObject(
			object: $round,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'voting-round'),
				uuid: self::roundIdOf(round: $round)
			)
		);
	}//end stampReminded()

	/**
	 * Run a full reminder sweep (called by the hourly background job).
	 *
	 * @param int $now Current unix timestamp
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return int Total notifications sent across all due rounds
	 */
	#[Override]
	public function run(int $now): int {
		$total = 0;
		foreach ($this->findRoundsNeedingReminder(now: $now) as $round) {
			$total += $this->remindRound(round: $round, now: $now);
		}

		return $total;
	}//end run()
}//end class
