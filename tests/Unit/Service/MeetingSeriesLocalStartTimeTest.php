<?php

/**
 * Tests that a meeting series keeps its local start time across the clock changes.
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/specs/meeting-series/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\MeetingSeriesService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A series made in a named timezone starts at the same wall-clock time all year.
 */
#[CoversClass(\OCA\Decidiq\Service\MeetingSeriesService::class)]
class MeetingSeriesLocalStartTimeTest extends TestCase {

	/**
	 * A bare service, since expansion needs no collaborators.
	 *
	 * @return MeetingSeriesService
	 */
	private function service(): MeetingSeriesService {
		return new MeetingSeriesService(
			$this->createMock(ContainerInterface::class),
			new NullLogger(),
			$this->createMock(AuditLogService::class)
		);
	}//end service()

	/**
	 * A weekly series crossing the March change keeps 11:00 local (09:00 UTC in summer).
	 *
	 * @return void
	 */
	public function testAWeeklySeriesKeepsItsLocalTimeAcrossTheMarchChange(): void {
		$result = $this->service()->expandPattern(
			'2027-03-22T11:00:00+01:00',
			['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-04-05', 'timezone' => 'Europe/Amsterdam'],
		);

		$this->assertSame(
			['2027-03-22T11:00:00+01:00', '2027-03-29T11:00:00+02:00', '2027-04-05T11:00:00+02:00'],
			$result['dates']
		);
	}//end testAWeeklySeriesKeepsItsLocalTimeAcrossTheMarchChange()

	/**
	 * A weekly series crossing the October change keeps 11:00 local (10:00 UTC in winter).
	 *
	 * @return void
	 */
	public function testAWeeklySeriesKeepsItsLocalTimeAcrossTheOctoberChange(): void {
		$result = $this->service()->expandPattern(
			'2027-10-18T11:00:00+02:00',
			['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-11-08', 'timezone' => 'Europe/Amsterdam'],
		);

		$this->assertSame(
			['2027-10-18T11:00:00+02:00', '2027-10-25T11:00:00+02:00', '2027-11-01T11:00:00+01:00', '2027-11-08T11:00:00+01:00'],
			$result['dates']
		);
	}//end testAWeeklySeriesKeepsItsLocalTimeAcrossTheOctoberChange()

	/**
	 * A monthly series keeps its local time across a change too.
	 *
	 * @return void
	 */
	public function testAMonthlySeriesKeepsItsLocalTime(): void {
		$result = $this->service()->expandPattern(
			'2027-02-15T11:00:00+01:00',
			['frequency' => 'monthly', 'interval' => 1, 'until' => '2027-04-30', 'timezone' => 'Europe/Amsterdam'],
		);

		$this->assertSame(
			['2027-02-15T11:00:00+01:00', '2027-03-15T11:00:00+01:00', '2027-04-15T11:00:00+02:00'],
			$result['dates']
		);
	}//end testAMonthlySeriesKeepsItsLocalTime()

	/**
	 * A start given in UTC is read in the series timezone, so 10:00Z in winter is 11:00 local.
	 *
	 * @return void
	 */
	public function testAUtcStartIsReadInTheSeriesTimezone(): void {
		$result = $this->service()->expandPattern(
			'2027-03-22T10:00:00Z',
			['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-03-29', 'timezone' => 'Europe/Amsterdam'],
		);

		$this->assertSame(['2027-03-22T11:00:00+01:00', '2027-03-29T11:00:00+02:00'], $result['dates']);
	}//end testAUtcStartIsReadInTheSeriesTimezone()

	/**
	 * Without a timezone the start's own offset is kept, as before.
	 *
	 * @return void
	 */
	public function testWithoutATimezoneTheOffsetStaysFixed(): void {
		$result = $this->service()->expandPattern(
			'2027-03-22T11:00:00+01:00',
			['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-03-29']
		);

		$this->assertSame(['2027-03-22T11:00:00+01:00', '2027-03-29T11:00:00+01:00'], $result['dates']);
	}//end testWithoutATimezoneTheOffsetStaysFixed()

	/**
	 * An unknown timezone is refused, not ignored.
	 *
	 * @return void
	 */
	public function testAnUnknownTimezoneIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid timezone: Mars/Olympus');

		$this->service()->expandPattern(
			'2027-03-22T11:00:00+01:00',
			['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-03-29', 'timezone' => 'Mars/Olympus'],
		);
	}//end testAnUnknownTimezoneIsRefused()
}//end class
