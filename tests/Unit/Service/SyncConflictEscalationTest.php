<?php

/**
 * The seven-day reminder over open sync conflicts: who is reminded, which
 * conflicts, and only once.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\SyncConflictEscalation;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
class SyncConflictEscalationTest extends TestCase {

	private const NOW = '2026-11-29T03:00:00+00:00';

	/**
	 * The conflicts by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $conflicts = [];

	/**
	 * Every reminder: [user, object id, subject, parameters].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $sent = [];

	/**
	 * Four conflicts: one due, one too young, one already reminded, one resolved.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->conflicts = [
			'c-due'      => ['status' => 'open', 'field' => 'location', 'localObjectType' => 'meeting', 'detectedAt' => '2026-11-20T10:00:00+00:00'],
			'c-young'    => ['status' => 'open', 'field' => 'title', 'localObjectType' => 'agenda-item', 'detectedAt' => '2026-11-25T10:00:00+00:00'],
			'c-reminded' => [
				'status'          => 'open',
				'field'           => 'title',
				'localObjectType' => 'meeting',
				'detectedAt'      => '2026-11-01T10:00:00+00:00',
				'escalatedAt'     => '2026-11-09T03:00:00+00:00',
			],
			'c-resolved' => ['status' => 'resolved-local', 'field' => 'title', 'localObjectType' => 'meeting', 'detectedAt' => '2026-11-01T10:00:00+00:00'],
		];
		$this->sent = [];
	}//end setUp()

	/**
	 * A conflict open for more than seven days reminds each recipient once and is marked.
	 *
	 * @return void
	 */
	public function testAConflictOpenForMoreThanSevenDaysRemindsEachRecipientOnce(): void {
		$reminded = $this->sweeper()->sweep(now: new DateTimeImmutable(self::NOW));

		self::assertSame(expected: 1, actual: $reminded);
		self::assertSame(
			expected: [
				['clerk', 'c-due', 'sync_conflict_open', ['title' => 'location (meeting)']],
				['root', 'c-due', 'sync_conflict_open', ['title' => 'location (meeting)']],
			],
			actual: $this->sent
		);
		self::assertSame(expected: self::NOW, actual: $this->conflicts['c-due']['escalatedAt']);
		self::assertArrayNotHasKey(key: 'escalatedAt', array: $this->conflicts['c-young']);
	}//end testAConflictOpenForMoreThanSevenDaysRemindsEachRecipientOnce()

	/**
	 * The next day's sweep reminds of nothing again.
	 *
	 * @return void
	 */
	public function testTheNextSweepDoesNotRemindAgain(): void {
		$sweeper = $this->sweeper();
		$sweeper->sweep(now: new DateTimeImmutable(self::NOW));
		$this->sent = [];

		self::assertSame(expected: 0, actual: $sweeper->sweep(now: new DateTimeImmutable('2026-11-30T03:00:00+00:00')));
		self::assertSame(expected: [], actual: $this->sent);
	}//end testTheNextSweepDoesNotRemindAgain()

	/**
	 * A conflict without a readable found-on time is left alone.
	 *
	 * @return void
	 */
	public function testAConflictWithoutAFoundOnTimeIsSkipped(): void {
		$this->conflicts = [
			'c-x' => ['status' => 'open', 'field' => 'title', 'detectedAt' => 'not a date'],
			'c-y' => ['status' => 'open', 'field' => 'title'],
		];

		self::assertSame(expected: 0, actual: $this->sweeper()->sweep(now: new DateTimeImmutable(self::NOW)));
		self::assertSame(expected: [], actual: $this->sent);
	}//end testAConflictWithoutAFoundOnTimeIsSkipped()

	/**
	 * A reminder that cannot be sent is logged and the sweep goes on.
	 *
	 * @return void
	 */
	public function testAFailedSendIsLoggedAndTheConflictStillMarked(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::exactly(count: 2))->method('warning');

		self::assertSame(expected: 1, actual: $this->sweeper(failSends: true, logger: $logger)->sweep(now: new DateTimeImmutable(self::NOW)));
		self::assertSame(expected: self::NOW, actual: $this->conflicts['c-due']['escalatedAt']);
	}//end testAFailedSendIsLoggedAndTheConflictStillMarked()

	/**
	 * The sweep over the in-memory conflicts.
	 *
	 * @param bool                 $failSends Whether notify() throws
	 * @param LoggerInterface|null $logger    The logger
	 *
	 * @return SyncConflictEscalation
	 */
	private function sweeper(bool $failSends=false, ?LoggerInterface $logger=null): SyncConflictEscalation {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (): array {
				$rows = [];
				foreach ($this->conflicts as $id => $row) {
					if ($row['status'] === 'open') {
						$rows[] = ['id' => $id, '@self' => []] + $row;
					}
				}

				return ['results' => $rows];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->conflicts[(string)$options->uuid] = $object;
				$entity = $this->createMock(originalClassName: ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn($object);
				$entity->method('getUuid')->willReturn($options->uuid);
				return $entity;
			}
		);

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('get')->willReturnCallback(
			fn (string $groupId): ?IGroup => match ($groupId) {
				'decidiq-secretariat' => $this->group(uids: ['clerk']),
				'admin'               => $this->group(uids: ['root', 'clerk']),
				default               => null,
			}
		);

		$manager = $this->createMock(originalClassName: IManager::class);
		$manager->method('createNotification')->willReturnCallback(fn (): INotification => $this->notification());
		$manager->method('notify')->willReturnCallback(
			function (INotification $notification) use ($failSends): void {
				if ($failSends === true) {
					throw new \RuntimeException('notifications down');
				}

				$this->sent[] = [$notification->getUser(), $notification->getObjectId(), $notification->getSubject(), $notification->getSubjectParameters()];
			}
		);

		return new SyncConflictEscalation(
			objectService: $objects,
			groupManager: $groups,
			notifications: $manager,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end sweeper()

	/**
	 * A group with these users.
	 *
	 * @param array<int, string> $uids The user ids
	 *
	 * @return IGroup
	 */
	private function group(array $uids): IGroup {
		$users = [];
		foreach ($uids as $uid) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[] = $user;
		}

		$group = $this->createMock(originalClassName: IGroup::class);
		$group->method('getUsers')->willReturn($users);
		return $group;
	}//end group()

	/**
	 * A notification that remembers what was set on it.
	 *
	 * @return INotification
	 */
	private function notification(): INotification {
		$state = new \ArrayObject();
		$notification = $this->createMock(originalClassName: INotification::class);
		foreach (['setApp' => 'app', 'setUser' => 'user', 'setDateTime' => 'time'] as $setter => $key) {
			$notification->method($setter)->willReturnCallback(
				function (mixed $value) use ($state, $key, $notification): INotification {
					$state[$key] = $value;
					return $notification;
				}
			);
		}

		$notification->method('setObject')->willReturnCallback(
			function (string $type, string $id) use ($state, $notification): INotification {
				$state['objectId'] = $id;
				return $notification;
			}
		);
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters) use ($state, $notification): INotification {
				$state['subject'] = $subject;
				$state['parameters'] = $parameters;
				return $notification;
			}
		);
		$notification->method('getUser')->willReturnCallback(static fn (): string => (string)$state['user']);
		$notification->method('getObjectId')->willReturnCallback(static fn (): string => (string)$state['objectId']);
		$notification->method('getSubject')->willReturnCallback(static fn (): string => (string)$state['subject']);
		$notification->method('getSubjectParameters')->willReturnCallback(static fn (): array => (array)$state['parameters']);
		return $notification;
	}//end notification()
}//end class
