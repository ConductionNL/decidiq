<?php

/**
 * The quorum of a body of fifteen with a majority rule: eight is the
 * threshold, a proxy counts like a present member, five do not make it.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BodyQuorum;
use OCA\Decidiq\Service\Settings\RegisterFragmentMerger;
use OCA\Decidiq\Service\SettingsService;
use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Scenario tests for the quorum scenarios of meeting-management.
 */
#[CoversClass(\OCA\Decidiq\Service\BodyQuorum::class)]
#[UsesClass(SettingsService::class)]
#[UsesClass(RegisterFragmentMerger::class)]
class MeetingManagementQuorumTest extends TestCase {

	/**
	 * Fifteen members, of whom some are present, some represented by proxy.
	 *
	 * @param int $present Members present.
	 * @param int $proxy   Members represented by proxy.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function body(int $present, int $proxy): array {
		$rows = [];
		for ($i = 0; $i < 15; $i++) {
			$status = 'absent';
			if ($i < $present) {
				$status = 'present';
			} else if ($i < ($present + $proxy)) {
				$status = 'proxy';
			}

			$rows[] = ['id' => 'p-' . $i, 'attendanceStatus' => $status];
		}

		return $rows;

	}//end body()

	/**
	 * Eight present and two by proxy meet the majority of fifteen.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-management/spec.md
	 */
	public function testTenOfFifteenMeetAMajorityQuorum(): void {
		$quorum = new BodyQuorum();
		$body   = ['quorumRule' => 'majority'];

		self::assertSame(expected: 8, actual: $quorum->threshold(meeting: [], body: $body, memberCount: 15));
		self::assertTrue(condition: $quorum->isMet(meeting: [], body: $body, participants: self::body(present: 8, proxy: 2)));

	}//end testTenOfFifteenMeetAMajorityQuorum()

	/**
	 * Five of fifteen do not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-management/spec.md
	 */
	public function testFiveOfFifteenMissAMajorityQuorum(): void {
		$quorum = new BodyQuorum();

		self::assertFalse(condition: $quorum->isMet(meeting: [], body: ['quorumRule' => 'majority'], participants: self::body(present: 5, proxy: 0)));

	}//end testFiveOfFifteenMissAMajorityQuorum()

	/**
	 * A proxy makes the difference: seven present miss it, seven present with
	 * one represented member make it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-management/spec.md
	 */
	public function testAProxyCountsTowardTheQuorum(): void {
		$quorum = new BodyQuorum();
		$body   = ['quorumRule' => 'majority'];

		self::assertFalse(condition: $quorum->isMet(meeting: [], body: $body, participants: self::body(present: 7, proxy: 0)));
		self::assertTrue(condition: $quorum->isMet(meeting: [], body: $body, participants: self::body(present: 7, proxy: 1)));

	}//end testAProxyCountsTowardTheQuorum()

	/**
	 * Corporate meetings are meetings: the register has no board-meeting
	 * schema and the routes no board meeting controller.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-management/spec.md
	 */
	public function testThereIsNoParallelBoardMeetingSchemaOrRoute(): void {
		self::assertSame(expected: [], actual: MergedRegisterSchema::forSlug(slug: 'board-meeting'));
		self::assertNotSame(expected: [], actual: MergedRegisterSchema::forSlug(slug: 'meeting'));

		$routes = (string) file_get_contents(__DIR__ . '/../../../appinfo/routes.php');
		self::assertStringContainsString(needle: "'meeting#lifecycle'", haystack: $routes);
		self::assertStringNotContainsString(needle: 'boardMeeting#', haystack: $routes);
		self::assertStringNotContainsString(needle: "'board#", haystack: $routes);

	}//end testThereIsNoParallelBoardMeetingSchemaOrRoute()
}//end class
