<?php

/**
 * Unit tests for WrittenRoundPortalLink, the request a member makes through a portal answer link.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\WrittenRoundPortalLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only a non-empty linked account counts, and only its own member entry is signed in.
 */
#[CoversClass(WrittenRoundPortalLink::class)]
class WrittenRoundPortalLinkTest extends TestCase {

	/**
	 * A session without a linked account, or with an empty one, has no account.
	 *
	 * @return void
	 */
	public function testOnlyANonEmptyLinkedAccountCounts(): void {
		$this->assertTrue((new WrittenRoundPortalLink(roundId: 'r-1', token: 't', nextcloudUserId: 'mark'))->hasAccount());
		$this->assertFalse((new WrittenRoundPortalLink(roundId: 'r-1', token: 't', nextcloudUserId: null))->hasAccount());
		$this->assertFalse((new WrittenRoundPortalLink(roundId: 'r-1', token: 't', nextcloudUserId: ''))->hasAccount());
	}//end testOnlyANonEmptyLinkedAccountCounts()

	/**
	 * The member is signed in only when its user id is the linked account.
	 *
	 * @return void
	 */
	public function testOnlyTheLinkedAccountsOwnMemberIsSignedIn(): void {
		$link = new WrittenRoundPortalLink(roundId: 'r-1', token: 't', nextcloudUserId: 'mark');

		$this->assertTrue($link->isSignedIn(member: ['userId' => 'mark', 'membership' => 'm-mark']));
		$this->assertFalse($link->isSignedIn(member: ['userId' => 'jan', 'membership' => 'm-jan']));
		$this->assertFalse($link->isSignedIn(member: ['membership' => 'm-mark']));
		$this->assertFalse($link->isSignedIn(member: null));
	}//end testOnlyTheLinkedAccountsOwnMemberIsSignedIn()

	/**
	 * Without a linked account no member is signed in, not even one without a user id.
	 *
	 * @return void
	 */
	public function testNoAccountSignsNobodyIn(): void {
		$link = new WrittenRoundPortalLink(roundId: 'r-1', token: 't', nextcloudUserId: '');

		$this->assertFalse($link->isSignedIn(member: ['userId' => '']));
		$this->assertFalse($link->isSignedIn(member: []));
	}//end testNoAccountSignsNobodyIn()
}//end class
