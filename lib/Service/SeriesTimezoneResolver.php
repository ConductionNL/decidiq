<?php

/**
 * Decidiq Series Timezone Resolver
 *
 * Picks the IANA timezone a new meeting series is generated in.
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
 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeZone;

/**
 * The timezone of a new series: the template's own, else its body's, else the creator's.
 *
 * A candidate that is empty or not a known IANA name is skipped, so a stale
 * setting never blocks a series; when none is usable the answer is empty and
 * the series keeps the offset of its start date.
 *
 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-007-a-series-keeps-its-local-start-time-all-year
 */
final class SeriesTimezoneResolver {

	/**
	 * Resolve the timezone for a series.
	 *
	 * @param array<string, mixed> $template     The template meeting payload
	 * @param array<string, mixed> $body         The template's governance body payload, or [] when none
	 * @param string               $userTimezone The creator's Nextcloud timezone, or ''
	 *
	 * @return string The first usable IANA timezone, or '' when none is usable
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
	 */
	public function resolve(array $template, array $body, string $userTimezone): string {
		foreach ([($template['timezone'] ?? ''), ($body['timezone'] ?? ''), $userTimezone] as $candidate) {
			if (is_string($candidate) === true && $this->isKnown(timezone: $candidate) === true) {
				return $candidate;
			}
		}

		return '';

	}//end resolve()

	/**
	 * Whether a name is a known IANA timezone.
	 *
	 * @param string $timezone The candidate name
	 *
	 * @return bool True when PHP knows the timezone
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
	 */
	private function isKnown(string $timezone): bool {
		if ($timezone === '') {
			return false;
		}

		return in_array($timezone, DateTimeZone::listIdentifiers(), true);

	}//end isKnown()
}//end class
