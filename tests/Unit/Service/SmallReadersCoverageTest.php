<?php

/**
 * Unit tests for the small readers' guard rows: theme timeline dates of the
 * same day, a bare `bytes=-` range, a broadcast window without start, and an
 * allocation whose acts are not a list.
 *
 * @spec openspec/changes/archive/2026-11-24-publication-theme-pages/specs/public-publication/spec.md#requirement-req-thp-002-a-theme-shows-a-timeline-of-what-belongs-to-it
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AllocationInForce;
use OCA\Decidiq\Service\BroadcastWindows;
use OCA\Decidiq\Service\RecordingRange;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\Decidiq\Service\ThemeTimelineDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\ThemeTimelineDates::class)]
#[CoversClass(\OCA\Decidiq\Service\RecordingRange::class)]
#[CoversClass(\OCA\Decidiq\Service\BroadcastWindows::class)]
#[CoversClass(\OCA\Decidiq\Service\AllocationInForce::class)]
class SmallReadersCoverageTest extends TestCase {

	public function testTimelineDatesOrderUndatedLastThenByDayThenByMoment(): void {
		$dates = new ThemeTimelineDates();

		$this->assertSame(0, $dates->compare('2026-01-01', '2026-01-01'));
		$this->assertSame(1, $dates->compare(null, '2026-01-01'));
		$this->assertSame(-1, $dates->compare('2026-01-01', null));
		$this->assertLessThan(0, $dates->compare('2026-01-01T23:00:00Z', '2026-01-02T01:00:00Z'));
		$this->assertLessThan(0, $dates->compare('2026-01-01T08:00:00Z', '2026-01-01T09:00:00Z'));
		$this->assertGreaterThan(0, $dates->compare('2026-01-01T10:00:00Z', '2026-01-01T09:00:00Z'));
	}//end testTimelineDatesOrderUndatedLastThenByDayThenByMoment()

	public function testARangeWithoutEitherEndIsNoRange(): void {
		$this->assertNull((new RecordingRange())->parse('bytes=-', 1000));
		$this->assertNull((new RecordingRange())->parse(null, 1000));
		$this->assertNull((new RecordingRange())->parse('items=0-1', 1000));
		// A suffix longer than the file starts at byte 0; a range may start on the last byte.
		$this->assertSame([0, 99], (new RecordingRange())->parse('bytes=-500', 100));
		$this->assertSame([99, 99], (new RecordingRange())->parse('bytes=99-', 100));
	}//end testARangeWithoutEitherEndIsNoRange()

	public function testABroadcastWindowWithoutStartIsSkipped(): void {
		$this->assertSame(
			[['start' => 10, 'end' => 20]],
			(new BroadcastWindows())->read(['publicWindows' => [['end' => 5], 'junk', ['start' => '10', 'end' => '20']]])
		);
	}//end testABroadcastWindowWithoutStartIsSkipped()

	public function testAllocationActsThatAreNotAListAreNone(): void {
		$allocation = new AllocationInForce($this->createMock(RegisterObjectStore::class));

		$this->assertSame([], $allocation->acts(['acts' => 'sign']));
		$this->assertSame(['sign', 'mandate'], $allocation->acts(['acts' => [' sign ', '', 7, 'mandate', 'sign']]));
	}//end testAllocationActsThatAreNotAListAreNone()
}//end class
