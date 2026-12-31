<?php

/**
 * The planning cycle and a position's term as the merged register ships them.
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
 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md
 * @spec openspec/specs/retire-the-unbuilt-rooster/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for planning-cycle-in-plain-words and retire-the-unbuilt-rooster.
 *
 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md
 */
class PlainWordsCycleAndTermRegisterTest extends TestCase {

	/**
	 * The retired Dutch-named slugs the plain-words schemas replaced.
	 */
	private const RETIRED_SLUGS = ['pc-cyclus', 'cyclus-template', 'cyclus-stap', 'termijn-regeling', 'rooster-van-aftreden', 'rooster-regel'];

	/**
	 * Every schema slug a schema's properties reference.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<int, string> The referenced slugs.
	 */
	private static function references(string $slug): array {
		$refs = [];
		foreach ((MergedRegisterSchema::forSlug(slug: $slug)['properties'] ?? []) as $property) {
			if (is_array($property) === true && isset($property['$ref']) === true) {
				$refs[] = (string)$property['$ref'];
			}
		}

		return $refs;

	}//end references()

	/**
	 * Scenario: A company runs its annual cycle. The cycle, its template and
	 * its steps are plain-words schemas that point at each other, and none of
	 * them references a retired Dutch-named schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md
	 */
	public function testTheAnnualCycleUsesOnlyPlainWordsSchemas(): void {
		$cycle = MergedRegisterSchema::forSlug(slug: 'planning-cycle');
		$step  = MergedRegisterSchema::forSlug(slug: 'planning-cycle-step');

		self::assertSame(expected: 'planning-cycle-template', actual: $cycle['properties']['template']['$ref']);
		self::assertSame(expected: 'planning-cycle', actual: $step['properties']['cycle']['$ref']);
		self::assertArrayNotHasKey(key: 'cyclus', array: $step['properties']);

		foreach (['planning-cycle', 'planning-cycle-template', 'planning-cycle-step'] as $slug) {
			self::assertNotSame(expected: [], actual: MergedRegisterSchema::forSlug(slug: $slug), message: $slug . ' is shipped');
			self::assertSame(expected: [], actual: array_intersect(self::references(slug: $slug), self::RETIRED_SLUGS), message: $slug);
		}

	}//end testTheAnnualCycleUsesOnlyPlainWordsSchemas()

	/**
	 * Scenario: A body records how long its chair serves. The term length and
	 * the maximum live on the position type, and neither the position type nor
	 * a position hold points at a separate term rule.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retire-the-unbuilt-rooster/spec.md
	 */
	public function testTheTermLengthIsRecordedOnThePosition(): void {
		$properties = MergedRegisterSchema::forSlug(slug: 'position-type')['properties'];

		self::assertSame(expected: 'integer', actual: $properties['termDurationMonths']['type']);
		self::assertSame(expected: 'integer', actual: $properties['maxConsecutiveTerms']['type']);
		self::assertSame(expected: [], actual: MergedRegisterSchema::violations(
			slug: 'position-type',
			payload: [
				'name'               => 'Chair',
				'governanceBody'     => '0b1c2d3e-0000-4000-8000-000000000003',
				'termDurationMonths' => 48,
			]
		));
		foreach (['position-type', 'position-hold'] as $slug) {
			self::assertNotContains(needle: 'termijn-regeling', haystack: self::references(slug: $slug), message: $slug);
		}

	}//end testTheTermLengthIsRecordedOnThePosition()

}//end class
