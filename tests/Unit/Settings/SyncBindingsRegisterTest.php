<?php

/**
 * The external-identifier and sync-conflict schemas: declared, read by the
 * secretariat and admins only, writes closed on the object API, and example
 * objects that fit them.
 *
 * @spec openspec/changes/notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-011-a-decidiq-object-records-the-external-record-it-is-bound-to
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-011-a-decidiq-object-records-the-external-record-it-is-bound-to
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
		$files = array_merge([self::SETTINGS . 'decidesk_register.json'], (glob(self::SETTINGS . 'register.d/*.json') ?: []));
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

	public function testBothSchemasAreDeclaredAndListed(): void {
		$listed = [];
		foreach ((glob(self::SETTINGS . 'register.d/*.json') ?: []) as $file) {
			$doc = json_decode((string)file_get_contents($file), true);
			$listed = array_merge($listed, ($doc['components']['registers']['decidiq']['schemas'] ?? []));
		}

		foreach (['external-identifier', 'sync-conflict'] as $slug) {
			$schema = $this->mergedSchema($slug);
			self::assertNotSame([], $schema, $slug . ' exists');
			self::assertContains($slug, $listed);
			self::assertFalse($schema['x-openregister']['hardDelete']);
			self::assertSame(['read' => self::READERS], $schema['authorization'], $slug . ': secretariat and admins read, every write stays closed');
			foreach ($schema['properties'] as $key => $property) {
				self::assertNotSame('', (string)($property['title'] ?? ''), $slug . '.' . $key . ' has a title');
			}
		}
	}//end testBothSchemasAreDeclaredAndListed()

	public function testTheBindingAndTheConflictCarryTheirFields(): void {
		$binding = $this->mergedSchema('external-identifier');
		self::assertSame(['localObjectType', 'localObjectId', 'provider', 'externalId'], $binding['required']);
		self::assertSame(['notubiz', 'ibabs'], $binding['properties']['provider']['enum']);
		foreach (['lastSyncedAt', 'lastModifiedLocal', 'lastModifiedExternal'] as $time) {
			self::assertSame('date-time', $binding['properties'][$time]['format']);
		}

		$conflict = $this->mergedSchema('sync-conflict');
		self::assertSame(['open', 'resolved-local', 'resolved-external', 'resolved-merged'], $conflict['properties']['status']['enum']);
		self::assertSame('open', $conflict['properties']['status']['default']);
		self::assertSame('external-identifier', $conflict['properties']['externalIdentifier']['$ref']);
		foreach (['localValue', 'externalValue', 'localChangedBy', 'externalChangedBy', 'resolvedBy', 'resolvedAt', 'resolution', 'escalatedAt'] as $key) {
			self::assertArrayHasKey($key, $conflict['properties']);
		}
	}//end testTheBindingAndTheConflictCarryTheirFields()

	public function testTheExampleObjectsFitTheSchemas(): void {
		$bindings = $this->seeds('external-identifier');
		$conflicts = $this->seeds('sync-conflict');
		self::assertGreaterThanOrEqual(2, count($bindings));
		self::assertGreaterThanOrEqual(2, count($conflicts));

		$objects = json_decode((string)file_get_contents(self::SETTINGS . 'profiles/municipality.json'), true)['x-openregister']['seedData']['objects'];
		$bindingSlugs = array_column($bindings, 'slug');
		foreach ($bindings as $binding) {
			foreach ($this->mergedSchema('external-identifier')['required'] as $key) {
				self::assertNotSame('', (string)($binding[$key] ?? ''), $binding['slug'] . ' has ' . $key);
			}

			self::assertContains($binding['localObjectId'], array_column($objects[$binding['localObjectType']], 'slug'), $binding['slug'] . ' points at an example object');
		}

		$statuses = [];
		foreach ($conflicts as $conflict) {
			self::assertContains($conflict['externalIdentifier'], $bindingSlugs);
			self::assertMatchesRegularExpression('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $conflict['field']);
			$statuses[] = $conflict['status'];
		}

		self::assertContains('open', $statuses);
		self::assertContains('resolved-local', $statuses);
	}//end testTheExampleObjectsFitTheSchemas()
}//end class
