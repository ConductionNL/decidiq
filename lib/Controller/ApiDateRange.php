<?php

/**
 * Decidiq Api Date Range
 *
 * Parses the `[gte]` / `[lte]` date range filter of ApiController's public
 * REST list resources.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-api-002
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

/**
 * A validated `[gte]` / `[lte]` date range from a list request's query.
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-api-002
 */
final class ApiDateRange {
	/**
	 * A validated `[gte]` / `[lte]` date range, or null when malformed.
	 *
	 * @param mixed $value The raw query value (PHP parses `x[gte]=` into an array).
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-api-002
	 */
	public function parse(mixed $value): ?array {
		if (self::isFilledArray(value: $value) === false) {
			return null;
		}

		$range = [];
		foreach ($value as $operator => $bound) {
			if (self::isRangeBound(operator: $operator, bound: $bound) === false) {
				return null;
			}

			$range[$operator] = self::boundOf(operator: $operator, bound: $bound);
		}

		return $range;
	}//end parse()

	/**
	 * Whether a value is a non-empty array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when it is.
	 *
	 * @psalm-assert-if-true non-empty-array $value
	 */
	private static function isFilledArray(mixed $value): bool {
		return is_array($value) === true && $value !== [];
	}//end isFilledArray()

	/**
	 * Whether a query entry is a `gte` / `lte` operator with a well-formed date bound.
	 *
	 * @param int|string $operator The entry's key.
	 * @param mixed      $bound    The entry's value.
	 *
	 * @return bool True when it is.
	 *
	 * @psalm-assert-if-true string $operator
	 * @psalm-assert-if-true string $bound
	 */
	private static function isRangeBound(int|string $operator, mixed $bound): bool {
		return in_array($operator, ['gte', 'lte'], true) === true && self::isDateBound(bound: $bound) === true;
	}//end isRangeBound()

	/**
	 * Whether a raw range bound is a well-formed ISO date or date-time on a real calendar day.
	 *
	 * @param mixed $bound The raw bound.
	 *
	 * @return bool
	 */
	private static function isDateBound(mixed $bound): bool {
		if (is_string($bound) === false
			|| preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/', $bound) !== 1
		) {
			return false;
		}

		return checkdate((int)substr($bound, 5, 2), (int)substr($bound, 8, 2), (int)substr($bound, 0, 4));
	}//end isDateBound()

	/**
	 * A date-only upper bound includes that whole day: a meeting at 19:30 on
	 * the 30th is "within June" (spec: Date range filter).
	 *
	 * @param string $operator The range operator, gte or lte.
	 * @param string $bound    The validated date bound.
	 *
	 * @return string The bound to filter on.
	 */
	private static function boundOf(string $operator, string $bound): string {
		if ($operator === 'lte' && strlen($bound) === 10) {
			return $bound.'T23:59:59';
		}

		return $bound;
	}//end boundOf()
}//end class
