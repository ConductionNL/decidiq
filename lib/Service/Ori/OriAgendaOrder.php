<?php

/**
 * The order an ORI import writes agenda items in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Decidiq\Service\Ori
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service\Ori;

/**
 * Orders agenda items so each parent is written before its children. Pure.
 *
 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
 */
final class OriAgendaOrder {
	/**
	 * Agenda items ordered so a parent comes before its children; an item whose
	 * parent never appears keeps its place at the end.
	 *
	 * @param array<int, array{record: array<string, mixed>, item: array<string, mixed>}> $items The items.
	 *
	 * @return array<int, array{record: array<string, mixed>, item: array<string, mixed>}>
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
	 */
	public function parentsFirst(array $items): array {
		$ordered = [];
		$placed = [];
		$pending = $items;
		do {
			$progress = false;
			foreach ($pending as $index => $entry) {
				$parent = $entry['item']['parentItem'];
				if ($parent === null || isset($placed[$parent]) === true) {
					$ordered[] = $entry;
					$placed[$entry['record']['slug']] = true;
					unset($pending[$index]);
					$progress = true;
				}
			}
		} while ($progress === true && $pending !== []);

		return array_merge($ordered, array_values($pending));
	}//end parentsFirst()
}//end class
