<?php

/**
 * PicksFirstSet — the first of several keys that holds a value.
 *
 * WHY THIS IS A TRAIT. Readers of stored rows keep falling back from one field
 * name to the next (`sequence`, then `order`; `title`, then `name`, then
 * `filename`). Written as a `??` chain, each fall-back is a branch in the
 * reading unit; written as data, the unit stays flat and the preference order
 * is one readable list. A trait keeps that one body in one place without
 * a static call into another class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\Decidiq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Support;

/**
 * Reads the first key that is set and not null, the way a `??` chain does.
 *
 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
 */
trait PicksFirstSet {
	/**
	 * The value of the first key that is set and not null; null when none is.
	 *
	 * @param array<array-key, mixed> $from The array to read.
	 * @param list<string>            $keys The keys, in order of preference.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 */
	private static function firstSet(array $from, array $keys): mixed {
		foreach ($keys as $key) {
			if (isset($from[$key]) === true) {
				return $from[$key];
			}
		}

		return null;
	}//end firstSet()
}//end trait
