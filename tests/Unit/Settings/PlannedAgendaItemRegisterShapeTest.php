<?php

/**
 * The planned agenda item schema as the merged register ships it.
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
 * @spec openspec/specs/termijnagenda-register/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for termijnagenda-register (REQ-LTA-001).
 *
 * The spec names the fields in Dutch; the register carries the English names:
 * onderwerp = subject, toelichting = notes, verschuifHistorie = shiftHistory.
 *
 * @spec openspec/specs/termijnagenda-register/spec.md
 */
class PlannedAgendaItemRegisterShapeTest extends TestCase {

	/**
	 * The merged planned agenda item schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(): array {
		$schema = MergedRegisterSchema::forSlug(slug: 'planned-agenda-item');
		self::assertNotSame([], $schema, 'planned-agenda-item is declared');
		return $schema;

	}//end schema()

	/**
	 * Scenario "Griffier plans an expected raadsvoorstel": an item without
	 * subject, governance body, period or expected type is refused, so those
	 * four, the owner type and the lifecycle are required.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnagenda-register/spec.md#requirement-req-lta-001-termijnagendaitem-schema-on-openregister
	 */
	public function testAnItemWithoutTheFourCoreFieldsIsRefused(): void {
		$required = self::schema()['required'];

		foreach (['subject', 'governanceBody', 'plannedPeriod', 'expectedType', 'ownerType', 'lifecycle'] as $field) {
			self::assertContains($field, $required);
		}

	}//end testAnItemWithoutTheFourCoreFieldsIsRefused()

	/**
	 * Scenario "Griffier plans an expected raadsvoorstel": the expected type and
	 * the owner type are required strings that the register no longer limits to a
	 * list (the kinds the spec lists stay valid values), and a quarter such as
	 * 2026-Q4 is a valid period.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnagenda-register/spec.md#requirement-req-lta-001-termijnagendaitem-schema-on-openregister
	 */
	public function testTheExpectedTypeAndOwnerTypeAreRequiredFreeText(): void {
		$properties = self::schema()['properties'];

		foreach (['expectedType', 'ownerType'] as $field) {
			self::assertSame('string', $properties[$field]['type']);
			self::assertArrayNotHasKey('enum', $properties[$field]);
			self::assertContains($field, self::schema()['required']);
		}

		self::assertSame(1, preg_match('/' . $properties['plannedPeriod']['pattern'] . '/', '2026-Q4'));

	}//end testTheExpectedTypeAndOwnerTypeAreRequiredFreeText()

	/**
	 * Scenario "Portefeuillehouder owner requires a person reference": the owner
	 * is a Person reference that stays empty for the other owner types, and every
	 * property carries a title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnagenda-register/spec.md#requirement-req-lta-001-termijnagendaitem-schema-on-openregister
	 */
	public function testTheOwnerIsAnOptionalPersonReferenceAndEveryPropertyHasATitle(): void {
		$properties = self::schema()['properties'];

		self::assertSame('Person', $properties['owner']['$ref']);
		self::assertTrue($properties['owner']['nullable']);
		self::assertNotContains('owner', self::schema()['required']);

		$untitled = array_keys(array_filter($properties, static fn (array $property): bool => isset($property['title']) === false));
		self::assertSame([], $untitled);

	}//end testTheOwnerIsAnOptionalPersonReferenceAndEveryPropertyHasATitle()

}//end class
