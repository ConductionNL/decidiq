<?php

/**
 * The daily job runs the sync conflict reminder sweep and logs what it did.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\Decidiq\BackgroundJob\SyncConflictEscalationJob;
use OCA\Decidiq\Service\SyncConflictEscalation;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
class SyncConflictEscalationJobTest extends TestCase {

	/**
	 * The job sweeps at the clock's time and logs the reminders sent.
	 *
	 * @return void
	 */
	public function testItSweepsNowAndLogsTheReminders(): void {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn((int)(new DateTimeImmutable('2026-11-29T03:00:00Z'))->format('U'));
		$sweep = $this->createMock(originalClassName: SyncConflictEscalation::class);
		$sweep->expects(self::once())->method('sweep')
			->with(self::callback(callback: static fn (DateTimeImmutable $now): bool => $now->format(DATE_ATOM) === '2026-11-29T03:00:00+00:00'))
			->willReturn(2);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('info')->with('Decidiq: sync conflict reminders sent', ['conflicts' => 2]);

		$job = new SyncConflictEscalationJob(time: $time, escalation: $sweep, logger: $logger);
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end testItSweepsNowAndLogsTheReminders()

	/**
	 * A failed sweep is logged and nothing else.
	 *
	 * @return void
	 */
	public function testAFailedSweepIsLogged(): void {
		$time  = $this->createMock(originalClassName: ITimeFactory::class);
		$sweep = $this->createMock(originalClassName: SyncConflictEscalation::class);
		$sweep->method('sweep')->willThrowException(new \RuntimeException('register down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with('Decidiq: the sync conflict reminder sweep failed', ['reason' => 'register down']);
		$logger->expects(self::never())->method('info');

		$job = new SyncConflictEscalationJob(time: $time, escalation: $sweep, logger: $logger);
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end testAFailedSweepIsLogged()
}//end class
