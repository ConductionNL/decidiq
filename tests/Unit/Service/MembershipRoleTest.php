<?php

/**
 * Tests for the membership role rules.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MembershipRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The legacy role names and the active-on-a-day rule.
 */
#[CoversClass(MembershipRole::class)]
class MembershipRoleTest extends TestCase {

	/**
	 * The legacy participant roles read as their new names; others stay.
	 *
	 * @return void
	 */
	public function testLegacyRoleNamesReadAsTheirNewOnes(): void {
		self::assertSame('chair', (new MembershipRole())->canonical(role: 'chairman'));
		self::assertSame('vice-chair', (new MembershipRole())->canonical(role: 'vice-chairman'));
		self::assertSame('secretary', (new MembershipRole())->canonical(role: 'secretary'));
		self::assertSame('', (new MembershipRole())->canonical(role: ''));
	}//end testLegacyRoleNamesReadAsTheirNewOnes()

	/**
	 * A membership holds from its start day through its end day.
	 *
	 * @return void
	 */
	public function testAMembershipHoldsFromItsStartThroughItsEnd(): void {
		self::assertTrue((new MembershipRole())->isActiveOn(membership: [], day: '2027-01-01'));
		self::assertTrue((new MembershipRole())->isActiveOn(membership: ['startDate' => '2027-01-01', 'endDate' => '2027-01-01T00:00:00Z'], day: '2027-01-01'));
		self::assertFalse((new MembershipRole())->isActiveOn(membership: ['endDate' => '2026-12-31'], day: '2027-01-01'));
		self::assertFalse((new MembershipRole())->isActiveOn(membership: ['startDate' => '2027-01-02'], day: '2027-01-01'));
		self::assertTrue((new MembershipRole())->isActiveOn(membership: ['startDate' => '', 'endDate' => null], day: '2027-01-01'));
	}//end testAMembershipHoldsFromItsStartThroughItsEnd()
}//end class
