<?php

/**
 * Unit tests for SeriesIdentityRepair and SeriesIdentity.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-req-msr-001-s5-old-series-that-share-an-id-are-split-per-body
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers take positional arguments.
// phpcs:disable Generic.Files.LineLength -- Test data rows read best on one line each.

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\Decidiq\Service\SeriesIdentity;
use OCA\Decidiq\Service\SeriesIdentityRepair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Old series that several bodies share get an id per body; the rest keep theirs.
 */
#[CoversClass(SeriesIdentityRepair::class)]
#[CoversClass(SeriesIdentity::class)]
final class SeriesIdentityRepairTest extends TestCase {

	/**
	 * Two bodies sharing "mt-overleg-2027" each get their own id; a series of
	 * one body and a bodyless meeting in the shared series keep theirs.
	 *
	 * @return void
	 */
	public function testASharedSeriesIdIsSplitPerBody(): void {
		$meetings = [
			['id' => 'a1', 'series' => 'mt-overleg-2027', 'governanceBody' => 'aaaa1111-2222', 'seriesPattern' => ['frequency' => 'weekly']],
			['id' => 'b1', 'series' => 'mt-overleg-2027', 'governanceBody' => 'bbbb3333-4444', 'seriesPattern' => ['frequency' => 'weekly']],
			['id' => 'a2', 'series' => 'mt-overleg-2027', 'governanceBody' => 'aaaa1111-2222'],
			['id' => 'b2', 'series' => 'mt-overleg-2027', 'governanceBody' => ['id' => 'bbbb3333-4444']],
			['id' => 'x', 'series' => 'mt-overleg-2027'],
			['id' => 'r1', 'series' => 'raad-2027', 'governanceBody' => 'cccc5555'],
			['id' => 'r2', 'series' => 'raad-2027'],
			['id' => 'loose'],
		];
		$patches = [];

		$renamed = $this->repair(meetings: $meetings, patches: $patches)->repair();

		$this->assertSame(4, $renamed);
		$this->assertSame(
			[
				'a1' => ['series' => 'mt-overleg-2027-aaaa1111'],
				'a2' => ['series' => 'mt-overleg-2027-aaaa1111'],
				'b1' => ['series' => 'mt-overleg-2027-bbbb3333'],
				'b2' => ['series' => 'mt-overleg-2027-bbbb3333'],
			],
			$patches
		);
	}//end testASharedSeriesIdIsSplitPerBody()

	/**
	 * Series that no bodies share are left alone, so a second run changes nothing.
	 *
	 * @return void
	 */
	public function testSeriesThatNoBodiesShareAreLeftAlone(): void {
		$meetings = [
			['id' => 'a1', 'series' => 'mt-overleg-2027-aaaa1111', 'governanceBody' => 'aaaa1111-2222'],
			['id' => 'b1', 'series' => 'mt-overleg-2027-bbbb3333', 'governanceBody' => 'bbbb3333-4444'],
			['id' => 'x', 'series' => 'mt-overleg-2027'],
		];
		$patches = [];

		$this->assertSame(0, $this->repair(meetings: $meetings, patches: $patches)->repair());
		$this->assertSame([], $patches);
	}//end testSeriesThatNoBodiesShareAreLeftAlone()

	/**
	 * A meeting belongs to a series by its id and body; one without a body matches any body.
	 *
	 * @return void
	 */
	public function testAMeetingBelongsToASeriesByIdAndBody(): void {
		$this->assertTrue((new SeriesIdentity())->belongsTo(meeting: ['series' => 's', 'governanceBody' => 'a'], series: ['name' => 's', 'body' => 'a']));
		$this->assertFalse((new SeriesIdentity())->belongsTo(meeting: ['series' => 's', 'governanceBody' => 'b'], series: ['name' => 's', 'body' => 'a']));
		$this->assertTrue((new SeriesIdentity())->belongsTo(meeting: ['series' => 's'], series: ['name' => 's', 'body' => 'a']));
		$this->assertTrue((new SeriesIdentity())->belongsTo(meeting: ['series' => 's', 'governanceBody' => 'b'], series: ['name' => 's', 'body' => '']));
		$this->assertFalse((new SeriesIdentity())->belongsTo(meeting: ['series' => 't', 'governanceBody' => 'a'], series: ['name' => 's', 'body' => 'a']));
		$this->assertSame('', (new SeriesIdentity())->bodyOf(meeting: ['governanceBody' => 42]));
	}//end testAMeetingBelongsToASeriesByIdAndBody()

	/**
	 * The repair over the given meetings, with every patch recorded.
	 *
	 * @param array<int, array<string, mixed>> $meetings The stored meetings.
	 * @param array<string, array<string, mixed>> $patches Receives every patch by uuid.
	 *
	 * @return SeriesIdentityRepair
	 */
	private function repair(array $meetings, array &$patches): SeriesIdentityRepair {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturn($meetings);
		$store->method('patch')->willReturnCallback(
			static function (string $schema, array $data, string $uuid) use (&$patches): array {
				$patches[$uuid] = $data;

				return $data;
			}
		);

		return new SeriesIdentityRepair($store);
	}//end repair()
}//end class
