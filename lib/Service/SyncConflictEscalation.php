<?php

/**
 * Decidiq Sync Conflict Escalation
 *
 * Reminds the secretariat and the administrators of each sync conflict that
 * has been open for more than seven days, once per conflict: the reminder
 * time is kept on the conflict (`escalatedAt`), so the next day's sweep skips
 * it.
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
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateInterval;
use DateTime;
use DateTimeImmutable;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IGroupManager;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The seven-day reminder sweep over open sync conflicts.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
class SyncConflictEscalation {

	/**
	 * The groups reminded, Nextcloud's admins included.
	 */
	private const RECIPIENT_GROUPS = ['decidiq-secretariat', 'decidiq-administrators', 'decidesk-administrators', 'admin'];

	/**
	 * How long a conflict stays open before the reminder.
	 */
	private const OPEN_FOR = 'P7D';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object facade
	 * @param IGroupManager          $groupManager  The recipient groups
	 * @param IManager               $notifications Nextcloud's notification manager
	 * @param LoggerInterface        $logger        Logs a reminder that could not be sent
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IGroupManager $groupManager,
		private readonly IManager $notifications,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Remind the recipients of every conflict open for more than seven days
	 * that has not been reminded of yet.
	 *
	 * @param DateTimeImmutable $now The time of the sweep
	 *
	 * @return int The number of conflicts reminded of.
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	public function sweep(DateTimeImmutable $now): int {
		$cutoff = $now->sub(new DateInterval(self::OPEN_FOR));
		$due = array_filter(
			$this->openConflicts(),
			fn (array $conflict): bool => $this->isDue(conflict: $conflict, cutoff: $cutoff)
		);
		if ($due === []) {
			return 0;
		}

		$recipients = $this->recipients();
		foreach ($due as $conflict) {
			$this->escalate(conflict: $conflict, recipients: $recipients, now: $now);
		}

		return count($due);
	}//end sweep()

	/**
	 * Notify every recipient of one overdue conflict and stamp it as escalated.
	 *
	 * @param array<string, mixed> $conflict   The open conflict.
	 * @param array<int, string>   $recipients The users to notify.
	 * @param DateTimeImmutable    $now        The sweep time.
	 *
	 * @return void
	 */
	private function escalate(array $conflict, array $recipients, DateTimeImmutable $now): void {
		foreach ($recipients as $uid) {
			$this->notify(uid: $uid, conflict: $conflict, now: $now);
		}

		$uuid = (string)$conflict['id'];
		unset($conflict['id'], $conflict['@self']);
		$conflict['escalatedAt'] = $now->format(DATE_ATOM);
		(new SystemObjectStore())->write(objectService: $this->objectService, schema: 'sync-conflict', object: $conflict, uuid: $uuid);
	}//end escalate()

	/**
	 * Whether a conflict is open, older than the cutoff and not reminded of.
	 *
	 * @param array<string, mixed> $conflict The conflict
	 * @param DateTimeImmutable    $cutoff   Seven days before the sweep
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function isDue(array $conflict, DateTimeImmutable $cutoff): bool {
		if (($conflict['status'] ?? '') !== 'open' || empty($conflict['escalatedAt']) === false) {
			return false;
		}

		try {
			$detected = new DateTimeImmutable((string)($conflict['detectedAt'] ?? ''));
		} catch (Throwable) {
			return false;
		}

		return ($conflict['detectedAt'] ?? '') !== '' && $detected < $cutoff;
	}//end isDue()

	/**
	 * The open conflicts, in system context.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function openConflicts(): array {
		$found = $this->objectService->findAll(
			config: ['filters' => ['register' => 'decidiq', 'schema' => 'sync-conflict', 'status' => 'open']],
			_rbac: false,
			_multitenancy: false
		);
		$rows = [];
		foreach (($found['results'] ?? $found) as $entity) {
			$row = json_decode((string)json_encode($entity), true);
			if (is_array($row) === true && (string)($row['id'] ?? '') !== '') {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end openConflicts()

	/**
	 * The user ids of the secretariat and the administrators, each once.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function recipients(): array {
		$uids = [];
		foreach (self::RECIPIENT_GROUPS as $groupId) {
			foreach (($this->groupManager->get($groupId)?->getUsers() ?? []) as $user) {
				$uids[$user->getUID()] = true;
			}
		}

		return array_map('strval', array_keys($uids));
	}//end recipients()

	/**
	 * Send one reminder; a failed send is logged and does not stop the sweep.
	 *
	 * @param string               $uid      The recipient
	 * @param array<string, mixed> $conflict The conflict
	 * @param DateTimeImmutable    $now      The time of the sweep
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DateTime::createFromImmutable converts the sweep time for INotification
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function notify(string $uid, array $conflict, DateTimeImmutable $now): void {
		try {
			$this->notifications->notify($this->reminder(uid: $uid, conflict: $conflict, now: $now));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'Decidiq: a sync conflict reminder could not be sent: ' . $e->getMessage(),
				context: ['exception' => $e]
			);
		}
	}//end notify()

	/**
	 * The open-conflict reminder for one recipient.
	 *
	 * @param string               $uid      The recipient
	 * @param array<string, mixed> $conflict The conflict
	 * @param DateTimeImmutable    $now      The time of the sweep
	 *
	 * @return INotification
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DateTime::createFromImmutable converts the sweep time for INotification
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	private function reminder(string $uid, array $conflict, DateTimeImmutable $now): INotification {
		$title = sprintf('%s (%s)', (string)($conflict['field'] ?? ''), (string)($conflict['localObjectType'] ?? ''));
		return $this->notifications->createNotification()
			->setApp(AppIdentity::APP_ID)
			->setUser($uid)
			->setDateTime(DateTime::createFromImmutable($now))
			->setObject('sync-conflict', (string)$conflict['id'])
			->setSubject('sync_conflict_open', ['title' => $title]);
	}//end reminder()
}//end class
