<?php

/**
 * Dates on a theme timeline: sortable forms of periods, their order, and whether an object is public.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-publication-theme-pages/specs/public-publication/spec.md#requirement-req-thp-002-a-theme-shows-a-timeline-of-what-belongs-to-it
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Pure date helpers of {@see ThemeTimelineBuilder}.
 *
 * @spec openspec/changes/archive/2026-11-24-publication-theme-pages/specs/public-publication/spec.md#requirement-req-thp-002-a-theme-shows-a-timeline-of-what-belongs-to-it
 */
class ThemeTimelineDates {

	/**
	 * Whether an object's publication date has passed and it is not depublished.
	 *
	 * @param array<string, mixed> $object The object data.
	 *
	 * @return bool True when public.
	 *
	 * @spec openspec/changes/archive/2026-11-24-publication-theme-pages/specs/public-publication/spec.md#requirement-req-thp-002-a-theme-shows-a-timeline-of-what-belongs-to-it
	 */
	public function isPublic(array $object): bool {
		$now = time();
		$published = strtotime((string)($object['publicationDate'] ?? ''));
		if ($published === false || $published > $now) {
			return false;
		}

		$depublished = strtotime((string)($object['depublicationDate'] ?? ''));
		return $depublished === false || $depublished > $now;
	}//end isPublic()

	/**
	 * A date as a sortable `YYYY-MM-DD...` string; a quarter or month period starts on its first day.
	 *
	 * @param string|null $value The date, date-time, `YYYY-Qn` or `YYYY-MM`.
	 *
	 * @return string|null The date, null when there is none.
	 *
	 * @spec openspec/changes/archive/2026-11-24-publication-theme-pages/specs/public-publication/spec.md#requirement-req-thp-002-a-theme-shows-a-timeline-of-what-belongs-to-it
	 */
	public function sortable(?string $value): ?string {
		$value = trim((string)$value);
		if ($value === '') {
			return null;
		}

		return $this->quarterStart(value: $value) ?? $this->monthStart(value: $value) ?? $value;
	}//end sortable()

	/**
	 * The first day of a `YYYY-Qn` quarter, null for any other value.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null
	 */
	private function quarterStart(string $value): ?string {
		if (preg_match('/^(\d{4})-?Q([1-4])$/i', $value, $quarter) !== 1) {
			return null;
		}

		return sprintf('%s-%02d-01', $quarter[1], ((((int)$quarter[2]) - 1) * 3) + 1);
	}//end quarterStart()

	/**
	 * The first day of a `YYYY-MM` month, null for any other value.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null
	 */
	private function monthStart(string $value): ?string {
		if (preg_match('/^\d{4}-\d{2}$/', $value) !== 1) {
			return null;
		}

		return $value . '-01';
	}//end monthStart()

	/**
	 * Order two dates oldest first, with undated last.
	 *
	 * @param string|null $first  The first date.
	 * @param string|null $second The second date.
	 *
	 * @return int The comparison.
	 *
	 * @spec openspec/changes/archive/2026-11-24-publication-theme-pages/specs/public-publication/spec.md#requirement-req-thp-002-a-theme-shows-a-timeline-of-what-belongs-to-it
	 */
	public function compare(?string $first, ?string $second): int {
		if ($first === null || $second === null) {
			return $this->undatedOrder(first: $first, second: $second);
		}

		return $this->datedOrder(first: $first, second: $second);
	}//end compare()

	/**
	 * Order two dates oldest day first, then by the full value.
	 *
	 * @param string $first  The first date.
	 * @param string $second The second date.
	 *
	 * @return int
	 */
	private function datedOrder(string $first, string $second): int {
		$byDay = strcmp(substr($first, 0, 10), substr($second, 0, 10));
		if ($byDay !== 0) {
			return $byDay;
		}

		return strcmp($first, $second);
	}//end datedOrder()

	/**
	 * The order of a pair holding an undated side: 0 when both are undated, 1 when only the first is, else -1.
	 *
	 * @param string|null $first  The first date.
	 * @param string|null $second The second date.
	 *
	 * @return int
	 */
	private function undatedOrder(?string $first, ?string $second): int {
		if ($first === $second) {
			return 0;
		}

		if ($first === null) {
			return 1;
		}

		return -1;
	}//end undatedOrder()
}//end class
