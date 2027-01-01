<?php

/**
 * Decidiq Agenda Submission Request
 *
 * Who asks to change a meeting's agenda, for which meeting, and on which day.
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
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;

/**
 * The meeting, the caller and the day of a member's agenda request.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
final class AgendaSubmissionRequest
{
	/**
	 * @param string            $meetingId The meeting whose agenda is changed.
	 * @param string            $userId    The caller's Nextcloud user id.
	 * @param DateTimeImmutable $today     The day of the request, which decides whether a membership is active.
	 */
	public function __construct(
		public readonly string $meetingId,
		public readonly string $userId,
		public readonly DateTimeImmutable $today,
	) {
	}//end __construct()

	/**
	 * The day of the request as `Y-m-d`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function day(): string {
		return $this->today->format('Y-m-d');
	}//end day()
}//end class
