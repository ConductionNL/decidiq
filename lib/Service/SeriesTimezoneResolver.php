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

use OCP\IConfig;

/**
 * The timezone of a series: the template's own, else its body's, else the
 * creator's, else the instance default (`default_timezone`), else Europe/Amsterdam.
 *
 * A candidate that is empty or not a known IANA name is skipped, so a stale
 * setting never blocks a series. An instance default of UTC is skipped too:
 * it is what an unconfigured server reports, not a choice for a body's meetings.
 *
 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-007-a-series-keeps-its-local-start-time-all-year
 */
final class SeriesTimezoneResolver {

	/**
	 * The timezone a series gets when nothing else names one.
	 *
	 * @var string
	 */
	public const FALLBACK = 'Europe/Amsterdam';

	/**
	 * Instance defaults that do not count as a choice.
	 *
	 * @var array<int, string>
	 */
	private const UNSET_DEFAULTS = ['UTC', 'Etc/UTC'];

	/**
	 * Resolve the timezone for a series.
	 *
	 * @param array<string, mixed>                  $template The template meeting payload
	 * @param array<string, mixed>                  $body     The template's governance body payload, or [] when none
	 * @param array{user?: string, instance?: string} $settings The creator's timezone and the instance's `default_timezone`; '' or absent when unset
	 *
	 * @return string The first usable IANA timezone, or FALLBACK when none is usable
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
	 */
	public function resolve(array $template, array $body, array $settings): string {
		$userTimezone     = ($settings['user'] ?? '');
		$instanceTimezone = ($settings['instance'] ?? '');
		if (in_array($instanceTimezone, self::UNSET_DEFAULTS, true) === true) {
			$instanceTimezone = '';
		}

		foreach ([($template['timezone'] ?? ''), ($body['timezone'] ?? ''), $userTimezone, $instanceTimezone] as $candidate) {
			if (is_string($candidate) === true && $this->isKnown(timezone: $candidate) === true) {
				return $candidate;
			}
		}

		return self::FALLBACK;

	}//end resolve()

	/**
	 * The timezone settings `resolve()` falls back on: a user's Nextcloud timezone and the instance default.
	 *
	 * @param IConfig|null $config The configuration; null reads neither
	 * @param string       $user   The user whose timezone counts, or '' for none
	 *
	 * @return array{user: string, instance: string} The settings, each '' when unset
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
	 */
	public function settingsOf(?IConfig $config, string $user): array {
		$userTimezone = '';
		if ($user !== '') {
			$userTimezone = (string)$config?->getUserValue($user, 'core', 'timezone', '');
		}

		return ['user' => $userTimezone, 'instance' => (string)$config?->getSystemValueString('default_timezone', '')];

	}//end settingsOf()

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

		return in_array($timezone, timezone_identifiers_list(), true);

	}//end isKnown()
}//end class
