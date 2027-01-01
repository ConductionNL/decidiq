<?php

/**
 * Decidiq WrittenRoundOpenerGuardTest.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md
 */

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>.

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Service\GovernanceScopeGuard;
use OCA\Decidiq\Service\WrittenRoundOpenerGuard;
use OCA\Decidiq\Service\WrittenRoundOpeners;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who may open a written round on a body (REQ-WRS-001, REQ-WRS-007-S1 and S2).
 */
#[CoversClass(WrittenRoundOpenerGuard::class)]
class WrittenRoundOpenerGuardTest extends TestCase {

	/**
	 * A guard over a body whose presiding users and setting are given.
	 *
	 * @param array<int, string> $presiding The users in the body's signatory scope.
	 * @param string             $setting   The body's writtenRoundOpeners value.
	 *
	 * @return WrittenRoundOpenerGuard The guard.
	 */
	private function guard(array $presiding, string $setting): WrittenRoundOpenerGuard {
		$scopes = $this->createMock(GovernanceScopeGuard::class);
		$scopes->method('isInBodyScope')->willReturnCallback(
			static fn (string $userId, string $bodyId, string $scope): bool => $bodyId === 'board'
				&& $scope === 'signatory'
				&& in_array(needle: $userId, haystack: $presiding, strict: true)
		);
		$openers = $this->createMock(WrittenRoundOpeners::class);
		$openers->method('forBody')->willReturn($setting);

		return new WrittenRoundOpenerGuard(scopes: $scopes, openers: $openers);
	}//end guard()

	/**
	 * The chair presides, whatever the setting, and needs no electorate check.
	 *
	 * @return void
	 */
	public function testThePresidingRolesAlwaysOpen(): void {
		$guard = $this->guard(presiding: ['jan'], setting: WrittenRoundOpeners::PRESIDING);

		$this->assertTrue(condition: $guard->presides(userId: 'jan', bodyId: 'board'));
		$guard->assertInElectorate(userId: 'jan', presides: true, electorateUserIds: []);
	}//end testThePresidingRolesAlwaysOpen()

	/**
	 * With the default setting an ordinary member is refused (REQ-WRS-007-S2).
	 *
	 * @return void
	 */
	public function testTheDefaultRefusesAnOrdinaryMember(): void {
		$this->expectException(exception: AccessDeniedException::class);
		$this->guard(presiding: ['jan'], setting: WrittenRoundOpeners::PRESIDING)->presides(userId: 'mark', bodyId: 'board');
	}//end testTheDefaultRefusesAnOrdinaryMember()

	/**
	 * With `members`, an ordinary member of the electorate opens (REQ-WRS-007-S1).
	 *
	 * @return void
	 */
	public function testAMemberOfTheElectorateOpensWhereTheBodyAllowsIt(): void {
		$guard = $this->guard(presiding: ['jan'], setting: WrittenRoundOpeners::MEMBERS);

		$presides = $guard->presides(userId: 'mark', bodyId: 'board');

		$this->assertFalse(condition: $presides);
		$guard->assertInElectorate(userId: 'mark', presides: $presides, electorateUserIds: ['jan', 'mark']);
	}//end testAMemberOfTheElectorateOpensWhereTheBodyAllowsIt()

	/**
	 * With `members`, someone outside the electorate is still refused.
	 *
	 * @return void
	 */
	public function testSomeoneOutsideTheElectorateIsRefused(): void {
		$guard = $this->guard(presiding: ['jan'], setting: WrittenRoundOpeners::MEMBERS);

		$this->expectException(exception: AccessDeniedException::class);
		$guard->assertInElectorate(userId: 'stranger', presides: $guard->presides(userId: 'stranger', bodyId: 'board'), electorateUserIds: ['jan', 'mark']);
	}//end testSomeoneOutsideTheElectorateIsRefused()
}//end class
