<?php

/**
 * A vocabulary freed by a plain-words rename still accepts every value the
 * retired enum held, so migrated rows validate unchanged.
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
 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md#requirement-the-intake-and-departure-vocabularies-are-configuration
 * @spec openspec/specs/confidentiality-in-plain-words/spec.md#requirement-the-ground-category-is-configuration
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "Existing values stay valid", for every freed vocabulary.
 *
 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
 */
class PlainWordsVocabulariesRegisterTest extends TestCase {

	/**
	 * The freed fields: new schema slug, field, retired schema slug.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function freed(): array {
		return [
			'onboarding trigger'   => ['member-onboarding', 'trigger', 'onboarding-traject'],
			'offboarding trigger'  => ['member-offboarding', 'trigger', 'offboarding-traject'],
			'offboarding reason'   => ['member-offboarding', 'endReason', 'offboarding-traject'],
			'confidentiality ground category' => ['confidentiality-ground', 'category', 'geheimhouding-grond'],
		];

	}//end freed()

	/**
	 * A value that fits a property's declared type.
	 *
	 * @param array<string,mixed> $property The property schema.
	 *
	 * @return mixed
	 */
	private static function filler(array $property): mixed {
		if (isset($property['enum']) === true) {
			return $property['enum'][0];
		}

		return match ($property['type'] ?? 'string') {
			'integer' => 1,
			'number' => 1.0,
			'boolean' => true,
			'array' => [],
			'object' => [],
			default => 'x',
		};

	}//end filler()

	/**
	 * Scenario: Existing values stay valid. The field is a free string on the new
	 * schema, and every value the retired enum listed validates there unchanged.
	 *
	 * @param string $slug    The renamed schema.
	 * @param string $field   The freed field.
	 * @param string $retired The retired schema.
	 *
	 * @return void
	 */
	#[DataProvider('freed')]
	public function testEveryRetiredValueStillValidates(string $slug, string $field, string $retired): void {
		$schema = MergedRegisterSchema::forSlug(slug: $slug);
		self::assertSame('string', $schema['properties'][$field]['type']);
		self::assertArrayNotHasKey('enum', $schema['properties'][$field], $field . ' is a free string');

		$values = (MergedRegisterSchema::forSlug(slug: $retired)['properties'][$field]['enum'] ?? []);
		self::assertNotSame([], $values, 'the retired schema still lists the old values');

		foreach ($values as $value) {
			$row = [$field => $value];
			foreach (($schema['required'] ?? []) as $required) {
				$row[$required] = ($row[$required] ?? self::filler(property: ($schema['properties'][$required] ?? [])));
			}

			self::assertSame([], MergedRegisterSchema::violations(slug: $slug, payload: $row), $value);
			self::assertSame($value, $row[$field]);
		}

	}//end testEveryRetiredValueStillValidates()
}//end class
