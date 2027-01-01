<?php

/**
 * Decidiq Agenda Item Duration
 *
 * The duration of an agenda item a member adds, read from the request.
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

/**
 * Reads an agenda item's `estimatedDuration` from a request body as whole minutes.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
final class AgendaItemDuration {
	/**
	 * The longest duration accepted, in minutes: one day. A larger value is a typo or an abuse, not an agenda item.
	 */
	public const MAX_MINUTES = 1440;

	/**
	 * Construct the duration.
	 *
	 * @param mixed $value The request's `estimatedDuration`.
	 */
	public function __construct(
		private readonly mixed $value,
	) {
	}//end __construct()

	/**
	 * The duration in whole minutes, rounded up, or null when the value is no positive, finite number of at most a day.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function minutes(): ?int {
		if (is_numeric($this->value) === false) {
			return null;
		}

		$minutes = (float)$this->value;
		if (is_finite($minutes) === false || $minutes <= 0 || $minutes > self::MAX_MINUTES) {
			return null;
		}

		return (int)ceil($minutes);
	}//end minutes()
}//end class
