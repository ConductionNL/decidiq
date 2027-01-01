<?php

/**
 * Unit tests for SeriesTimezoneRepair.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers take positional arguments.
// phpcs:disable Generic.Files.LineLength -- Test data rows read best on one line each.

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\Decidiq\Service\SeriesRepairPlan;
use OCA\Decidiq\Service\SeriesTimezoneRepair;
use OCA\Decidiq\Service\SeriesTimezoneResolver;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Old series get their timezone and their upcoming meetings move to the local start time.
 */
#[CoversClass(SeriesTimezoneRepair::class)]
#[UsesClass(SeriesRepairPlan::class)]
#[UsesClass(SeriesTimezoneResolver::class)]
final class SeriesTimezoneRepairTest extends TestCase {

	/**
	 * The repair over the given meetings and bodies, with every patch recorded.
	 *
	 * @param array<int, array<string, mixed>>   $meetings The stored meetings.
	 * @param array<string, array<string, mixed>> $bodies   The stored governance bodies by uuid.
	 * @param array<int, array<string, mixed>>   $patches  Receives every patch.
	 *
	 * @return SeriesTimezoneRepair
	 */
	private function repair(array $meetings, array $bodies, array &$patches): SeriesTimezoneRepair {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturn($meetings);
		$store->method('find')->willReturnCallback(static fn (string $schema, string $uuid): ?array => ($bodies[$uuid] ?? null));
		$store->method('patch')->willReturnCallback(
			static function (string $schema, array $data, string $uuid) use (&$patches): array {
				$patches[$uuid] = $data;

				return $data;
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn((new \DateTimeImmutable('2027-03-01T00:00:00Z'))->getTimestamp());

		return new SeriesTimezoneRepair($store, $time);

	}//end repair()

	/**
	 * A weekly Monday 11:00 Amsterdam series stored at fixed 10:00 UTC: after the clocks change the
	 * scheduled and draft meetings move to 09:00 UTC, the closed one is untouched, and the template gets the zone.
	 *
	 * @return void
	 */
	public function testUpcomingMeetingsMoveToTheLocalStartTime(): void {
		$meetings = [
			['id' => 't', 'series' => 's', 'seriesPattern' => ['frequency' => 'weekly'], 'governanceBody' => 'b', 'scheduledDate' => '2027-02-22T10:00:00Z', 'lifecycle' => 'scheduled'],
			['id' => 'm1', 'series' => 's', 'scheduledDate' => '2027-03-01T10:00:00Z', 'lifecycle' => 'closed'],
			['id' => 'm2', 'series' => 's', 'scheduledDate' => '2027-04-05T10:00:00Z', 'lifecycle' => 'scheduled'],
			['id' => 'm3', 'series' => 's', 'scheduledDate' => '2027-04-12T10:00:00Z', 'lifecycle' => 'draft'],
			['id' => 'm4', 'series' => 's', 'scheduledDate' => '2027-04-19T10:00:00Z', 'lifecycle' => 'opened'],
			['id' => 'x', 'scheduledDate' => '2027-04-19T10:00:00Z', 'lifecycle' => 'scheduled'],
		];
		$patches = [];

		$moved = $this->repair($meetings, ['b' => ['timezone' => 'Europe/Amsterdam']], $patches)->repair();

		$this->assertSame(2, $moved);
		$this->assertSame(['timezone' => 'Europe/Amsterdam'], $patches['t']);
		$this->assertSame(['scheduledDate' => '2027-04-05T09:00:00Z', 'timezone' => 'Europe/Amsterdam'], $patches['m2']);
		$this->assertSame(['scheduledDate' => '2027-04-12T09:00:00Z', 'timezone' => 'Europe/Amsterdam'], $patches['m3']);
		$this->assertSame(['t', 'm2', 'm3'], array_keys($patches), 'closed, opened and series-less meetings are untouched');
	}//end testUpcomingMeetingsMoveToTheLocalStartTime()

	/**
	 * A series that already has a timezone, one whose zone cannot be resolved, and one without a template are left alone.
	 *
	 * @return void
	 */
	public function testSeriesWithATimezoneOrNoUsableZoneAreSkipped(): void {
		$meetings = [
			['id' => 'a', 'series' => 'done', 'seriesPattern' => ['frequency' => 'weekly'], 'timezone' => 'Europe/Amsterdam', 'scheduledDate' => '2027-02-22T10:00:00Z', 'lifecycle' => 'scheduled'],
			['id' => 'a2', 'series' => 'done', 'scheduledDate' => '2027-04-05T10:00:00Z', 'lifecycle' => 'scheduled'],
			['id' => 'b', 'series' => 'nozone', 'seriesPattern' => ['frequency' => 'weekly'], 'governanceBody' => 'gone', 'scheduledDate' => '2027-02-22T10:00:00Z', 'lifecycle' => 'scheduled'],
			['id' => 'b2', 'series' => 'nozone', 'scheduledDate' => '2027-04-05T10:00:00Z', 'lifecycle' => 'scheduled'],
			['id' => 'c2', 'series' => 'notemplate', 'scheduledDate' => '2027-04-05T10:00:00Z', 'lifecycle' => 'scheduled'],
		];
		$patches = [];

		$this->assertSame(0, $this->repair($meetings, [], $patches)->repair());
		$this->assertSame([], $patches);
	}//end testSeriesWithATimezoneOrNoUsableZoneAreSkipped()

	/**
	 * A meeting whose date is already past is not moved, even when it is still scheduled.
	 *
	 * @return void
	 */
	public function testAMeetingInThePastIsNotMoved(): void {
		$meetings = [
			['id' => 't', 'series' => 's', 'seriesPattern' => ['frequency' => 'weekly'], 'timezone' => '', 'governanceBody' => 'b', 'scheduledDate' => '2027-01-04T10:00:00Z', 'lifecycle' => 'scheduled'],
			['id' => 'm1', 'series' => 's', 'scheduledDate' => '2027-01-11T10:00:00Z', 'lifecycle' => 'scheduled'],
		];
		$patches = [];

		$this->assertSame(0, $this->repair($meetings, ['b' => ['timezone' => 'Europe/Amsterdam']], $patches)->repair());
		$this->assertSame(['t'], array_keys($patches), 'only the template gets its timezone');
	}//end testAMeetingInThePastIsNotMoved()
}//end class
