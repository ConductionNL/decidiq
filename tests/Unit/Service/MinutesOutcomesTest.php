<?php

/**
 * Unit tests for MinutesOutcomes.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MinutesOutcomes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An agenda item's voting rounds and decisions, by every link shape.
 */
#[CoversClass(\OCA\Decidiq\Service\MinutesOutcomes::class)]
class MinutesOutcomesTest extends TestCase {

	/**
	 * Records link by flat field, relation map (either key), expanded object or list.
	 *
	 * @return void
	 */
	public function testForItemKeepsLinkedRecords(): void {
		$outcomes = new MinutesOutcomes(
			votingRounds: [
				['id' => 'r-1', 'agendaItem' => 'item-1'],
				['id' => 'r-2', 'relations' => ['agendaItem' => ['id' => 'item-1']]],
				['id' => 'r-3', 'relations' => ['agenda-item' => ['item-1']]],
				['id' => 'r-4', 'agendaItem' => 'item-2'],
				['id' => 'r-5'],
			],
			decisions: [
				['id' => 'd-1', 'relations' => ['agenda-item' => 'item-1']],
				['id' => 'd-2', 'agendaItem' => ['id' => 'item-2']],
			]
		);

		$item = $outcomes->forItem('item-1');

		$this->assertSame(['r-1', 'r-2', 'r-3'], array_column($item->votingRounds(), 'id'));
		$this->assertSame(['d-1'], array_column($item->decisions(), 'id'));
		$this->assertCount(5, $outcomes->votingRounds(), 'The whole set is untouched');
		$this->assertSame([], $outcomes->forItem('item-9')->decisions());
	}//end testForItemKeepsLinkedRecords()

}//end class
