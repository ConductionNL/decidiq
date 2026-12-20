<?php

/**
 * Every renamed or folded schema stays declared, inactive and without hard
 * delete, so its rows persist and a rollback finds its data.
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
 * @spec openspec/specs/questions-as-agenda-items/spec.md#requirement-the-superseded-schemas-are-kept-not-deleted
 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md#requirement-the-superseded-schemas-are-kept-not-deleted
 * @spec openspec/specs/integrity-disclosures-in-plain-words/spec.md#requirement-the-superseded-schemas-are-kept-not-deleted
 * @spec openspec/specs/fold-regulations-into-governing-documents/spec.md#requirement-the-superseded-schemas-are-kept-not-deleted
 * @spec openspec/specs/documents-as-agenda-items/spec.md#requirement-the-superseded-schemas-are-kept-not-deleted
 * @spec openspec/specs/confidentiality-in-plain-words/spec.md#requirement-the-superseded-schemas-are-kept-not-deleted
 * @spec openspec/specs/commitment-in-plain-words/spec.md#requirement-the-superseded-schema-is-kept-not-deleted
 * @spec openspec/specs/generic-body-configuration/spec.md#requirement-the-superseded-schema-is-kept-not-deleted
 * @spec openspec/specs/retire-the-unbuilt-rooster/spec.md
 * @spec openspec/specs/retire-vve-template-surfaces/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Service\SettingsService;
use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "The old schema(s) still hold(s) their rows", for every rename and fold.
 *
 * @spec openspec/specs/questions-as-agenda-items/spec.md
 */
class SupersededSchemasKeptRegisterTest extends TestCase {

	/**
	 * The superseded schemas per change, as their specs name them.
	 *
	 * @return array<string, array{0: list<string>}>
	 */
	public static function superseded(): array {
		return [
			'questions-as-agenda-items'                => [['MondelingeVraag', 'Interpellatieverzoek', 'VragenuurConfiguratie']],
			'planning-cycle-in-plain-words'            => [['PCCyclus', 'CyclusTemplate', 'CyclusStap']],
			'integrity-disclosures-in-plain-words'     => [['Nevenfunctie', 'Geschenk', 'Integriteitsbeleid']],
			'fold-regulations-into-governing-documents' => [['Regeling', 'RegelingVersie']],
			'documents-as-agenda-items'                => [['IngekomenStuk', 'Raadsinformatiebrief', 'TechnischeVraag']],
			'confidentiality-in-plain-words'           => [['Geheimhouding', 'GeheimhoudingGrond']],
			'commitment-in-plain-words'                => [['Toezegging']],
			'generic-body-configuration'               => [['VveConfiguration']],
		];

	}//end superseded()

	/**
	 * Scenario: The old schema(s) still hold(s) their rows. Each superseded schema
	 * is still declared with its slug and properties, inactive, and never hard
	 * deletes, so every source row stays readable under it.
	 *
	 * @param list<string> $keys The superseded schema component names.
	 *
	 * @return void
	 */
	#[DataProvider('superseded')]
	public function testTheSupersededSchemasStillHoldTheirRows(array $keys): void {
		$schemas = (SettingsService::shippedRegisterDescriptor()['components']['schemas'] ?? []);
		foreach ($keys as $key) {
			self::assertArrayHasKey($key, $schemas, $key . ' is still declared');
			$schema = $schemas[$key];
			self::assertNotSame('', (string)($schema['slug'] ?? ''), $key . ' keeps its slug');
			self::assertNotSame([], ($schema['properties'] ?? []), $key . ' keeps its properties');
			self::assertFalse($schema['x-openregister']['active'], $key . ' is inactive');
			self::assertFalse($schema['x-openregister']['hardDelete'], $key . ' keeps its rows');
		}

	}//end testTheSupersededSchemasStillHoldTheirRows()

	/**
	 * The retired schemas per change, by slug.
	 *
	 * @return array<string, array{0: list<string>}>
	 */
	public static function retiredSlugs(): array {
		return [
			'retire-the-unbuilt-rooster'   => [['rooster-van-aftreden', 'rooster-regel']],
			'retire-vve-template-surfaces' => [['vve-decision-template', 'modelreglement-preset']],
		];

	}//end retiredSlugs()

	/**
	 * Scenarios "The old rows remain readable" and "Superseded data survives":
	 * the retired schemas stay declared by slug, inactive and never hard-deleted,
	 * so their rows stay readable after their pages are removed.
	 *
	 * @param list<string> $slugs The retired schema slugs.
	 *
	 * @return void
	 */
	#[DataProvider('retiredSlugs')]
	public function testTheRetiredSlugsStillHoldTheirRows(array $slugs): void {
		foreach ($slugs as $slug) {
			$schema = MergedRegisterSchema::forSlug(slug: $slug);
			self::assertNotSame([], $schema, $slug . ' is still declared');
			self::assertNotSame([], ($schema['properties'] ?? []), $slug . ' keeps its properties');
			self::assertFalse($schema['x-openregister']['active'], $slug . ' is inactive');
			self::assertFalse($schema['x-openregister']['hardDelete'], $slug . ' keeps its rows');
		}

	}//end testTheRetiredSlugsStillHoldTheirRows()
}//end class
