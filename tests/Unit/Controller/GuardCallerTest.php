<?php

/**
 * Unit tests for GuardCaller: the uid an authorization guard checks is the
 * signed-in user's, except that nobody and administrators give null (the
 * admin bypass).
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-2
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\GuardCaller;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class GuardCallerTest extends TestCase {

	/**
	 * Builds a GuardCaller for a session user (or none) and an admin answer.
	 *
	 * @param string|null $uid     The signed-in uid, or null for nobody.
	 * @param bool        $isAdmin Whether the group manager calls that uid an administrator.
	 *
	 * @return GuardCaller
	 */
	private function caller(?string $uid, bool $isAdmin=false): GuardCaller {
		$session = $this->createStub(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$groups = $this->createStub(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(
			static fn (string $checked): bool => $isAdmin && $checked === $uid
		);

		return new GuardCaller($session, $groups);
	}//end caller()

	/**
	 * A signed-in non-administrator is guarded under their own uid.
	 *
	 * @return void
	 */
	public function testARegularUserIsGuardedUnderTheirUid(): void {
		$this->assertSame('alice', $this->caller('alice')->uid());
	}//end testARegularUserIsGuardedUnderTheirUid()

	/**
	 * An administrator gives null, so the guard lets them through.
	 *
	 * @return void
	 */
	public function testAnAdministratorBypassesTheGuard(): void {
		$this->assertNull($this->caller('root', true)->uid());
	}//end testAnAdministratorBypassesTheGuard()

	/**
	 * Nobody signed in gives null, without asking the group manager.
	 *
	 * @return void
	 */
	public function testNoSessionUserGivesNull(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');

		$this->assertNull((new GuardCaller($session, $groups))->uid());
	}//end testNoSessionUserGivesNull()
}//end class
