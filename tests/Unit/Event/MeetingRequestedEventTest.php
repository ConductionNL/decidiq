<?php

/**
 * Tests for MeetingRequestedEvent.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/meeting-requested-event/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Event;

use OCA\Decidiq\Event\MeetingRequestedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The request carries its producer's data and the answer.
 */
#[CoversClass(\OCA\Decidiq\Event\MeetingRequestedEvent::class)]
class MeetingRequestedEventTest extends TestCase {

	/**
	 * The actor defaults to the session user and is kept when given.
	 *
	 * @return void
	 */
	public function testTheActorIsCarried(): void {
		$this->assertSame('', (new MeetingRequestedEvent(subject: ['id' => 's'], meeting: []))->getActorId());

		$event = new MeetingRequestedEvent(subject: ['id' => 's'], meeting: ['title' => 'Raad'], actorId: 'griffier');
		$this->assertSame('griffier', $event->getActorId());
		$this->assertSame(['id' => 's'], $event->getSubject());
		$this->assertSame(['title' => 'Raad'], $event->getMeeting());
	}//end testTheActorIsCarried()
}//end class
