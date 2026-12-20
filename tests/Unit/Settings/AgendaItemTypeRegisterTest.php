<?php

/**
 * Register test: an agenda item's type is one of the declared kinds.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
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

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The merged agenda-item schema refuses an item type it does not declare.
 *
 * @spec openspec/specs/meeting-agenda/spec.md
 */
class AgendaItemTypeRegisterTest extends TestCase {

	/**
	 * Scenario REQ-MTA-006-S2: an agenda item with itemType "voting" is
	 * refused by the schema validation, while a declared type passes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-agenda/spec.md
	 */
	public function testAnUndeclaredItemTypeIsRefused(): void {
		$item = ['title' => 'Bestemmingsplan Westzone', 'orderNumber' => 3, 'itemType' => 'decision'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'agenda-item', payload: $item));

		$item['itemType'] = 'voting';
		self::assertSame(
			['itemType is not one of the enum values'],
			MergedRegisterSchema::violations(slug: 'agenda-item', payload: $item)
		);

	}//end testAnUndeclaredItemTypeIsRefused()

}//end class
