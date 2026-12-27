<?php

/**
 * The association example set carries an association's bodies, meetings and decisions.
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
 * @spec openspec/specs/example-set-cards/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped example set files and checks what loading the association set would plant.
 *
 * @spec openspec/specs/example-set-cards/spec.md
 */
class ExampleSetAssociationContentTest extends TestCase {

	/**
	 * Scenario: An administrator starts an association. The four sets are
	 * shipped for the wizard, and the association set holds bodies, meetings
	 * and decisions to fill the app with.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-set-cards/spec.md
	 */
	public function testTheAssociationSetFillsTheAppWithBodiesMeetingsAndDecisions(): void {
		$dir = dirname(__DIR__, 3) . '/lib/Settings/profiles';
		foreach (['municipality', 'association', 'corporate', 'works-council'] as $set) {
			self::assertFileExists($dir . '/' . $set . '.json', $set);
		}

		$set     = json_decode((string)file_get_contents($dir . '/association.json'), true);
		$objects = $set['x-openregister']['seedData']['objects'];
		foreach (['governance-body', 'meeting', 'decision'] as $schema) {
			self::assertNotEmpty($objects[$schema] ?? [], $schema . ' objects in the association set');
		}
	}//end testTheAssociationSetFillsTheAppWithBodiesMeetingsAndDecisions()
}//end class
