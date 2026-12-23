<?php

/**
 * The register ships no objects, and every example set seeds into the decidiq
 * register without redeclaring it.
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
 * @spec openspec/specs/seed-profiles/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;

/**
 * Register test for seed-profiles.
 *
 * @spec openspec/specs/seed-profiles/spec.md
 */
class SeedProfilesRegisterTest extends TestCase {

	/**
	 * Decode one JSON file.
	 *
	 * @param string $path The file path.
	 *
	 * @return array<string, mixed>
	 */
	private static function json(string $path): array {
		return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

	}//end json()

	/**
	 * The shipped example-set descriptors.
	 *
	 * @return array<string, array<string, mixed>> Descriptor by file name.
	 */
	private static function profiles(): array {
		$out = [];
		foreach ((array)glob(__DIR__ . '/../../../lib/Settings/profiles/*.json') as $file) {
			$out[basename((string)$file)] = self::json(path: (string)$file);
		}

		return $out;

	}//end profiles()

	/**
	 * Scenario: A fresh install seeds nothing. Neither the base register nor any
	 * fragment, nor the merged descriptor, carries seed data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/seed-profiles/spec.md#requirement-installing-the-app-plants-no-objects
	 */
	public function testTheInstalledRegisterCarriesNoSeedData(): void {
		$root  = __DIR__ . '/../../../lib/Settings/';
		$files = array_merge([$root . 'decidesk_register.json'], (array)glob($root . 'register.d/*.json'));
		self::assertGreaterThan(1, count($files));
		foreach ($files as $file) {
			$doc = self::json(path: (string)$file);
			self::assertArrayNotHasKey('seedData', ($doc['x-openregister'] ?? []), basename((string)$file));
		}

		self::assertArrayNotHasKey('seedData', (SettingsService::shippedRegisterDescriptor()['x-openregister'] ?? []));

	}//end testTheInstalledRegisterCarriesNoSeedData()

	/**
	 * Scenario: Importing a set leaves the register untouched. No descriptor
	 * declares a register, so an import cannot re-point or re-hydrate it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/seed-profiles/spec.md#requirement-an-example-set-never-rewrites-the-register
	 */
	public function testNoExampleSetDeclaresTheRegister(): void {
		self::assertNotSame([], self::profiles());
		foreach (self::profiles() as $file => $profile) {
			self::assertArrayNotHasKey('registers', ($profile['components'] ?? []), $file);
		}

	}//end testNoExampleSetDeclaresTheRegister()

	/**
	 * Scenario: Every seed resolves its own register. Every seeded object names
	 * the decidiq register and the schema it is listed under.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/seed-profiles/spec.md#requirement-an-example-set-never-rewrites-the-register
	 */
	public function testEverySeedNamesTheDecidiqRegisterAndItsSchema(): void {
		$checked = 0;
		foreach (self::profiles() as $file => $profile) {
			foreach ($profile['x-openregister']['seedData']['objects'] as $schema => $objects) {
				foreach ($objects as $object) {
					$where = $file . ' ' . $schema . ' ' . ($object['slug'] ?? '?');
					self::assertSame('decidiq', ($object['@self']['register'] ?? null), $where);
					self::assertSame($schema, ($object['@self']['schema'] ?? null), $where);
					$checked++;
				}
			}
		}

		self::assertGreaterThan(0, $checked);

	}//end testEverySeedNamesTheDecidiqRegisterAndItsSchema()

	/**
	 * Scenario: Seed keys are schema slugs. Every seed block of every example set
	 * is keyed by the slug of a declared schema, never by its PascalCase
	 * component name, which would resolve to no schema and skip the seed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-seed-data/spec.md#requirement-req-seed-001-seed-data-is-declared-where-openregister-reads-it
	 */
	public function testEverySeedBlockIsKeyedByADeclaredSchemaSlug(): void {
		$schemas = (SettingsService::shippedRegisterDescriptor()['components']['schemas'] ?? []);
		$slugs   = array_flip(array_filter(array_column($schemas, 'slug')));
		$wrong   = [];
		$checked = 0;
		foreach (self::profiles() as $file => $profile) {
			foreach (array_keys($profile['x-openregister']['seedData']['objects']) as $key) {
				$checked++;
				if (isset($slugs[$key]) === false || isset($schemas[$key]) === true) {
					$wrong[] = $file . ' ' . $key;
				}
			}
		}

		self::assertGreaterThan(0, $checked);
		self::assertSame([], $wrong, 'seed blocks keyed by something other than a declared schema slug');

	}//end testEverySeedBlockIsKeyedByADeclaredSchemaSlug()
}//end class
