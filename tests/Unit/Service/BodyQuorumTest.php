<?php

/**
 * Unit tests for BodyQuorum::threshold: an explicit count wins, a named
 * fraction is rounded up, any other rule is more than half.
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
 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BodyQuorum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The quorum a meeting needs.
 */
#[CoversClass(\OCA\Decidiq\Service\BodyQuorum::class)]
class BodyQuorumTest extends TestCase {

	/**
	 * Each rule gives its threshold for a body of 37.
	 *
	 * @return void
	 */
	public function testTheThresholdFollowsTheRule(): void {
		$quorum = new BodyQuorum();

		self::assertSame(expected: 10, actual: $quorum->threshold(meeting: ['quorumRequired' => '10'], body: ['quorum' => 20], memberCount: 37));
		self::assertSame(expected: 20, actual: $quorum->threshold(meeting: ['quorumRequired' => 0], body: ['quorum' => 20], memberCount: 37));
		self::assertSame(expected: 25, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'Two-Thirds'], memberCount: 37));
		self::assertSame(expected: 19, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'majority'], memberCount: 37));
		self::assertSame(expected: 19, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'something-else'], memberCount: 37));
		self::assertSame(expected: 0, actual: $quorum->threshold(meeting: [], body: [], memberCount: 37));
		self::assertSame(expected: 0, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'majority'], memberCount: 0));
	}//end testTheThresholdFollowsTheRule()

	/**
	 * An explicit count of one is a count, and a negative or non-numeric one is not.
	 *
	 * @return void
	 */
	public function testAnExplicitCountOfOneIsHonoured(): void {
		$quorum = new BodyQuorum();

		self::assertSame(expected: 1, actual: $quorum->threshold(meeting: ['quorumRequired' => 1], body: ['quorum' => 20], memberCount: 37));
		self::assertSame(expected: 20, actual: $quorum->threshold(meeting: ['quorumRequired' => 'many'], body: ['quorum' => 20], memberCount: 37));
		self::assertSame(expected: 20, actual: $quorum->threshold(meeting: ['quorumRequired' => -3], body: ['quorum' => 20], memberCount: 37));
	}//end testAnExplicitCountOfOneIsHonoured()

	/**
	 * Three quarters and unanimity round up over the body's members, as the retired proxy-aware count did.
	 *
	 * @return void
	 */
	public function testThreeQuartersAndUnanimousRoundUp(): void {
		$quorum = new BodyQuorum();

		self::assertSame(expected: 28, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'qualified-majority-three-quarters'], memberCount: 37));
		self::assertSame(expected: 3, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'three-quarters'], memberCount: 4));
		self::assertSame(expected: 37, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'unanimous'], memberCount: 37));
		self::assertSame(expected: 3, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'simple-majority'], memberCount: 4));
		self::assertSame(expected: 3, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'simple-majority'], memberCount: 5));
	}//end testThreeQuartersAndUnanimousRoundUp()

	/**
	 * Present and proxy members count, absent and remote-less ones do not, and a member who left is not a member.
	 *
	 * @return void
	 */
	public function testPresentAndProxyMembersCountTowardTheRule(): void {
		$quorum = new BodyQuorum();
		$body   = ['quorumRule' => 'simple-majority'];
		$rows   = [
			['attendanceStatus' => 'present'],
			['attendanceStatus' => 'proxy'],
			['attendanceStatus' => 'absent'],
			['attendanceStatus' => 'absent'],
			['attendanceStatus' => 'present', 'leftAt' => '2026-12-01'],
		];

		// Four current members: the rule needs three, two are present or by proxy.
		self::assertFalse($quorum->isMet(meeting: [], body: $body, participants: $rows));

		$rows[2]['attendanceStatus'] = 'present';
		self::assertTrue($quorum->isMet(meeting: [], body: $body, participants: $rows));
	}//end testPresentAndProxyMembersCountTowardTheRule()

	/**
	 * Without attendance every current member counts, and without a rule there is no quorum to miss.
	 *
	 * @return void
	 */
	public function testNoAttendanceCountsEveryMemberAndNoRuleMeansNoQuorum(): void {
		$quorum = new BodyQuorum();
		$rows   = [[], [], []];

		self::assertTrue($quorum->isMet(meeting: [], body: ['quorumRule' => 'unanimous'], participants: $rows));
		self::assertTrue($quorum->isMet(meeting: [], body: null, participants: $rows));
		self::assertFalse($quorum->isMet(meeting: ['quorumRequired' => 4], body: null, participants: $rows));
	}//end testNoAttendanceCountsEveryMemberAndNoRuleMeansNoQuorum()
}//end class
