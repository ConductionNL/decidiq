<?php

/**
 * What the series timezone repair does to one series.
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;

/**
 * The template meeting, the timezone the series gets and the template's start in that zone.
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 */
final class SeriesRepairPlan {

	/**
	 * Constructor.
	 *
	 * @param string            $templateId The template meeting's id.
	 * @param string            $timezone   The IANA timezone the series gets.
	 * @param DateTimeImmutable $start      The template's start in that timezone.
	 */
	public function __construct(
		public readonly string $templateId,
		public readonly string $timezone,
		public readonly DateTimeImmutable $start,
	) {
	}//end __construct()
}//end class
