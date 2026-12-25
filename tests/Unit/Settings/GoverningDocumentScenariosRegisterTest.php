<?php

/**
 * Governing-document scenarios as the merged register ships them.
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
 * @spec openspec/specs/governing-documents-register/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for governing-documents-register.
 *
 * @spec openspec/specs/governing-documents-register/spec.md
 */
class GoverningDocumentScenariosRegisterTest extends TestCase {

	private const BODY = '0b1c2d3e-0000-4000-8000-000000000011';

	private const DOCUMENT = '0b1c2d3e-0000-4000-8000-000000000012';

	private const DECISION = '0b1c2d3e-0000-4000-8000-000000000013';

	/**
	 * Whether a schema's lifecycle declares a move.
	 *
	 * @param string $slug The schema slug.
	 * @param string $from Source state.
	 * @param string $to   Target state.
	 *
	 * @return bool True when declared.
	 */
	private static function declared(string $slug, string $from, string $to): bool {
		$transitions = MergedRegisterSchema::forSlug(slug: $slug)['x-openregister-lifecycle']['transitions'];
		foreach ($transitions as $edge) {
			if ($edge['from'] === $from && $edge['to'] === $to) {
				return true;
			}
		}

		return false;

	}//end declared()

	/**
	 * Scenario: Create the reglement van orde of a gemeenteraad. The rules of
	 * procedure of a council fit the schema, start in force, and reference the
	 * council as a governance body by UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governing-documents-register/spec.md#requirement-req-gdr-001-governingdocument-schema
	 */
	public function testTheRulesOfProcedureOfACouncilFitAndStartInForce(): void {
		$rules = [
			'type'          => 'rules-of-procedure',
			'citationTitle' => 'Reglement van orde gemeenteraad Amsterdam',
			'governingBody' => self::BODY,
			'status'        => 'in-force',
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governing-document', payload: $rules));

		$schema = MergedRegisterSchema::forSlug(slug: 'governing-document');
		self::assertSame('in-force', $schema['x-openregister-lifecycle']['initial']);
		self::assertSame(['uuid', 'governance-body'], [$schema['properties']['governingBody']['format'], $schema['properties']['governingBody']['$ref']]);

	}//end testTheRulesOfProcedureOfACouncilFitAndStartInForce()

	/**
	 * Scenario: Undeclared lifecycle transition rejected. A lapsed document is
	 * terminal and has no edge back to in force.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governing-documents-register/spec.md#requirement-req-gdr-001-governingdocument-schema
	 */
	public function testALapsedDocumentCannotComeBackIntoForce(): void {
		$lifecycle = MergedRegisterSchema::forSlug(slug: 'governing-document')['x-openregister-lifecycle'];
		self::assertContains('lapsed', $lifecycle['terminal']);
		self::assertFalse(self::declared(slug: 'governing-document', from: 'lapsed', to: 'in-force'));
		self::assertTrue(self::declared(slug: 'governing-document', from: 'in-force', to: 'lapsed'));

	}//end testALapsedDocumentCannotComeBackIntoForce()

	/**
	 * Scenario: Create a statutenwijziging version from an enacted decision.
	 * Version 2 with its enacting decision, effective date and deed metadata fits,
	 * starts as a draft, and references the document and the decision by UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governing-documents-register/spec.md#requirement-req-gdr-002-governingdocumentversie-traced-to-its-enacting-decision
	 */
	public function testAnAmendmentVersionFromAnEnactedDecisionFitsAsADraft(): void {
		$version = [
			'document'      => self::DOCUMENT,
			'versionNumber' => 2,
			'determinedBy'  => self::DECISION,
			'effectiveDate' => '2022-01-01',
			'deedDate'      => '2021-12-15',
			'notary'        => 'mr. A. de Wit',
			'status'        => 'draft',
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governing-document-versie', payload: $version));

		$schema = MergedRegisterSchema::forSlug(slug: 'governing-document-versie');
		self::assertSame('draft', $schema['x-openregister-lifecycle']['initial']);
		self::assertSame(['uuid', 'governing-document'], [$schema['properties']['document']['format'], $schema['properties']['document']['$ref']]);
		self::assertSame(['uuid', 'Decision'], [$schema['properties']['determinedBy']['format'], $schema['properties']['determinedBy']['$ref']]);

	}//end testAnAmendmentVersionFromAnEnactedDecisionFitsAsADraft()
}//end class
