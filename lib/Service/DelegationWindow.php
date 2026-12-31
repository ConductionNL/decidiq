<?php

/**
 * Delegation Window
 *
 * Whether a stored absence delegation covers today (dates inclusive).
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
 * @spec openspec/specs/user-settings/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;

/**
 * Date rules of an absence delegation, for NotificationPreferenceService.
 */
class DelegationWindow {

	/**
	 * Whether the stored delegation window covers today (dates inclusive).
	 *
	 * @param array<string, mixed>   $pref  The stored preference
	 * @param DateTimeImmutable|null $today Clock override for tests (defaults to today)
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	public function covers(array $pref, ?DateTimeImmutable $today): bool {
		$until = ($pref['delegationUntil'] ?? null);
		if ($this->isFilledString(value: $until) === false) {
			// No expiry configured — treat as not active (the spec requires
			// delegation to expire automatically, so an unbounded delegation
			// is never honoured).
			return false;
		}

		$todayStr = ($today ?? new DateTimeImmutable())->format('Y-m-d');
		if ($this->delegationStartsAfter(from: ($pref['delegationFrom'] ?? null), todayStr: $todayStr) === true) {
			return false;
		}

		return (substr($until, 0, 10) < $todayStr) === false;
	}//end covers()

	/**
	 * Whether a stored delegation start date lies after today; a blank start means "already started".
	 *
	 * @param mixed  $from     The stored delegationFrom value
	 * @param string $todayStr Today as Y-m-d
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function delegationStartsAfter(mixed $from, string $todayStr): bool {
		return $this->isFilledString(value: $from) === true && substr($from, 0, 10) > $todayStr;
	}//end delegationStartsAfter()

	/**
	 * Whether a stored value is a non-empty string.
	 *
	 * @param mixed $value The stored value
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true non-empty-string $value
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	public function isFilledString(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isFilledString()
}//end class
