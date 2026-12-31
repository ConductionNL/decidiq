<?php

/**
 * WatermarkCacheSweepJob Unit Tests
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Decidiq\BackgroundJob\WatermarkCacheSweepJob;
use OCA\Decidiq\Service\WatermarkCache;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The sweep keeps the instance's today, not UTC's.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Decidiq\BackgroundJob\WatermarkCacheSweepJob::class)]
class WatermarkCacheSweepJobTest extends TestCase {

	/**
	 * At 23:30 UTC on 2 October it is already 3 October in Amsterdam.
	 *
	 * @return void
	 */
	public function testItSweepsEverythingButTheLocalToday(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-10-02 23:30:00', new DateTimeZone('UTC')));
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Amsterdam'));
		$cache = $this->createMock(WatermarkCache::class);
		$cache->expects($this->once())->method('sweep')->with('2026-10-03')->willReturn(2);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('Decidiq: watermark cache swept', ['removed' => 2, 'kept' => '2026-10-03']);

		$job = new WatermarkCacheSweepJob($time, $cache, $zone, $logger);
		$run = new \ReflectionMethod($job, 'run');
		$run->invoke($job, null);
	}//end testItSweepsEverythingButTheLocalToday()

	/**
	 * A sweep that removes nothing logs nothing.
	 *
	 * @return void
	 */
	public function testAnEmptySweepLogsNothing(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-10-02 12:00:00', new DateTimeZone('UTC')));
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('UTC'));
		$cache = $this->createMock(WatermarkCache::class);
		$cache->expects($this->once())->method('sweep')->with('2026-10-02')->willReturn(0);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');

		$job = new WatermarkCacheSweepJob($time, $cache, $zone, $logger);
		$run = new \ReflectionMethod($job, 'run');
		$run->invoke($job, null);
	}//end testAnEmptySweepLogsNothing()
}//end class
