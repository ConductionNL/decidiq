<?php

/**
 * Decidiq Meeting Series Change
 *
 * A request to change the pattern of a meeting series: which template
 * meeting, the new pattern, and who asks (meeting-series REQ-MSR-003).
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
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * A series pattern change.
 *
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
 */
final class MeetingSeriesChange {

	/**
	 * Constructor.
	 *
	 * @param string               $meetingId The template meeting (the one carrying `seriesPattern`).
	 * @param array<string, mixed> $pattern   The new pattern.
	 * @param string               $actor     The user making the change.
	 * @param string               $standingAgenda The agenda template a standing-agenda change names, or ''.
	 */
	public function __construct(
		public readonly string $meetingId,
		public readonly array $pattern,
		public readonly string $actor,
		public readonly string $standingAgenda = '',
	) {
	}//end __construct()
}//end class
