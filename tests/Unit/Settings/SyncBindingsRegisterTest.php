<?php

/**
 * The external-identifier and sync-conflict schemas: declared, read by the
 * secretariat and admins only, writes closed on the object API, and example
 * objects that fit them.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-011-a-decidiq-object-records-the-external-record-it-is-bound-to
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-011-a-decidiq-object-records-the-external-record-it-is-bound-to
 */
class SyncBindingsRegisterTest extends TestCase {

	private const SETTINGS = __DIR__ . '/../../../lib/Settings/';

	private const READERS = ['decidiq-secretariat', 'decidiq-administrators', 'decidesk-administrators'];

	/**
	 * The schema with this slug, merged over every register file.
	 *
	 * @param string $slug The schema slug
	 *
	 * @return array<string, mixed>
	 */
	private function mergedSchema(string $slug): array {
		$files = array_merge([self::SETTINGS . 'decidesk_register.json'], $this->fragments());
		$schema = [];
		foreach ($files as $file) {
			$doc = json_decode((string)file_get_contents($file), true);
			foreach (($doc['components']['schemas'] ?? []) as $name => $fragment) {
				if (($fragment['slug'] ?? $name) === $slug) {
					$schema = array_replace_recursive($schema, $fragment);
				}
			}
		}

		return $schema;
	}//end mergedSchema()

	/**
	 * The register.d fragment files.
	 *
	 * @return array<int, string>
	 */
	private function fragments(): array {
		$files = glob(self::SETTINGS . 'register.d/*.json');
		if ($files === false) {
			return [];
		}

		return $files;
	}//end fragments()

	/**
	 * The municipality example set's objects of a schema.
	 *
	 * @param string $slug The schema slug
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seeds(string $slug): array {
		$doc = json_decode((string)file_get_contents(self::SETTINGS . 'profiles/municipality.json'), true);
		return ($doc['x-openregister']['seedData']['objects'][$slug] ?? []);
	}//end seeds()

	/**
	 * Both schemas are declared and listed.
	 *
	 * @return void
	 */
	public function testBothSchemasAreDeclaredAndListed(): void {
		$listed = [];
		foreach ($this->fragments() as $file) {
			$doc = json_decode((string)file_get_contents($file), true);
			$listed = array_merge($listed, ($doc['components']['registers']['decidiq']['schemas'] ?? []));
		}

		foreach (['external-identifier', 'sync-conflict'] as $slug) {
			$schema = $this->mergedSchema(slug: $slug);
			self::assertNotSame(expected: [], actual: $schema, message: $slug . ' exists');
			self::assertContains(needle: $slug, haystack: $listed);
			self::assertFalse(condition: $schema['x-openregister']['hardDelete']);
			self::assertSame(
				expected: ['read' => self::READERS],
				actual: $schema['authorization'],
				message: $slug . ': secretariat and admins read, every write stays closed'
			);
			foreach ($schema['properties'] as $key => $property) {
				self::assertNotSame(expected: '', actual: (string)($property['title'] ?? ''), message: $slug . '.' . $key . ' has a title');
			}
		}
	}//end testBothSchemasAreDeclaredAndListed()

	/**
	 * The binding and the conflict carry their fields.
	 *
	 * @return void
	 */
	public function testTheBindingAndTheConflictCarryTheirFields(): void {
		$binding = $this->mergedSchema(slug: 'external-identifier');
		self::assertSame(expected: ['localObjectType', 'localObjectId', 'provider', 'externalId'], actual: $binding['required']);
		self::assertSame(expected: ['notubiz', 'ibabs'], actual: $binding['properties']['provider']['enum']);
		foreach (['lastSyncedAt', 'lastModifiedLocal', 'lastModifiedExternal'] as $time) {
			self::assertSame(expected: 'date-time', actual: $binding['properties'][$time]['format']);
		}

		$conflict = $this->mergedSchema(slug: 'sync-conflict');
		self::assertSame(expected: ['open', 'resolved-local', 'resolved-external', 'resolved-merged'], actual: $conflict['properties']['status']['enum']);
		self::assertSame(expected: 'open', actual: $conflict['properties']['status']['default']);
		self::assertSame(expected: 'external-identifier', actual: $conflict['properties']['externalIdentifier']['$ref']);
		foreach (['localValue', 'externalValue', 'localChangedBy', 'externalChangedBy', 'resolvedBy', 'resolvedAt', 'resolution', 'escalatedAt'] as $key) {
			self::assertArrayHasKey(key: $key, array: $conflict['properties']);
		}
	}//end testTheBindingAndTheConflictCarryTheirFields()

	/**
	 * The example objects fit the schemas.
	 *
	 * @return void
	 */
	public function testTheExampleObjectsFitTheSchemas(): void {
		$bindings = $this->seeds(slug: 'external-identifier');
		$conflicts = $this->seeds(slug: 'sync-conflict');
		self::assertGreaterThanOrEqual(expected: 2, actual: count($bindings));
		self::assertGreaterThanOrEqual(expected: 2, actual: count($conflicts));

		$objects = json_decode((string)file_get_contents(self::SETTINGS . 'profiles/municipality.json'), true)['x-openregister']['seedData']['objects'];
		$bindingSlugs = array_column($bindings, 'slug');
		foreach ($bindings as $binding) {
			foreach ($this->mergedSchema(slug: 'external-identifier')['required'] as $key) {
				self::assertNotSame(expected: '', actual: (string)($binding[$key] ?? ''), message: $binding['slug'] . ' has ' . $key);
			}

			$slugs = array_column($objects[$binding['localObjectType']], 'slug');
			self::assertContains(needle: $binding['localObjectId'], haystack: $slugs, message: $binding['slug'] . ' points at an example object');
		}

		$statuses = [];
		foreach ($conflicts as $conflict) {
			self::assertContains(needle: $conflict['externalIdentifier'], haystack: $bindingSlugs);
			self::assertMatchesRegularExpression(pattern: '/^[A-Za-z][A-Za-z0-9_]{0,63}$/', string: $conflict['field']);
			$statuses[] = $conflict['status'];
		}

		self::assertContains(needle: 'open', haystack: $statuses);
		self::assertContains(needle: 'resolved-local', haystack: $statuses);
	}//end testTheExampleObjectsFitTheSchemas()
}//end class
