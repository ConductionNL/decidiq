<?php

/**
 * Unit tests for VotingDeadlineReminderService's failure paths: a scan that
 * cannot read, a round without id, an unparseable closing time, one
 * notification that fails, and a round whose reminder cannot be sent at all.
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VotingDeadlineReminderService;
use OCA\Decidiq\Service\VotingReminderAudience;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\VotingDeadlineReminderService::class)]
class VotingDeadlineReminderServiceCoverageTest extends TestCase {

	private const NOW = 1781265600;

	public function testAScanThatCannotReadFindsNothingAndLogs(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no object service'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Decidiq: failed to scan voting rounds for deadline reminders',
			['exception' => 'no object service']
		);

		$service = new VotingDeadlineReminderService($container, $logger, $this->createMock(VotingReminderAudience::class));

		$this->assertSame([], $service->findRoundsNeedingReminder(self::NOW));
	}//end testAScanThatCannotReadFindsNothingAndLogs()

	public function testAnUnparseableClosingTimeReadsAsClosed(): void {
		$rows = [
			['id' => 'r-bad', 'closedAt' => 'not-a-date', 'votingDeadline' => gmdate('c', self::NOW + 3600)],
			['id' => 'r-ok', 'closedAt' => gmdate('c', self::NOW + 3600)],
		];
		$objects = new class($rows) {
			public function __construct(private array $rows) {
			}

			public function findAll(array $config = []): array {
				return $this->rows;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$audience = $this->createMock(VotingReminderAudience::class);
		$audience->method('rowToArray')->willReturnArgument(0);

		$service = new VotingDeadlineReminderService($container, $this->createMock(LoggerInterface::class), $audience);

		$this->assertSame(['r-ok'], array_column($service->findRoundsNeedingReminder(self::NOW), 'id'));
	}//end testAnUnparseableClosingTimeReadsAsClosed()

	public function testARoundWithoutIdSendsNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$service = new VotingDeadlineReminderService($container, $this->createMock(LoggerInterface::class), $this->createMock(VotingReminderAudience::class));

		$this->assertSame(0, $service->remindRound(['title' => 'No id'], self::NOW));
		$this->assertSame(0, $service->remindRound(['@self' => ['id' => '']], self::NOW));
	}//end testARoundWithoutIdSendsNothing()

	public function testOneFailedNotificationIsLoggedAndTheOthersAreStillSent(): void {
		$objects = new class {
			public array $saved = [];

			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->saved[] = [$object, $options->uuid];
				return $object;
			}
		};
		$notifications = new class {
			public array $sent = [];

			public function sendNotification(string $userId, string $title, string $message, string $deepLink): void {
				if ($userId === 'broken') {
					throw new RuntimeException('mail down');
				}

				$this->sent[] = [$userId, $deepLink];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			['OCA\OpenRegister\Service\ObjectService', $objects],
			['OpenRegisterNotificationService', $notifications],
		]);
		$audience = $this->createMock(VotingReminderAudience::class);
		$audience->method('pendingUserIds')->willReturn(['anna', 'broken', 'bert']);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Decidiq: deadline reminder notification failed',
			['roundId' => 'r-1', 'uid' => 'broken', 'exception' => 'mail down']
		);

		$sent = (new VotingDeadlineReminderService($container, $logger, $audience))->remindRound(['@self' => ['id' => 'r-1']], self::NOW);

		$this->assertSame(2, $sent);
		$this->assertSame([['anna', '/voting-rounds/r-1'], ['bert', '/voting-rounds/r-1']], $notifications->sent);
		$this->assertSame('r-1', $objects->saved[0][1]);
		$this->assertSame(gmdate('Y-m-d\TH:i:s\Z', self::NOW), $objects->saved[0][0]['deadlineReminderSentAt']);
	}//end testOneFailedNotificationIsLoggedAndTheOthersAreStillSent()

	public function testARoundWhoseReminderCannotBeSentCountsZeroAndLogs(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no notifications'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Decidiq: deadline reminder failed for round',
			['roundId' => 'r-2', 'exception' => 'no notifications']
		);

		$service = new VotingDeadlineReminderService($container, $logger, $this->createMock(VotingReminderAudience::class));

		$this->assertSame(0, $service->remindRound(['id' => 'r-2'], self::NOW));
	}//end testARoundWhoseReminderCannotBeSentCountsZeroAndLogs()
}//end class
