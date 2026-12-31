<?php

/**
 * Meeting Transition Activity
 *
 * Publishes a meeting lifecycle transition to the Nextcloud activity feed.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Activity\DecidiqProvider;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Activity feed publication for MeetingService (fail-soft).
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */
class MeetingTransitionActivity {

	/**
	 * Constructor for MeetingTransitionActivity.
	 *
	 * @param ContainerInterface $container The DI container (resolves the publisher lazily)
	 * @param LoggerInterface    $logger    The logger
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Publish the lifecycle transition to the Nextcloud activity feed (fail-soft).
	 *
	 * @param string $meetingId UUID of the transitioned meeting
	 * @param string $title     The meeting title (falls back to the UUID)
	 * @param string $status    The state the meeting moved to
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	public function publish(string $meetingId, string $title, string $status): void {
		try {
			$this->container->get(ActivityPublisherService::class)->publishGovernanceEvent(
				activity: [
					'subject' => DecidiqProvider::SUBJECT_MEETING_TRANSITION,
					'title' => $title,
					'status' => $status,
					'objectType' => 'meeting',
					'objectUuid' => $meetingId,
					'segment' => 'meetings',
				]
			);
		} catch (Throwable $activityError) {
			$this->logger->debug('Decidiq: activity publish skipped', ['error' => $activityError->getMessage()]);
		}

	}//end publish()

}//end class
