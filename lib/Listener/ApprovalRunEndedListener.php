<?php

/**
 * Approval Run Ended Listener
 *
 * Announces an approval route that ran as an OpenRegister flow when its run
 * ends: OpenRegister dispatches FlowRunTerminalEvent once per run, whoever
 * completed the last task, so the conclusion is raised once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Kernel\Contracts\ApprovalConclusionAnnouncerInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Hands an ended run to the conclusion announcer.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class ApprovalRunEndedListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param ApprovalConclusionAnnouncerInterface $announcer The one door a conclusion leaves by.
	 */
	public function __construct(
		private readonly ApprovalConclusionAnnouncerInterface $announcer,
	) {
	}//end __construct()

	/**
	 * Announce the run's route, when the run is an approval run.
	 *
	 * The event is OpenRegister's, read by its getters so this class loads on
	 * an instance without OpenRegister; the announcer ignores any run that is
	 * not an approval route's.
	 *
	 * @param Event $event The run-terminal event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (method_exists($event, 'getRunUuid') === false) {
			return;
		}

		$this->announcer->announceRunEnded(run: (string)$event->getRunUuid());
	}//end handle()
}//end class
