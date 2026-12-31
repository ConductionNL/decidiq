<?php

/**
 * The generic body configuration and audit statement as the merged register
 * ships them: both are valid for an organisation that is not a VvE.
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
 * @spec openspec/specs/generic-body-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for generic-body-configuration and generic-audit-statement.
 *
 * @spec openspec/specs/generic-body-configuration/spec.md
 * @spec openspec/specs/generic-audit-statement/spec.md
 */
class GenericBodyAndAuditRegisterTest extends TestCase {

	/**
	 * Scenario: A company declares its configuration. A supervisory board
	 * records its articles of association and share count; the schema accepts
	 * it with only the governance body required and no VvE-specific property.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-body-configuration/spec.md
	 */
	public function testACompanyDeclaresItsConfigurationWithoutAnyVveField(): void {
		$violations = MergedRegisterSchema::violations(
			slug: 'body-governance-configuration',
			payload: [
				'governanceBody'        => '0b1c2d3e-0000-4000-8000-000000000001',
				'constitutiveDocument'  => 'Articles of association 2024',
				'voteWeightDenominator' => 1000,
			]
		);
		self::assertSame(expected: [], actual: $violations);

		$schema = MergedRegisterSchema::forSlug(slug: 'body-governance-configuration');
		self::assertSame(expected: ['governanceBody'], actual: $schema['required']);
		foreach (array_keys($schema['properties']) as $property) {
			self::assertStringNotContainsStringIgnoringCase(needle: 'vve', haystack: (string)$property);
			self::assertStringNotContainsStringIgnoringCase(needle: 'modelreglement', haystack: (string)$property);
		}

	}//end testACompanyDeclaresItsConfigurationWithoutAnyVveField()

	/**
	 * Scenario: A provincial audit committee files a statement. A body that is
	 * not an association records a verdict for a financial year; the schema
	 * accepts it with no VvE-specific property, and refuses a statement
	 * without a verdict.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-audit-statement/spec.md
	 */
	public function testAProvincialAuditCommitteeFilesAStatementWithoutAnyVveField(): void {
		$violations = MergedRegisterSchema::violations(
			slug: 'audit-statement',
			payload: [
				'governanceBody' => '0b1c2d3e-0000-4000-8000-000000000002',
				'financialYear'  => 2025,
				'verdict'        => 'approving',
			]
		);
		self::assertSame(expected: [], actual: $violations);

		$withoutVerdict = MergedRegisterSchema::violations(
			slug: 'audit-statement',
			payload: [
				'governanceBody' => '0b1c2d3e-0000-4000-8000-000000000002',
				'financialYear'  => 2025,
			]
		);
		self::assertNotSame(expected: [], actual: $withoutVerdict);

		$schema = MergedRegisterSchema::forSlug(slug: 'audit-statement');
		foreach (array_keys($schema['properties']) as $property) {
			self::assertStringNotContainsStringIgnoringCase(needle: 'vve', haystack: (string)$property);
		}

	}//end testAProvincialAuditCommitteeFilesAStatementWithoutAnyVveField()

}//end class
