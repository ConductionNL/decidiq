<?php

/**
 * Unit tests for PathwayStaffGuard: who may run the pathway steps of a body.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\Pathway
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Pathway;

use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Decidiq\Service\BodyRosterReader;
use OCA\Decidiq\Service\Pathway\PathwayStaffGuard;
use OCA\Decidiq\Service\Pathway\PathwaySteps;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for PathwayStaffGuard.
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 */
#[CoversClass(PathwayStaffGuard::class)]
#[UsesClass(PathwaySteps::class)]
class PathwayStaffGuardTest extends TestCase {

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * The register's objects.
	 *
	 * @var RegisterObjectStore&MockObject
	 */
	private RegisterObjectStore&MockObject $store;

	/**
	 * The guard under test.
	 *
	 * @var PathwayStaffGuard
	 */
	private PathwayStaffGuard $guard;

	/**
	 * Build the guard; the secretariat role has one mapped extra group.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->store        = $this->createMock(RegisterObjectStore::class);
		$settings           = $this->createMock(SettingsServiceInterface::class);
		$settings->method('roleGroupMapping')->willReturn(['secretariat' => ['griffie']]);
		$this->guard = new PathwayStaffGuard(
			groupManager: $this->groupManager,
			settings: $settings,
			store: $this->store,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * An administrator may, without a roster read.
	 *
	 * @return void
	 */
	public function testAnAdministratorMayManage(): void {
		$this->groupManager->method('isAdmin')->with('admin')->willReturn(true);
		$this->store->expects($this->never())->method('findAll');

		$this->assertTrue($this->guard->mayManage(userId: 'admin', bodyId: 'body-1'));
	}//end testAnAdministratorMayManage()

	/**
	 * A member of the secretariat's own group, or of a group mapped to it, may.
	 *
	 * @return void
	 */
	public function testTheSecretariatGroupsMayManage(): void {
		$this->groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => ($uid === 'anna' && $gid === 'decidiq-secretariat')
				|| ($uid === 'bram' && $gid === 'griffie')
		);

		$this->assertTrue($this->guard->mayManage(userId: 'anna', bodyId: 'body-1'));
		$this->assertTrue($this->guard->mayManage(userId: 'bram', bodyId: 'body-1'));
	}//end testTheSecretariatGroupsMayManage()

	/**
	 * The secretary on the body's roster may; a secretary of another body
	 * or a plain member may not.
	 *
	 * @return void
	 */
	public function testOnlyTheSecretaryOfThatBodyMayManageFromTheRoster(): void {
		$this->store->method('findAll')->willReturnCallback(
			static function (string $schema, array $filters): array {
				return [
					['nextcloudUserId' => 'cleo', 'role' => 'secretary', 'governanceBody' => ['id' => 'body-1']],
					['nextcloudUserId' => 'dirk', 'role' => 'secretary', 'governanceBody' => 'body-2'],
					['nextcloudUserId' => 'eva', 'role' => 'member', 'governanceBody' => 'body-1'],
				];
			}
		);

		$this->assertTrue($this->guard->mayManage(userId: 'cleo', bodyId: 'body-1'));
		$this->assertFalse($this->guard->mayManage(userId: 'dirk', bodyId: 'body-1'));
		$this->assertFalse($this->guard->mayManage(userId: 'eva', bodyId: 'body-1'));
	}//end testOnlyTheSecretaryOfThatBodyMayManageFromTheRoster()

	/**
	 * The roster read is narrowed to the body, the role and the user.
	 *
	 * @return void
	 */
	public function testTheRosterReadIsNarrowedToBodyRoleAndUser(): void {
		$this->store->expects($this->once())->method('findAll')
			->with('participant', ['governanceBody' => 'body-1', 'role' => 'secretary', 'nextcloudUserId' => 'eva'])
			->willReturn([]);

		$this->assertFalse($this->guard->mayManage(userId: 'eva', bodyId: 'body-1'));
	}//end testTheRosterReadIsNarrowedToBodyRoleAndUser()

	/**
	 * A roster that cannot be read refuses.
	 *
	 * @return void
	 */
	public function testAnUnreadableRosterRefuses(): void {
		$this->store->method('findAll')->willThrowException(new \RuntimeException('down'));

		$this->assertFalse($this->guard->mayManage(userId: 'cleo', bodyId: 'body-1'));
	}//end testAnUnreadableRosterRefuses()

	/**
	 * Nobody but an administrator may act on a record without a body, and
	 * an empty user never may.
	 *
	 * @return void
	 */
	public function testAnEmptyBodyOrUserRefuses(): void {
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->groupManager->method('isAdmin')->willReturn(false);

		$this->assertFalse($this->guard->mayManage(userId: 'anna', bodyId: ''));
		$this->assertFalse($this->guard->mayManage(userId: '', bodyId: 'body-1'));
	}//end testAnEmptyBodyOrUserRefuses()

	/**
	 * A secretary membership of the body is enough; no participant row is read.
	 *
	 * @return void
	 */
	public function testASecretaryMembershipMayManage(): void {
		$guard = $this->guardWithRoster(holders: [['uid' => 'sara', 'role' => 'secretary']]);
		$this->store->expects($this->never())->method('findAll');

		$this->assertTrue($guard->mayManage(userId: 'sara', bodyId: 'body-1'));
	}//end testASecretaryMembershipMayManage()

	/**
	 * Without a secretary membership the participant rows are still read.
	 *
	 * @return void
	 */
	public function testWithoutASecretaryMembershipTheParticipantRowsAreRead(): void {
		$guard = $this->guardWithRoster(holders: [['uid' => 'sara', 'role' => 'secretary']]);
		$this->store->expects($this->once())->method('findAll')->willReturn([]);

		$this->assertFalse($guard->mayManage(userId: 'mila', bodyId: 'body-1'));
	}//end testWithoutASecretaryMembershipTheParticipantRowsAreRead()

	/**
	 * A guard whose roster answers the given secretary holders for body-1.
	 *
	 * @param list<array{uid: string, role: string}> $holders The secretaries on the roster
	 *
	 * @return PathwayStaffGuard
	 */
	private function guardWithRoster(array $holders): PathwayStaffGuard {
		$roster = $this->createMock(BodyRosterReader::class);
		$roster->method('memberRoles')->with('body-1', ['secretary'])->willReturn($holders);
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('roleGroupMapping')->willReturn([]);

		return new PathwayStaffGuard(
			groupManager: $this->groupManager,
			settings: $settings,
			store: $this->store,
			logger: $this->createMock(LoggerInterface::class),
			roster: $roster,
		);
	}//end guardWithRoster()

}//end class
