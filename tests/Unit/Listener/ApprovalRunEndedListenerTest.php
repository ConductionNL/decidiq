<?php

/**
 * Unit tests for ApprovalRunEndedListener: an ended run's uuid goes to the
 * conclusion announcer, and an event that carries no run uuid is ignored.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Kernel\Contracts\ApprovalConclusionAnnouncerInterface;
use OCA\Decidiq\Listener\ApprovalRunEndedListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

final class ApprovalRunEndedListenerTest extends TestCase {

	/**
	 * An event with a run uuid has that uuid announced, once.
	 *
	 * @return void
	 */
	public function testTheEndedRunIsAnnounced(): void {
		$announcer = $this->createMock(ApprovalConclusionAnnouncerInterface::class);
		$announcer->expects($this->once())->method('announceRunEnded')->with('run-uuid-1');

		$event = new class() extends Event {
			/**
			 * The run uuid.
			 *
			 * @return string
			 */
			public function getRunUuid(): string {
				return 'run-uuid-1';
			}
		};

		(new ApprovalRunEndedListener($announcer))->handle($event);
	}//end testTheEndedRunIsAnnounced()

	/**
	 * An event without a run uuid getter is ignored, so nothing is announced.
	 *
	 * @return void
	 */
	public function testAnEventWithoutARunUuidIsIgnored(): void {
		$announcer = $this->createMock(ApprovalConclusionAnnouncerInterface::class);
		$announcer->expects($this->never())->method('announceRunEnded');

		(new ApprovalRunEndedListener($announcer))->handle(new Event());
	}//end testAnEventWithoutARunUuidIsIgnored()
}//end class
