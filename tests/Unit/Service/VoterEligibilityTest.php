<?php

/**
 * Unit tests for who carries a vote in a governance body.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/voting-system/spec.md#requirement-req-vpb-001-a-body-declares-whether-its-chair-votes-and-staff-never-vote
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VoterEligibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A member, vice-chair and treasurer vote; the chair follows the body; every other role never votes.
 */
#[CoversClass(VoterEligibility::class)]
class VoterEligibilityTest extends TestCase {

	/**
	 * The roles that always carry a vote, whatever the body says.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function votingRoles(): array {
		return [
			'member'     => ['member'],
			'vice-chair' => ['vice-chair'],
			'treasurer'  => ['treasurer'],
		];
	}//end votingRoles()

	/**
	 * A member, vice-chair or treasurer votes, also when the body says its chair does not.
	 *
	 * @param string $role The role.
	 *
	 * @return void
	 */
	#[DataProvider('votingRoles')]
	public function testVotingRolesAlwaysVote(string $role): void {
		$voter = new VoterEligibility();

		$this->assertTrue(condition: $voter->mayVote(role: $role, body: ['chairHasVote' => false]));
		$this->assertTrue(condition: $voter->mayVote(role: $role, body: null));
	}//end testVotingRolesAlwaysVote()

	/**
	 * The chair votes unless the body sets chairHasVote to false; an unreadable body or a missing flag counts as voting.
	 *
	 * @return void
	 */
	public function testChairFollowsTheBody(): void {
		$voter = new VoterEligibility();

		$this->assertFalse(condition: $voter->mayVote(role: 'chair', body: ['chairHasVote' => false]));
		$this->assertTrue(condition: $voter->mayVote(role: 'chair', body: ['chairHasVote' => true]));
		$this->assertTrue(condition: $voter->mayVote(role: 'chair', body: []));
		$this->assertTrue(condition: $voter->mayVote(role: 'chair', body: null));
	}//end testChairFollowsTheBody()

	/**
	 * Staff and unknown roles never vote, and a non-text role is no role at all.
	 *
	 * @return void
	 */
	public function testStaffAndUnknownRolesNeverVote(): void {
		$voter = new VoterEligibility();

		foreach (['secretary', 'observer', 'guest', 'griffier', '', 'Member'] as $role) {
			$this->assertFalse(condition: $voter->mayVote(role: $role, body: ['chairHasVote' => true]), message: 'role "' . $role . '"');
		}

		$this->assertFalse(condition: $voter->mayVote(role: null, body: null));
		$this->assertFalse(condition: $voter->mayVote(role: ['member'], body: null));
	}//end testStaffAndUnknownRolesNeverVote()
}//end class
