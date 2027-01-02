<?php

/**
 * Unit tests for MeetingRoleGate.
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
 * @spec openspec/specs/resolution-minutes/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MeetingRoleGate;
use OCA\Decidiq\Service\ParticipantResolver;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class MeetingRoleGateTest extends TestCase {

	private IGroupManager&Stub $groupManager;

	private ParticipantResolver&Stub $participants;

	private MeetingRoleGate $gate;

	protected function setUp(): void {
		$this->groupManager = $this->createStub(IGroupManager::class);
		$this->participants = $this->createStub(ParticipantResolver::class);
		$this->gate         = new MeetingRoleGate($this->groupManager, $this->participants);

	}//end setUp()

	public function testAdminPassesWithoutARosterLookup(): void {
		$participants = $this->createMock(ParticipantResolver::class);
		$participants->expects($this->never())->method('hasRole');
		$this->groupManager->method('isAdmin')->willReturnCallback(fn (string $uid): bool => $uid === 'root');
		$gate = new MeetingRoleGate($this->groupManager, $participants);

		$this->assertTrue($gate->isChairOrSecretary(meetingId: 'm-1', userId: 'root'));

	}//end testAdminPassesWithoutARosterLookup()

	public function testNonAdminNeedsTheChairOrSecretaryRoleOnThatMeeting(): void {
		$participants = $this->createMock(ParticipantResolver::class);
		$participants->expects($this->once())
			->method('hasRole')
			->with('m-1', 'anna', ['chair', 'secretary'])
			->willReturn(true);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$gate = new MeetingRoleGate($this->groupManager, $participants);

		$this->assertTrue($gate->isChairOrSecretary(meetingId: 'm-1', userId: 'anna'));

	}//end testNonAdminNeedsTheChairOrSecretaryRoleOnThatMeeting()

	public function testNonAdminWithoutAPresidingRoleIsRefused(): void {
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->participants->method('hasRole')->willReturn(false);

		$this->assertFalse($this->gate->isChairOrSecretary(meetingId: 'm-1', userId: 'bram'));

	}//end testNonAdminWithoutAPresidingRoleIsRefused()

	public function testRolesOfReportsEachRoleSeparately(): void {
		$this->groupManager->method('isAdmin')->willReturnCallback(fn (string $uid): bool => $uid === 'root');
		$this->participants->method('hasRole')->willReturnCallback(
			fn (string $meetingId, string $nextcloudUid, array $roles): bool => $meetingId === 'm-1'
				&& $nextcloudUid === 'anna'
				&& $roles === ['secretary']
		);

		$this->assertSame(
			['chair' => false, 'secretary' => true, 'admin' => false],
			$this->gate->rolesOf(meetingId: 'm-1', userId: 'anna')
		);

	}//end testRolesOfReportsEachRoleSeparately()

	public function testRolesOfReportsAdminAndChair(): void {
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->participants->method('hasRole')->willReturnCallback(
			fn (string $meetingId, string $nextcloudUid, array $roles): bool => $roles === ['chair']
		);

		$this->assertSame(
			['chair' => true, 'secretary' => false, 'admin' => true],
			$this->gate->rolesOf(meetingId: 'm-2', userId: 'root')
		);

	}//end testRolesOfReportsAdminAndChair()
}//end class
