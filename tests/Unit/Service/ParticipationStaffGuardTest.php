<?php

/**
 * Tests for ParticipationStaffGuard.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ParticipationStaffGuard;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who counts as participation staff.
 */
#[CoversClass(\OCA\Decidiq\Service\ParticipationStaffGuard::class)]
class ParticipationStaffGuardTest extends TestCase {

	/**
	 * A guard for a user (or nobody) with the given admin and group answers.
	 *
	 * @param string|null $uid        The signed-in user
	 * @param bool        $admin      Whether they are an admin
	 * @param string      $chairGroup The configured chair group
	 * @param bool        $inGroup    Whether they are in it
	 *
	 * @return ParticipationStaffGuard
	 */
	private function guard(?string $uid, bool $admin=false, string $chairGroup='', bool $inGroup=false): ParticipationStaffGuard {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->with('u1')->willReturn($admin);
		$groups->method('isInGroup')->with('u1', $chairGroup)->willReturn($inGroup);
		if ($chairGroup === '') {
			$groups->expects($this->never())->method('isInGroup');
		}

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('decidiq', 'chair_group', '')->willReturn($chairGroup);

		return new ParticipationStaffGuard(userSession: $session, groupManager: $groups, appConfig: $config);
	}//end guard()

	/**
	 * Nobody signed in is no staff and has no uid.
	 *
	 * @return void
	 */
	public function testNobodySignedIn(): void {
		$guard = $this->guard(uid: null);

		$this->assertNull($guard->currentUid());
		$this->assertFalse($guard->isStaff());
	}//end testNobodySignedIn()

	/**
	 * An administrator is staff.
	 *
	 * @return void
	 */
	public function testAdministratorIsStaff(): void {
		$guard = $this->guard(uid: 'u1', admin: true);

		$this->assertSame('u1', $guard->currentUid());
		$this->assertTrue($guard->isStaff());
	}//end testAdministratorIsStaff()

	/**
	 * Without a configured chair group nobody else is staff.
	 *
	 * @return void
	 */
	public function testNoChairGroupConfigured(): void {
		$this->assertFalse($this->guard(uid: 'u1')->isStaff());
	}//end testNoChairGroupConfigured()

	/**
	 * Membership of the configured chair group decides.
	 *
	 * @return void
	 */
	public function testChairGroupMembershipDecides(): void {
		$this->assertTrue($this->guard(uid: 'u1', chairGroup: 'chairs', inGroup: true)->isStaff());
		$this->assertFalse($this->guard(uid: 'u1', chairGroup: 'chairs', inGroup: false)->isStaff());
	}//end testChairGroupMembershipDecides()
}//end class
