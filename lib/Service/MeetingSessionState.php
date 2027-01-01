<?php

/**
 * Decidiq Meeting Session State
 *
 * Tells whether a meeting is in session, so a call on its agenda items goes
 * to the chair's route while it is and to the member submission otherwise.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Listener\EntityPayloadReader;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Reads whether a meeting's lifecycle is `opened`.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
 */
class MeetingSessionState {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Whether the meeting exists and its lifecycle is `opened`.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @return bool True while the meeting is in session.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
	 */
	public function isInSession(string $meetingId): bool {
		$entity = $this->objectService->find(id: $meetingId, options: (new RegisterOptions())->find(schema: 'meeting'));
		if ($entity === null) {
			return false;
		}

		$meeting = (new EntityPayloadReader())->payloadOf(entity: $entity);
		return ($meeting['lifecycle'] ?? null) === 'opened';
	}//end isInSession()
}//end class
