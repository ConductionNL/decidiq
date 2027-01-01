<?php

/**
 * Tests for AgendaItemLinkLines: an agenda item's links as markdown lines for members' documents.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaItemLinkLines;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
 */
class AgendaItemLinkLinesTest extends TestCase {
	/**
	 * Each link gives one line with its label and its address on the instance, in declared order.
	 *
	 * @return void
	 */
	public function testEachLinkIsALineWithLabelAndAddress(): void {
		$item = ['links' => [
			['label' => 'Incidents', 'path' => '/apps/dashboard/#/incidents'],
			['label' => 'Hours', 'path' => '/apps/deck/board/7'],
		]];

		self::assertSame(
			expected: [
				'- Link: Incidents <https://cloud.example.test/apps/dashboard/#/incidents>',
				'- Link: Hours <https://cloud.example.test/apps/deck/board/7>',
			],
			actual: (new AgendaItemLinkLines())->lines(item: $item, base: 'https://cloud.example.test/', prefix: '- Link: ')
		);
	}//end testEachLinkIsALineWithLabelAndAddress()

	/**
	 * A link without a label shows its address as the label.
	 *
	 * @return void
	 */
	public function testALinkWithoutALabelShowsItsAddress(): void {
		self::assertSame(
			expected: ['    - Link: https://c.test/apps/files/ <https://c.test/apps/files/>'],
			actual: (new AgendaItemLinkLines())->lines(
				item: ['links' => [['label' => '  ', 'path' => '/apps/files/']]],
				base: 'https://c.test',
				prefix: '    - Link: '
			)
		);
	}//end testALinkWithoutALabelShowsItsAddress()

	/**
	 * A link whose path is not a place on this instance, or that is not a link at all, is left out.
	 *
	 * @return void
	 */
	public function testALinkWithoutAnInstancePathIsLeftOut(): void {
		$item = ['links' => [
			['label' => 'Elsewhere', 'path' => 'https://elsewhere.test/'],
			['label' => 'No path'],
			'not a link',
		]];

		self::assertSame(expected: [], actual: (new AgendaItemLinkLines())->lines(item: $item, base: 'https://c.test', prefix: '- '));
		self::assertSame(expected: [], actual: (new AgendaItemLinkLines())->lines(item: [], base: 'https://c.test', prefix: '- '));
	}//end testALinkWithoutAnInstancePathIsLeftOut()
}//end class
