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
	 * Construct the duration.
	 *
	 * @param mixed $value The request's `estimatedDuration`.
	 */
	public function __construct(
		private readonly mixed $value,
	) {
	}//end __construct()

	/**
	 * The duration in whole minutes, rounded up, or null when the value is no positive number.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function minutes(): ?int {
		if (is_numeric($this->value) === false || (float)$this->value <= 0) {
			return null;
		}

		return (int)ceil((float)$this->value);
	}//end minutes()
}//end class
