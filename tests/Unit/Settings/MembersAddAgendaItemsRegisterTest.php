<?php

/**
 * Members Add Agenda Items Register Test
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The merged register keeps a proposal's status, names the submitter, offers the body's agenda setting
 * and keeps agenda item create away from ordinary signed-in users.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
class MembersAddAgendaItemsRegisterTest extends TestCase {

	/**
	 * An agenda item declares status with the English values, and the submitter.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-006-participants-can-propose-agenda-items-for-chair-review
	 */
	public function testAnAgendaItemKeepsItsProposalStatusAndSubmitter(): void {
		$properties = MergedRegisterSchema::forSlug(slug: 'agenda-item')['properties'];

		self::assertSame(expected: ['proposed', 'accepted', 'rejected'], actual: $properties['status']['enum']);
		self::assertSame(expected: 'string', actual: $properties['submitter']['type']);
	}//end testAnAgendaItemKeepsItsProposalStatusAndSubmitter()

	/**
	 * The body configuration offers direct and proposal, proposal by default.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
	 */
	public function testTheBodyChoosesHowMembersItemsArrive(): void {
		$setting = MergedRegisterSchema::forSlug(slug: 'body-governance-configuration')['properties']['agendaSubmission'];

		self::assertSame(expected: ['direct', 'proposal'], actual: $setting['enum']);
		self::assertSame(expected: 'proposal', actual: $setting['default']);
	}//end testTheBodyChoosesHowMembersItemsArrive()

	/**
	 * Creating an agenda item through the object API is for administrators and the secretariat only.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s3-adding-closes-when-the-meeting-opens
	 */
	public function testTheObjectApiCannotBypassTheCutOff(): void {
		$create = MergedRegisterSchema::forSlug(slug: 'agenda-item')['authorization']['create'];

		self::assertSame(expected: ['decidiq-administrators', 'decidesk-administrators', 'decidiq-secretariat'], actual: array_slice($create, 0, 3));
		self::assertSame(expected: ['role' => ['$in' => ['chair', 'secretary']]], actual: $create[3]['match']['governanceBody']['$memberOf']['where']);
		// The chair and secretary of the body, also through an active membership (REQ-GBD-014).
		$membership = $create[4]['match']['governanceBody']['$memberOf'];
		self::assertSame(expected: 'membership', actual: $membership['schema']);
		self::assertSame(expected: ['role' => ['$in' => ['chair', 'secretary']]], actual: $membership['where']);
		self::assertSame(expected: ['from' => 'startDate', 'until' => 'endDate'], actual: $membership['current']);
		self::assertCount(expectedCount: 5, haystack: $create);
	}//end testTheObjectApiCannotBypassTheCutOff()
}//end class
