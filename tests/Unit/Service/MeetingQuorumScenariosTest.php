<?php

/**
 * The meeting-quorum fixed-count scenarios, run through BodyQuorum.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/meeting-quorum/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BodyQuorum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A body with a fixed quorum of 20 and present and proxy attendees.
 *
 *
 * @spec openspec/specs/meeting-quorum/spec.md
 */
#[CoversClass(\OCA\Decidiq\Service\BodyQuorum::class)]
class MeetingQuorumScenariosTest extends TestCase {

	/**
	 * The participants of a 39-member council: present, proxy, and absent for the rest.
	 *
	 * @param int $present Members marked present.
	 * @param int $proxy   Members marked proxy.
	 *
	 * @return list<array<string, mixed>> The participants.
	 */
	private static function council(int $present, int $proxy): array {
		$rows = [];
		for ($i = 0; $i < 39; $i++) {
			$status = 'absent';
			if ($i < $present) {
				$status = 'present';
			} else if ($i < ($present + $proxy)) {
				$status = 'proxy';
			}

			$rows[] = ['id' => 'p-' . $i, 'attendanceStatus' => $status];
		}

		return $rows;

	}//end council()

	/**
	 * Whether a meeting of a body with a fixed quorum of 20 reaches it.
	 *
	 * @param int $present Members present.
	 * @param int $proxy   Members by proxy.
	 *
	 * @return bool
	 */
	private static function met(int $present, int $proxy): bool {
		return (new BodyQuorum())->isMet(meeting: [], body: ['quorum' => 20], participants: self::council(present: $present, proxy: $proxy));

	}//end met()

	/**
	 * Scenario: REQ-MQR-001-S1 — Fixed count quorum met. 25 present of a fixed 20.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-quorum/spec.md#requirement-req-mqr-001-quorum-calculation-methods
	 */
	public function testTwentyFivePresentMeetAFixedQuorumOfTwenty(): void {
		self::assertSame(20, (new BodyQuorum())->threshold(meeting: [], body: ['quorum' => 20], memberCount: 39));
		self::assertTrue(self::met(present: 25, proxy: 0));

	}//end testTwentyFivePresentMeetAFixedQuorumOfTwenty()

	/**
	 * Scenario: REQ-MQR-001-S2 — Fixed count quorum not met. 15 present and 2 by
	 * proxy make 17, short of 20.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-quorum/spec.md#requirement-req-mqr-001-quorum-calculation-methods
	 */
	public function testFifteenPresentAndTwoProxiesMissAFixedQuorumOfTwenty(): void {
		self::assertFalse(self::met(present: 15, proxy: 2));

	}//end testFifteenPresentAndTwoProxiesMissAFixedQuorumOfTwenty()

	/**
	 * Scenario: REQ-MQR-001-S4 — Proxy votes counted toward quorum. 18 present
	 * and 3 by proxy make 21, which meets 20; without the proxies it would not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-quorum/spec.md#requirement-req-mqr-001-quorum-calculation-methods
	 */
	public function testProxiesCountTowardTheQuorum(): void {
		self::assertTrue(self::met(present: 18, proxy: 3));
		self::assertFalse(self::met(present: 18, proxy: 0));

	}//end testProxiesCountTowardTheQuorum()

	/**
	 * Scenario: REQ-MQR-001-S3 — Percentage quorum met, in its built form. The
	 * percentage:N string is not implemented; the nearest rule is `majority`,
	 * more than half of 100 members, which 55 present reach and 50 do not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-quorum/spec.md#requirement-req-mqr-001-quorum-calculation-methods
	 */
	public function testFiftyFivePresentOfAHundredMeetAMajorityQuorum(): void {
		$quorum = new BodyQuorum();
		$body   = ['quorumRule' => 'majority'];
		$rows   = [];
		for ($i = 0; $i < 100; $i++) {
			$rows[] = ['id' => 'm-' . $i, 'attendanceStatus' => ($i < 55) ? 'present' : 'absent'];
		}

		self::assertSame(51, $quorum->threshold(meeting: [], body: $body, memberCount: 100));
		self::assertTrue($quorum->isMet(meeting: [], body: $body, participants: $rows));

		$rows[54]['attendanceStatus'] = 'absent';
		$rows[53]['attendanceStatus'] = 'absent';
		$rows[52]['attendanceStatus'] = 'absent';
		$rows[51]['attendanceStatus'] = 'absent';
		$rows[50]['attendanceStatus'] = 'absent';
		self::assertFalse($quorum->isMet(meeting: [], body: $body, participants: $rows));

	}//end testFiftyFivePresentOfAHundredMeetAMajorityQuorum()
}//end class
