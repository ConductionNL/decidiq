<?php

/**
 * Tests for the rules of the meeting legacy fields backfill.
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
 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MeetingLegacyFields;
use PHPUnit\Framework\TestCase;

/**
 * The four scenarios of REQ-CTM-013, on the pure rules.
 */
final class MeetingLegacyFieldsTest extends TestCase {

	/**
	 * The MeetingTypes per body.
	 *
	 * @var array<string, array<int, array{id: string, name: string}>>
	 */
	private const TYPES = [
		'body-raad' => [
			['id' => 'type-committee', 'name' => 'Committee'],
			['id' => 'type-regular', 'name' => 'Regular meeting'],
		],
		'body-other' => [
			['id' => 'type-other-committee', 'name' => 'committee'],
		],
	];

	/**
	 * An old committee meeting gets its own body's committee type.
	 *
	 * @return void
	 */
	public function testAnOldMeetingGetsItsMeetingType(): void {
		$result = (new MeetingLegacyFields())->patchFor(meeting: ['meetingType' => 'committee', 'governanceBody' => 'body-raad'], types: self::TYPES);

		self::assertSame(['type' => 'type-committee', 'meetingTypeDeprecated' => false], $result['patch']);
		self::assertNull($result['unmatched']);

		$regular = (new MeetingLegacyFields())->patchFor(meeting: ['meetingType' => 'regular', 'governanceBody' => 'body-raad'], types: self::TYPES);
		self::assertSame('type-regular', $regular['patch']['type'], 'the English label matches too');
	}//end testAnOldMeetingGetsItsMeetingType()

	/**
	 * A value without a type of that name in the meeting's own body is reported, not guessed.
	 *
	 * @return void
	 */
	public function testALegacyValueWithoutAMatchingTypeIsReported(): void {
		$result = (new MeetingLegacyFields())->patchFor(meeting: ['meetingType' => 'public hearing', 'governanceBody' => 'body-raad'], types: self::TYPES);
		self::assertSame(['meetingTypeDeprecated' => true], $result['patch']);
		self::assertSame('public hearing', $result['unmatched']);

		$noBody = (new MeetingLegacyFields())->patchFor(meeting: ['meetingType' => 'committee', 'governanceBody' => 'body-unknown'], types: self::TYPES);
		self::assertArrayNotHasKey('type', $noBody['patch'], 'another body\'s type is never taken');

		$twice = (new MeetingLegacyFields())->patchFor(
			meeting: ['meetingType' => 'committee', 'governanceBody' => 'body-raad'],
			types: ['body-raad' => [['id' => 'a', 'name' => 'Committee'], ['id' => 'b', 'name' => 'committee meeting']]]
		);
		self::assertSame('committee', $twice['unmatched'], 'two matching types are not guessed between');
	}//end testALegacyValueWithoutAMatchingTypeIsReported()

	/**
	 * The deprecated attendance fields fill an empty attendance mode and location.
	 *
	 * @return void
	 */
	public function testAttendanceModeAndLinkAreCarriedOver(): void {
		$result = (new MeetingLegacyFields())->patchFor(
			meeting: ['eventAttendanceMode' => 'schema:OnlineEventAttendanceMode', 'virtualLocation' => 'https://meet.example.org/raad'],
			types: self::TYPES
		);

		self::assertSame(['meetingMode' => 'digital', 'location' => 'https://meet.example.org/raad'], $result['patch']);
	}//end testAttendanceModeAndLinkAreCarriedOver()

	/**
	 * A meeting the step already moved, or a value a person set, is left alone.
	 *
	 * @return void
	 */
	public function testRunningItTwiceChangesNothing(): void {
		$meeting = [
			'meetingType'         => 'committee',
			'governanceBody'      => 'body-raad',
			'eventAttendanceMode' => 'schema:OnlineEventAttendanceMode',
			'virtualLocation'     => 'https://meet.example.org/raad',
		];
		$first   = (new MeetingLegacyFields())->patchFor(meeting: $meeting, types: self::TYPES);
		$second  = (new MeetingLegacyFields())->patchFor(meeting: array_merge($meeting, $first['patch']), types: self::TYPES);
		self::assertSame([], $second['patch']);

		$set = (new MeetingLegacyFields())->patchFor(
			meeting: array_merge($meeting, ['type' => 'type-chosen', 'meetingMode' => 'hybrid', 'location' => 'Raadzaal']),
			types: self::TYPES
		);
		self::assertSame([], $set['patch']);
	}//end testRunningItTwiceChangesNothing()
}//end class
