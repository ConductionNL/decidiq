<?php

/**
 * Motion Forwarded Activity
 *
 * Publishes a forwarded motion to the Nextcloud activity feed.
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
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Activity\DecidiqProvider;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Logs "Motie ... doorgestuurd naar [body name]" for a forward.
 *
 * The entry names the target body (its id when it has no readable name) and
 * links to the forwarded motion. A failure to publish never undoes the forward.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */
class MotionForwardedActivity {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface     $container     Resolves the activity publisher.
	 * @param ObjectServiceInterface $objectService Reads the target body's name.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Publish the forward.
	 *
	 * @param array<string, string> $notice The forward: forwardedMotionId, targetBodyId and title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
	 */
	public function publish(array $notice): void {
		$bodyName = (new GovernanceBodyNames(objectService: $this->objectService))->nameOf(bodyId: $notice['targetBodyId']);
		$activity = self::entry(notice: $notice, bodyName: $bodyName);
		try {
			$this->container->get(ActivityPublisherService::class)->publishGovernanceEvent(activity: $activity);
		} catch (Throwable) {
			// The activity feed is a record of the forward, not part of it.
			return;
		}

	}//end publish()

	/**
	 * The activity entry of a forward.
	 *
	 * @param array<string, string> $notice   The forward: forwardedMotionId, targetBodyId and title.
	 * @param string                $bodyName The target body's name, or ''.
	 *
	 * @return array{subject: string, title: string, status: string, objectType: string, objectUuid: string, segment: string} The entry.
	 */
	private static function entry(array $notice, string $bodyName): array {
		$status = $bodyName;
		if ($status === '') {
			$status = $notice['targetBodyId'];
		}

		return [
			'subject'    => DecidiqProvider::SUBJECT_MOTION_FORWARDED,
			'title'      => $notice['title'],
			'status'     => $status,
			'objectType' => 'decision',
			'objectUuid' => $notice['forwardedMotionId'],
			'segment'    => 'motions',
		];

	}//end entry()
}//end class
