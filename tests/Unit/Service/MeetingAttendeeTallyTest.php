<?php

/**
 * Tests for MeetingAttendeeTally.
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
 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-002-closing-a-meeting-records-its-cost
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MeetingAttendeeTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who counts as an attendee of a body's meeting.
 */
#[CoversClass(\OCA\Decidiq\Service\MeetingAttendeeTally::class)]
class MeetingAttendeeTallyTest extends TestCase {

	/**
	 * Nobody and members of another body are not counted; without attendance every member counts.
	 *
	 * @return void
	 */
	public function testOnlyTheBodysMembersCount(): void {
		$tally = new MeetingAttendeeTally(bodyId: 'raad', overlay: static fn (array $participant): array => []);
		$tally->add(participant: null);
		$tally->add(participant: ['governanceBody' => 'staten']);
		$tally->add(participant: ['governanceBody' => 'raad']);
		$tally->add(participant: ['id' => 'no body given']);

		$this->assertSame(2, $tally->count());
	}//end testOnlyTheBodysMembersCount()

	/**
	 * Once attendance is taken only those present count.
	 *
	 * @return void
	 */
	public function testOnceAttendanceIsTakenOnlyThePresentCount(): void {
		$tally = new MeetingAttendeeTally(bodyId: 'raad', overlay: static fn (array $participant): array => ['attendanceStatus' => $participant['status']]);
		$tally->add(participant: ['status' => 'present']);
		$tally->add(participant: ['status' => 'absent']);
		$tally->add(participant: ['status' => '']);

		$this->assertSame(1, $tally->count());
	}//end testOnceAttendanceIsTakenOnlyThePresentCount()
}//end class
