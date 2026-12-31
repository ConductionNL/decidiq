<?php

/**
 * A meeting type holds the audiences its meetings are for.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/activity-calendar/spec.md#scenario-the-administrator-marks-an-information-evening-for-residents
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The audiences of a meeting type, as the merged register declares them.
 */
class MeetingTypeAudiencesRegisterTest extends TestCase {

	/**
	 * A meeting type that lists residents and council is valid, and keeps both.
	 *
	 * @return void
	 */
	public function testAMeetingTypeHoldsResidentsAndCouncilAsAudiences(): void {
		$payload = ['name' => 'Informatieavond', 'governanceBody' => 'body-gemeenteraad', 'audiences' => ['residents', 'council']];
		$schema  = MergedRegisterSchema::forSlug(slug: 'meeting-type');

		self::assertSame([], MergedRegisterSchema::violations(slug: 'meeting-type', payload: $payload));
		self::assertSame('array', $schema['properties']['audiences']['type']);
		self::assertContains('residents', $schema['properties']['audiences']['items']['enum']);
		self::assertContains('council', $schema['properties']['audiences']['items']['enum']);
		self::assertSame(['residents', 'council'], $payload['audiences']);
	}//end testAMeetingTypeHoldsResidentsAndCouncilAsAudiences()

	/**
	 * A meeting type without audiences stays valid, and the audiences a type may
	 * list are exactly the five the calendar filters on.
	 *
	 * @return void
	 */
	public function testNoAudiencesIsValidAndTheAudiencesAreTheCalendarsFive(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'meeting-type');

		self::assertSame([], MergedRegisterSchema::violations(slug: 'meeting-type', payload: ['name' => 'Informatieavond', 'governanceBody' => 'body-gemeenteraad']));
		self::assertNotContains('audiences', ($schema['required'] ?? []), 'a type needs no audience');
		self::assertSame(
			['council', 'executive', 'joint-arrangement', 'residents', 'staff'],
			$schema['properties']['audiences']['items']['enum']
		);
	}//end testNoAudiencesIsValidAndTheAudiencesAreTheCalendarsFive()
}//end class
