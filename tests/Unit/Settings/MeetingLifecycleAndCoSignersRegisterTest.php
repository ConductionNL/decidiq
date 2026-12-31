<?php

/**
 * Register test: a meeting is accepted in the draft lifecycle and co-signers stay a list.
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
 * The shipped meeting and decision schemas accept the payloads the data-model spec lists
 * and refuse the ones that break its rules.
 *
 * @spec openspec/specs/schemas-and-data-model/spec.md
 */
class MeetingLifecycleAndCoSignersRegisterTest extends TestCase {

	/**
	 * Scenario "Meeting created in draft lifecycle": a draft meeting with its required fields is valid,
	 * a lifecycle outside the declared states and a missing required field are refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-003-meeting-schema
	 */
	public function testAMeetingIsAcceptedInTheDraftLifecycle(): void {
		$meeting = [
			'title'         => 'Raadsvergadering',
			'meetingType'   => 'regular',
			'scheduledDate' => '2026-03-01T19:30:00Z',
			'meetingMode'   => 'in-person',
			'lifecycle'     => 'draft',
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'meeting', payload: $meeting));

		$meeting['lifecycle'] = 'postponed';
		self::assertSame(
			['lifecycle is not one of the enum values'],
			MergedRegisterSchema::violations(slug: 'meeting', payload: $meeting)
		);

		unset($meeting['title']);
		$meeting['lifecycle'] = 'draft';
		self::assertSame(
			['missing required property title'],
			MergedRegisterSchema::violations(slug: 'meeting', payload: $meeting)
		);

	}//end testAMeetingIsAcceptedInTheDraftLifecycle()

	/**
	 * Scenario "Motion co-signers stored as array": the motion's coSigners is a list of strings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-005-motion-schema
	 */
	public function testMotionCoSignersAreStoredAsAList(): void {
		$motion = [
			'title'        => 'Motie fietspad',
			'text'         => 'De raad verzoekt het college een fietspad aan te leggen.',
			'decisionType' => 'motion',
			'coSigners'    => ['Jan Smit', 'Lisa de Jong'],
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'decision', payload: $motion));

		$motion['coSigners'] = 'Jan Smit';
		self::assertSame(
			['coSigners is not of type array'],
			MergedRegisterSchema::violations(slug: 'decision', payload: $motion)
		);

	}//end testMotionCoSignersAreStoredAsAList()

}//end class
