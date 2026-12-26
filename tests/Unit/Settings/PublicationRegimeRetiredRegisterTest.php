<?php

/**
 * The national publication mappings are retired from the register but stay readable, and no example set plants them.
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
 * @spec openspec/specs/hand-woo-diwoo-to-integriq/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the hand-over of the Woo and Diwoo mappings.
 *
 * @spec openspec/specs/hand-woo-diwoo-to-integriq/spec.md
 */
class PublicationRegimeRetiredRegisterTest extends TestCase {

	private const RETIRED = ['woo-categorie-mapping', 'woo-bestuursorgaan', 'regeling-export-package'];

	/**
	 * Scenario: An instance keeps its configuration. The three schemas stay in
	 * the merged register under their original slugs, inactive and never
	 * hard-deleted, so existing rows remain readable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hand-woo-diwoo-to-integriq/spec.md
	 */
	public function testTheRetiredSchemasStayReadableUnderTheirOriginalSlugs(): void {
		foreach (self::RETIRED as $slug) {
			$schema = MergedRegisterSchema::forSlug(slug: $slug);

			self::assertNotSame([], $schema, $slug . ' is still declared');
			self::assertFalse($schema['x-openregister']['active'], $slug . ' is inactive');
			self::assertFalse($schema['x-openregister']['hardDelete'], $slug . ' is never hard-deleted');
		}
	}//end testTheRetiredSchemasStayReadableUnderTheirOriginalSlugs()

	/**
	 * Scenario: A fresh install plants none. No example set carries an object
	 * for any of the retired publication schemas.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hand-woo-diwoo-to-integriq/spec.md
	 */
	public function testNoExampleSetSeedsAPublicationMapping(): void {
		$files = (glob(dirname(__DIR__, 3) . '/lib/Settings/profiles/*.json') ?: []);
		self::assertNotEmpty($files);

		foreach ($files as $file) {
			$set     = json_decode((string)file_get_contents($file), true);
			$objects = (array)($set['x-openregister']['seedData']['objects'] ?? []);
			foreach (self::RETIRED as $slug) {
				self::assertArrayNotHasKey($slug, $objects, basename($file) . ' seeds ' . $slug);
			}
		}
	}//end testNoExampleSetSeedsAPublicationMapping()
}//end class
