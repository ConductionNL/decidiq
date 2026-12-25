<?php

/**
 * The renamed forward-agenda and delegation schemas, and the two they superseded.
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
 * @spec openspec/specs/the-last-two-dutch-names/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the-last-two-dutch-names.
 *
 * @spec openspec/specs/the-last-two-dutch-names/spec.md
 */
class TheLastTwoDutchNamesRegisterTest extends TestCase {

	/**
	 * Scenario: Existing values stay valid. A planned item carrying one of the
	 * retired enum values for expectedType or ownerType validates, unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/the-last-two-dutch-names/spec.md#requirement-the-forward-agenda-vocabularies-are-configuration
	 */
	public function testExistingValuesStayValid(): void {
		$retired = MergedRegisterSchema::forSlug(slug: 'termijnagenda-item')['properties'];
		$planned = MergedRegisterSchema::forSlug(slug: 'planned-agenda-item');

		foreach (['expectedType', 'ownerType'] as $field) {
			self::assertSame('string', ($planned['properties'][$field]['type'] ?? null), $field);
			self::assertArrayNotHasKey('enum', $planned['properties'][$field], $field . ' is a free string');
			self::assertNotSame([], ($retired[$field]['enum'] ?? []), 'the retired schema still lists the old ' . $field . ' values');
		}

		$required = ($planned['required'] ?? []);
		foreach ($retired['expectedType']['enum'] as $expectedType) {
			foreach ($retired['ownerType']['enum'] as $ownerType) {
				$item = ['expectedType' => $expectedType, 'ownerType' => $ownerType];
				foreach ($required as $field) {
					$item[$field] = ($item[$field] ?? self::filler(schema: $planned['properties'][$field] ?? []));
				}

				self::assertSame([], MergedRegisterSchema::violations(slug: 'planned-agenda-item', payload: $item), $expectedType . ' / ' . $ownerType);
				self::assertSame([$expectedType, $ownerType], [$item['expectedType'], $item['ownerType']]);
			}
		}

	}//end testExistingValuesStayValid()

	/**
	 * Scenario: A company records a delegation. A board delegating spending
	 * authority to a director is an authority delegation with a delegating body
	 * and a delegate, and no property carries a Dutch name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/the-last-two-dutch-names/spec.md#requirement-the-last-two-schemas-are-named-in-plain-words
	 */
	public function testACompanyRecordsADelegationInPlainWords(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'authority-delegation');
		self::assertSame('Authority delegation', $schema['title']);
		self::assertTrue($schema['x-openregister']['active']);

		foreach (['delegatingBody', 'delegateBody', 'delegateRole', 'delegatePerson', 'financialCeiling'] as $property) {
			self::assertArrayHasKey($property, $schema['properties']);
		}

		foreach (['delegans', 'delegansDescription', 'delegatarisBody', 'beperkingen'] as $dutch) {
			self::assertArrayNotHasKey($dutch, $schema['properties'], $dutch . ' is retired');
		}

		$payload = ['delegatingBody' => 'board', 'delegateBody' => 'director', 'financialCeiling' => 50000];
		foreach ($schema['required'] as $required) {
			$payload[$required] = self::filler(schema: $schema['properties'][$required]);
		}

		self::assertSame([], MergedRegisterSchema::violations(slug: 'authority-delegation', payload: $payload));
		self::assertNotSame([], MergedRegisterSchema::violations(slug: 'authority-delegation', payload: $payload + ['delegans' => 'board']));
	}//end testACompanyRecordsADelegationInPlainWords()

	/**
	 * Scenario: The old schemas still hold their rows. Both superseded schemas
	 * stay declared, inactive and without hard delete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/the-last-two-dutch-names/spec.md#requirement-the-superseded-schemas-are-kept-not-deleted
	 */
	public function testTheOldSchemasStillHoldTheirRows(): void {
		foreach (['termijnagenda-item', 'bevoegdheidstoedeling'] as $slug) {
			$schema = MergedRegisterSchema::forSlug(slug: $slug);
			self::assertNotSame([], $schema, $slug . ' is still declared');
			self::assertFalse($schema['x-openregister']['active'], $slug . ' is inactive');
			self::assertFalse($schema['x-openregister']['hardDelete'], $slug . ' keeps its rows');
		}

	}//end testTheOldSchemasStillHoldTheirRows()

	/**
	 * A value that fits a required property's declared type.
	 *
	 * @param array<string,mixed> $schema The property schema.
	 *
	 * @return mixed
	 */
	private static function filler(array $schema): mixed {
		if (isset($schema['enum']) === true) {
			return $schema['enum'][0];
		}

		return match ($schema['type'] ?? 'string') {
			'integer' => 1,
			'number' => 1.0,
			'boolean' => true,
			'array' => [],
			'object' => [],
			default => 'x',
		};

	}//end filler()

}//end class
