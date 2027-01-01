<?php

/**
 * Unit test for MeetingSeriesChange.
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
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MeetingSeriesChange;
use PHPUnit\Framework\TestCase;

/**
 * The change carries exactly what it was given.
 *
 * @covers \OCA\Decidiq\Service\MeetingSeriesChange
 */
final class MeetingSeriesChangeTest extends TestCase {

	/**
	 * Meeting, pattern and actor are kept as given.
	 *
	 * @return void
	 */
	public function testItCarriesTheMeetingThePatternAndTheActor(): void {
		$pattern = ['frequency' => 'weekly', 'interval' => 2, 'until' => '2026-12-31'];
		$change  = new MeetingSeriesChange(meetingId: 'm1', pattern: $pattern, actor: 'secretary');

		$this->assertSame('m1', $change->meetingId);
		$this->assertSame($pattern, $change->pattern);
		$this->assertSame('secretary', $change->actor);
	}//end testItCarriesTheMeetingThePatternAndTheActor()
}//end class
