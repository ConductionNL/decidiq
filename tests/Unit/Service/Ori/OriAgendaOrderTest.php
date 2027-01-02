<?php

/**
 * Tests: an ORI import writes a parent agenda item before its children.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\Ori
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Ori;

use OCA\Decidiq\Service\Ori\OriAgendaOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The order agenda items are written in.
 */
#[CoversClass(OriAgendaOrder::class)]
class OriAgendaOrderTest extends TestCase {
	/**
	 * One agenda item entry.
	 *
	 * @param string      $slug   Its slug.
	 * @param string|null $parent Its parent's slug.
	 *
	 * @return array{record: array<string, mixed>, item: array<string, mixed>}
	 */
	private static function entry(string $slug, ?string $parent): array {
		return ['record' => ['slug' => $slug], 'item' => ['parentItem' => $parent]];
	}//end entry()

	/**
	 * Children listed before their parent move after it; an orphan keeps its place at the end.
	 *
	 * @return void
	 */
	public function testParentsComeFirstAndOrphansLast(): void {
		$items = [
			self::entry(slug: 'child-b', parent: 'child-a'),
			self::entry(slug: 'orphan', parent: 'missing'),
			self::entry(slug: 'child-a', parent: 'root'),
			self::entry(slug: 'root', parent: null),
		];

		$ordered = (new OriAgendaOrder())->parentsFirst(items: $items);

		$this->assertSame(
			expected: ['root', 'child-a', 'child-b', 'orphan'],
			actual: array_map(static fn (array $entry): string => $entry['record']['slug'], $ordered)
		);
	}//end testParentsComeFirstAndOrphansLast()

	/**
	 * No items, no order.
	 *
	 * @return void
	 */
	public function testNoItems(): void {
		$this->assertSame(expected: [], actual: (new OriAgendaOrder())->parentsFirst(items: []));
	}//end testNoItems()
}//end class
