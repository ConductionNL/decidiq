<?php

/**
 * The fold of regulations into governing documents, as the merged register ships it.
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
 * @spec openspec/specs/fold-regulations-into-governing-documents/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for fold-regulations-into-governing-documents.
 *
 * @spec openspec/specs/fold-regulations-into-governing-documents/spec.md
 */
class FoldRegulationsRegisterTest extends TestCase {

	/**
	 * A governing document of the given kind and status.
	 *
	 * @param string $type The kind.
	 * @param string $status The status.
	 *
	 * @return array<string, mixed>
	 */
	private static function document(string $type, string $status): array {
		return [
			'type' => $type,
			'citationTitle' => 'Reglement',
			'governingBody' => 'body-rvb',
			'status' => $status,
		];
	}//end document()

	/**
	 * Scenario: A company records a by-law. A by-law fits governing-document, and
	 * the council-specific regeling schemas are retired (inactive).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/fold-regulations-into-governing-documents/spec.md
	 */
	public function testACompanyRecordsABylawAsAGoverningDocument(): void {
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governing-document', payload: self::document('by-law', 'in-force')));

		foreach (['regeling', 'regeling-versie'] as $retired) {
			self::assertFalse(MergedRegisterSchema::forSlug(slug: $retired)['x-openregister']['active'], $retired . ' is retired');
		}
	}//end testACompanyRecordsABylawAsAGoverningDocument()

	/**
	 * Scenario: The external identifier is generic. The register's identifier is
	 * stored in externalRegisterIdentifier; the CVDR-named field is not on the schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/fold-regulations-into-governing-documents/spec.md
	 */
	public function testTheExternalIdentifierIsGeneric(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'governing-document');
		$payload = (self::document('by-law', 'in-force') + ['externalRegisterIdentifier' => 'CVDR641871']);

		self::assertSame('string', $schema['properties']['externalRegisterIdentifier']['type']);
		self::assertArrayNotHasKey('cvdrIdentifier', $schema['properties']);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governing-document', payload: $payload));
	}//end testTheExternalIdentifierIsGeneric()

	/**
	 * Scenario: An existing row stays valid. A row carrying in-effect validates
	 * next to in-force.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/fold-regulations-into-governing-documents/spec.md
	 */
	public function testAnInEffectRowStaysValid(): void {
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governing-document', payload: self::document('policy-rule', 'in-effect')));
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governing-document', payload: self::document('policy-rule', 'in-force')));
	}//end testAnInEffectRowStaysValid()

	/**
	 * Scenario: The export package still resolves. Its document reference points
	 * at governing-document, a live schema, not at the retired regeling.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/fold-regulations-into-governing-documents/spec.md
	 */
	public function testTheExportPackageStillResolves(): void {
		$package = MergedRegisterSchema::forSlug(slug: 'regeling-export-package');

		self::assertSame('governing-document', $package['properties']['regulation']['$ref']);
		self::assertNotSame(false, (MergedRegisterSchema::forSlug(slug: 'governing-document')['x-openregister']['active'] ?? true));
	}//end testTheExportPackageStillResolves()
}//end class
