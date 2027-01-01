<?php

/**
 * Contract of SeriesTimezoneRepair.
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Structural contract, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Decidiq\Kernel\Contracts;

/**
 * Moves the meetings of series stored before a series timezone existed to their local start time.
 */
interface SeriesTimezoneRepairInterface {
	/**
	 * Repair every series that has no stored timezone and has meetings that have not started.
	 *
	 * @return integer How many meetings were moved.
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
	 */
	public function repair(): int;
}//end interface
