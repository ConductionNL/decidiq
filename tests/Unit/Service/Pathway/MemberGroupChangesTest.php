<?php

/**
 * Tests for MemberGroupChanges.
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service\Pathway
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Pathway;

use OCA\Decidiq\Service\Pathway\MemberGroupChanges;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Group lookups, additions, removals, read-back and undo.
 */
#[CoversClass(\OCA\Decidiq\Service\Pathway\MemberGroupChanges::class)]
class MemberGroupChangesTest extends TestCase {

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The member.
	 *
	 * @var IUser&MockObject
	 */
	private IUser&MockObject $user;

	/**
	 * The service under test.
	 *
	 * @var MemberGroupChanges
	 */
	private MemberGroupChanges $changes;

	/**
	 * Build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
		$this->user         = $this->createMock(IUser::class);
		$this->changes      = new MemberGroupChanges(groupManager: $this->groupManager, logger: $this->logger);
	}//end setUp()

	/**
	 * A group mock.
	 *
	 * @param string $gid     The group id
	 * @param bool   $inGroup Whether the member is in it
	 *
	 * @return IGroup&MockObject
	 */
	private function group(string $gid, bool $inGroup=false): IGroup&MockObject {
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn($gid);
		$group->method('inGroup')->willReturn($inGroup);
		return $group;
	}//end group()

	/**
	 * Resolve splits found groups from missing names.
	 *
	 * @return void
	 */
	public function testResolveSplitsFoundAndMissing(): void {
		$a = $this->group('a');
		$this->groupManager->method('get')->willReturnMap([['a', $a], ['b', null]]);

		$this->assertSame(['groups' => [$a], 'missing' => ['b']], $this->changes->resolve(names: ['a', 'b']));
		$this->assertSame(['groups' => [], 'missing' => []], $this->changes->resolve(names: []));
	}//end testResolveSplitsFoundAndMissing()

	/**
	 * Groups the member is in are skipped; a failing add is logged and left out.
	 *
	 * @return void
	 */
	public function testAddToGroups(): void {
		$already = $this->group('already', true);
		$already->expects($this->never())->method('addUser');
		$fresh = $this->group('fresh');
		$fresh->expects($this->once())->method('addUser')->with($this->user);
		$broken = $this->group('broken');
		$broken->method('addUser')->willThrowException(new \RuntimeException('no'));

		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: adding a member to a group failed',
			$this->callback(fn (array $ctx): bool => $ctx['group'] === 'broken' && $ctx['exception'] instanceof \RuntimeException)
		);

		$this->assertSame([$fresh], $this->changes->addToGroups(user: $this->user, groups: [$already, $fresh, $broken]));
	}//end testAddToGroups()

	/**
	 * Unverified lists the groups the manager does not confirm.
	 *
	 * @return void
	 */
	public function testUnverified(): void {
		$this->groupManager->method('isInGroup')->willReturnMap([['u1', 'a', true], ['u1', 'b', false]]);
		$this->assertSame(['b'], $this->changes->unverified(uid: 'u1', groups: [$this->group('a'), $this->group('b')]));
	}//end testUnverified()

	/**
	 * Undo removes every group and logs a failing removal without stopping.
	 *
	 * @return void
	 */
	public function testUndo(): void {
		$broken = $this->group('broken');
		$broken->expects($this->once())->method('removeUser')->willThrowException(new \RuntimeException('no'));
		$ok = $this->group('ok');
		$ok->expects($this->once())->method('removeUser')->with($this->user);

		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: undoing a partial group assignment failed',
			$this->callback(fn (array $ctx): bool => $ctx['group'] === 'broken')
		);

		$this->changes->undo(user: $this->user, groups: [$broken, $ok]);
	}//end testUndo()

	/**
	 * Remove skips missing groups and groups the member is not in, and logs failures.
	 *
	 * @return void
	 */
	public function testRemoveFromGroups(): void {
		$out = $this->group('out', false);
		$out->expects($this->never())->method('removeUser');
		$in = $this->group('in', true);
		$in->expects($this->once())->method('removeUser')->with($this->user);
		$broken = $this->group('broken', true);
		$broken->method('removeUser')->willThrowException(new \RuntimeException('no'));
		$this->groupManager->method('get')->willReturnMap([['gone', null], ['out', $out], ['in', $in], ['broken', $broken]]);

		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: removing a member from a group failed',
			$this->callback(fn (array $ctx): bool => $ctx['group'] === 'broken')
		);

		$this->assertSame(['in'], $this->changes->removeFromGroups(user: $this->user, names: ['gone', 'out', 'in', 'broken']));
	}//end testRemoveFromGroups()

	/**
	 * StillIn keeps the names the manager confirms, re-indexed.
	 *
	 * @return void
	 */
	public function testStillIn(): void {
		$this->groupManager->method('isInGroup')->willReturnMap([['u1', 'a', false], ['u1', 'b', true]]);
		$this->assertSame(['b'], $this->changes->stillIn(uid: 'u1', names: ['a', 'b']));
	}//end testStillIn()
}//end class
