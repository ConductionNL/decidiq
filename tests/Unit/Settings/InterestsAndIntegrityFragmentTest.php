<?php

/**
 * The interests-and-integrity schemas arrive as an additive register fragment.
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
 * @spec openspec/specs/interests-and-integrity/spec.md#requirement-req-int-001-nevenfunctie-schema-on-openregister
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Fragment 62 declares the Nevenfunctie, Geschenk and Integriteitsbeleid
 * schemas and nothing that the base register already declares.
 *
 * @spec openspec/specs/interests-and-integrity/spec.md#requirement-req-int-001-nevenfunctie-schema-on-openregister
 */
class InterestsAndIntegrityFragmentTest extends TestCase {

	/**
	 * The fragment that brings the integrity schemas.
	 */
	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/62-interests-and-integrity.json';

	/**
	 * The base register the fragment is merged into.
	 */
	private const BASE = __DIR__ . '/../../../lib/Settings/decidesk_register.json';

	/**
	 * Scenario: Register fragment is additive. The three schemas come from
	 * fragment 62, and the base register declares none of them, by name or
	 * by slug, so loading the fragment modifies no existing schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/interests-and-integrity/spec.md#requirement-req-int-001-nevenfunctie-schema-on-openregister
	 */
	public function testTheFragmentAddsTheThreeSchemasAndTouchesNoBaseSchema(): void {
		$fragment = self::schemasOf(path: self::FRAGMENT);
		$base     = self::schemasOf(path: self::BASE);

		self::assertSame(expected: ['Nevenfunctie', 'Geschenk', 'Integriteitsbeleid'], actual: array_keys($fragment));

		$baseSlugs = array_map(static fn (array $schema): string => (string)($schema['slug'] ?? ''), $base);
		foreach ($fragment as $name => $schema) {
			self::assertArrayNotHasKey(key: $name, array: $base, message: $name . ' is already in the base register');
			self::assertNotContains(needle: (string)$schema['slug'], haystack: $baseSlugs, message: $name . ' slug is already in the base register');
			self::assertNotSame(expected: [], actual: ($schema['properties'] ?? []), message: $name . ' declares no properties');
		}

	}//end testTheFragmentAddsTheThreeSchemasAndTouchesNoBaseSchema()

	/**
	 * The schemas of a register file, by name.
	 *
	 * @param string $path The register file.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemasOf(string $path): array {
		$register = json_decode((string)file_get_contents($path), true);
		self::assertIsArray(actual: $register, message: $path . ' is not JSON');

		return $register['components']['schemas'];

	}//end schemasOf()
}//end class
