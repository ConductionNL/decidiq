<?php

/**
 * A letter from the board is an agenda item as the merged register ships it.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/documents-as-agenda-items/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for documents-as-agenda-items.
 *
 * @spec openspec/specs/documents-as-agenda-items/spec.md
 */
class DocumentsAsAgendaItemsRegisterTest extends TestCase {

	/**
	 * Scenario: A works council records a letter from the board. A configured
	 * kind named "Brief van de bestuurder" is a valid agenda item type, a letter
	 * of that kind is a valid agenda item, and the council-specific schemas the
	 * letter used to need are retired.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/documents-as-agenda-items/spec.md
	 */
	public function testAWorksCouncilRecordsALetterFromTheBoardAsAnAgendaItem(): void {
		$kind = [
			'name'             => 'Brief van de bestuurder',
			'incomingDocument' => true,
			'active'           => true,
		];
		self::assertSame(expected: [], actual: MergedRegisterSchema::violations(slug: 'agenda-item-type', payload: $kind));

		$letter = [
			'title'       => 'Brief van de bestuurder over de reorganisatie',
			'itemType'    => 'informational',
			'orderNumber' => 1,
			'type'        => '0b1c2d3e-0000-4000-8000-000000000003',
			'typeFields'  => ['sender' => 'Bestuurder', 'category' => 'brief'],
		];
		self::assertSame(expected: [], actual: MergedRegisterSchema::violations(slug: 'agenda-item', payload: $letter));

		foreach (['ingekomen-stuk', 'raadsinformatiebrief', 'technische-vraag'] as $retired) {
			self::assertFalse(
				condition: MergedRegisterSchema::forSlug(slug: $retired)['x-openregister']['active'],
				message: $retired
			);
		}

	}//end testAWorksCouncilRecordsALetterFromTheBoardAsAnAgendaItem()

}//end class
