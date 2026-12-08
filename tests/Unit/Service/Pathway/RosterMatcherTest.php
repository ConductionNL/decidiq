<?php

/**
 * Unit tests for RosterMatcher: who joins and who leaves a body on a roster import.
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
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-009-raadswisseling-batch-orchestration-from-a-completed-member-import
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Pathway;

use OCA\Decidiq\Service\Pathway\RosterMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RosterMatcher.
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-009-raadswisseling-batch-orchestration-from-a-completed-member-import
 */
#[CoversClass(RosterMatcher::class)]
class RosterMatcherTest extends TestCase {

	/**
	 * The matcher under test.
	 *
	 * @var RosterMatcher
	 */
	private RosterMatcher $matcher;

	/**
	 * Build the matcher.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->matcher = new RosterMatcher();
	}//end setUp()

	/**
	 * Rows are keyed by account then email, role defaults to member, unkeyed rows are ignored.
	 *
	 * @return void
	 */
	public function testRosterKeysPeopleAndIgnoresUnmatchableRows(): void {
		$result = $this->matcher->roster(
			[
				'not a row',
				['name' => ' Ann ', 'nextcloudUserId' => ' ann ', 'email' => ' ANN@Example.org ', 'role' => ' chair '],
				['name' => 'Bob', 'email' => 'Bob@Example.org', 'role' => '  '],
				['name' => ' Nobody '],
			]
		);

		$this->assertSame(
			[
				'uid:ann'               => [
					'name'            => 'Ann',
					'email'           => 'ann@example.org',
					'nextcloudUserId' => 'ann',
					'role'            => 'chair',
					'keys'            => ['uid:ann', 'email:ann@example.org'],
				],
				'email:bob@example.org' => [
					'name'            => 'Bob',
					'email'           => 'bob@example.org',
					'nextcloudUserId' => '',
					'role'            => 'member',
					'keys'            => ['email:bob@example.org'],
				],
			],
			$result['people']
		);
		$this->assertSame([['name' => 'Nobody', 'reason' => 'no account or email to match on']], $result['ignored']);
	}//end testRosterKeysPeopleAndIgnoresUnmatchableRows()

	/**
	 * A row with neither name nor keys is ignored with an empty name.
	 *
	 * @return void
	 */
	public function testRosterIgnoresRowWithoutAnything(): void {
		$result = $this->matcher->roster([[]]);

		$this->assertSame([], $result['people']);
		$this->assertSame([['name' => '', 'reason' => 'no account or email to match on']], $result['ignored']);
	}//end testRosterIgnoresRowWithoutAnything()

	/**
	 * The key set holds every key of every item.
	 *
	 * @return void
	 */
	public function testKeySetCollectsAllKeys(): void {
		$set = $this->matcher->keySet(
			[
				['keys' => ['uid:a', 'email:a@x']],
				['keys' => ['email:b@x']],
				['keys' => []],
			]
		);

		$this->assertSame(['uid:a' => true, 'email:a@x' => true, 'email:b@x' => true], $set);
		$this->assertSame([], $this->matcher->keySet([]));
	}//end testKeySetCollectsAllKeys()

	/**
	 * Existing members and people with an open onboarding are not joining; others are, with their person id.
	 *
	 * @return void
	 */
	public function testJoiningOfSkipsMembersAndOpenOnboardings(): void {
		$people = [
			'uid:member'  => ['name' => 'M', 'email' => 'm@x', 'nextcloudUserId' => 'member', 'role' => 'member', 'keys' => ['uid:member', 'email:m@x']],
			'email:open@x' => ['name' => 'O', 'email' => 'open@x', 'nextcloudUserId' => '', 'role' => 'member', 'keys' => ['email:open@x']],
			'uid:known'   => ['name' => 'K', 'email' => 'k@x', 'nextcloudUserId' => 'known', 'role' => 'chair', 'keys' => ['uid:known', 'email:k@x']],
			'email:new@x' => ['name' => 'N', 'email' => 'new@x', 'nextcloudUserId' => '', 'role' => 'member', 'keys' => ['email:new@x']],
		];

		$joining = $this->matcher->joiningOf(
			people: $people,
			context: [
				'memberKeys' => ['email:m@x' => true],
				'open'       => ['p-open' => true],
				'persons'    => ['email:open@x' => 'p-open', 'email:k@x' => 'p-known'],
			]
		);

		$this->assertSame(
			[
				['key' => 'uid:known', 'name' => 'K', 'email' => 'k@x', 'nextcloudUserId' => 'known', 'role' => 'chair', 'personId' => 'p-known'],
				['key' => 'email:new@x', 'name' => 'N', 'email' => 'new@x', 'nextcloudUserId' => '', 'role' => 'member', 'personId' => ''],
			],
			$joining
		);
	}//end testJoiningOfSkipsMembersAndOpenOnboardings()

	/**
	 * A matched person without an open onboarding still joins.
	 *
	 * @return void
	 */
	public function testJoiningOfKeepsMatchedPersonWithoutOpenOnboarding(): void {
		$joining = $this->matcher->joiningOf(
			people: ['uid:a' => ['name' => 'A', 'email' => '', 'nextcloudUserId' => 'a', 'role' => 'member', 'keys' => ['uid:a']]],
			context: ['memberKeys' => [], 'open' => ['p-other' => true], 'persons' => ['uid:a' => 'p-a']]
		);

		$this->assertCount(1, $joining);
		$this->assertSame('p-a', $joining[0]['personId']);
	}//end testJoiningOfKeepsMatchedPersonWithoutOpenOnboarding()

	/**
	 * Members still on the roster or with an open offboarding are not leaving.
	 *
	 * @return void
	 */
	public function testLeavingOfSkipsRosterMembersAndOpenOffboardings(): void {
		$members = [
			['membershipId' => 'ms-1', 'personId' => 'p-1', 'name' => 'Stays', 'role' => 'member', 'keys' => ['uid:stay', 'email:stay@x']],
			['membershipId' => 'ms-2', 'personId' => 'p-2', 'name' => 'Open', 'role' => 'member', 'keys' => ['uid:open']],
			['membershipId' => 'ms-3', 'personId' => 'p-3', 'name' => 'Goes', 'role' => 'chair', 'keys' => ['uid:goes']],
		];

		$leaving = $this->matcher->leavingOf(
			members: $members,
			context: ['rosterKeys' => ['email:stay@x' => true], 'open' => ['ms-2' => true]]
		);

		$this->assertSame([['membershipId' => 'ms-3', 'personId' => 'p-3', 'name' => 'Goes', 'role' => 'chair']], $leaving);
	}//end testLeavingOfSkipsRosterMembersAndOpenOffboardings()

	/**
	 * A person's keys are account first, then lower-cased email; none without either.
	 *
	 * @return void
	 */
	public function testPersonKeys(): void {
		$this->assertSame(['uid:ann', 'email:ann@x.org'], $this->matcher->personKeys(['nextcloudUserId' => ' ann ', 'email' => ' Ann@X.org ']));
		$this->assertSame(['email:b@x'], $this->matcher->personKeys(['email' => 'B@X']));
		$this->assertSame(['uid:c'], $this->matcher->personKeys(['nextcloudUserId' => 'c', 'email' => '']));
		$this->assertSame([], $this->matcher->personKeys([]));
	}//end testPersonKeys()

}//end class
