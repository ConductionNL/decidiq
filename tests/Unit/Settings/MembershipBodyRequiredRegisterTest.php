<?php

/**
 * A membership always has a body (REQ-PMB-015).
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Settings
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

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The merged register refuses a membership without a governance body, and
 * still accepts a guest participant without one.
 */
class MembershipBodyRequiredRegisterTest extends TestCase {

	/**
	 * A membership without a body is refused; with one it is valid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-015-a-membership-always-has-a-body
	 */
	public function testAMembershipWithoutABodyIsRefused(): void {
		self::assertSame(
			['missing required property governanceBody'],
			MergedRegisterSchema::violations(slug: 'membership', payload: ['role' => 'chair'])
		);
		self::assertSame(
			[],
			MergedRegisterSchema::violations(slug: 'membership', payload: ['role' => 'chair', 'governanceBody' => '00000000-0000-4000-8000-000000000001'])
		);
	}//end testAMembershipWithoutABodyIsRefused()

	/**
	 * Requiring the body keeps the base schema's required role: the fragment's
	 * `required` list is merged with the base list, not put in its place.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-015-a-membership-always-has-a-body
	 */
	public function testAMembershipWithABodyStillNeedsItsRole(): void {
		self::assertSame(
			['missing required property role'],
			MergedRegisterSchema::violations(slug: 'membership', payload: ['governanceBody' => '00000000-0000-4000-8000-000000000001'])
		);
	}//end testAMembershipWithABodyStillNeedsItsRole()

	/**
	 * A guest of a meeting without a governing body stays a valid participant.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-015-a-membership-always-has-a-body
	 */
	public function testAGuestParticipantNeedsNoBody(): void {
		self::assertSame(
			[],
			MergedRegisterSchema::violations(slug: 'participant', payload: ['displayName' => 'Guest', 'role' => 'guest'])
		);
	}//end testAGuestParticipantNeedsNoBody()
}//end class
