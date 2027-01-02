<?php

/**
 * Meeting Session State Test
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Listener\EntityPayloadReader;
use OCA\Decidiq\Service\MeetingSessionState;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Only a meeting whose lifecycle is `opened` is in session.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
 */
#[CoversClass(MeetingSessionState::class)]
#[UsesClass(EntityPayloadReader::class)]
#[UsesClass(RegisterOptions::class)]
class MeetingSessionStateTest extends TestCase {

	/**
	 * An opened meeting is in session; a scheduled, closed or missing one is not.
	 *
	 * @return void
	 */
	public function testOnlyAnOpenedMeetingIsInSession(): void {
		$this->assertTrue($this->stateFor(lifecycle: 'opened')->isInSession(meetingId: 'meeting-1'));
		$this->assertFalse($this->stateFor(lifecycle: 'scheduled')->isInSession(meetingId: 'meeting-1'));
		$this->assertFalse($this->stateFor(lifecycle: 'closed')->isInSession(meetingId: 'meeting-1'));
		$this->assertFalse($this->stateFor(lifecycle: null)->isInSession(meetingId: 'meeting-1'));
	}//end testOnlyAnOpenedMeetingIsInSession()

	/**
	 * Build the state over one meeting.
	 *
	 * @param string|null $lifecycle The meeting's lifecycle, or null when the meeting does not exist.
	 *
	 * @return MeetingSessionState
	 */
	private function stateFor(?string $lifecycle): MeetingSessionState {
		$meeting = null;
		if ($lifecycle !== null) {
			$meeting = new ObjectEntity();
			$meeting->setObject(['id' => 'meeting-1', 'lifecycle' => $lifecycle]);
		}

		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($meeting);

		return new MeetingSessionState(objectService: $objects);
	}//end stateFor()
}//end class
