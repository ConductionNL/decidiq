<?php

/**
 * The governance body carries where it came from, additively.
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
 * @spec openspec/specs/governance-body-events/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for REQ-GBE-001.
 *
 * @spec openspec/specs/governance-body-events/spec.md
 */
class GovernanceBodyProvenanceRegisterTest extends TestCase {

	/**
	 * Scenario: The pair is additive. The body has sourceApp and externalReference,
	 * the required list is unchanged, and neither field has a default, so a body
	 * created without them leaves both empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-body-events/spec.md
	 */
	public function testThePairIsAdditive(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'governance-body');

		self::assertSame(['name', 'bodyType', 'domain'], ($schema['required'] ?? null));
		foreach (['sourceApp', 'externalReference'] as $field) {
			self::assertSame('string', ($schema['properties'][$field]['type'] ?? null), $field);
			self::assertArrayNotHasKey('default', $schema['properties'][$field], $field . ' must not be filled in for a body created in decidiq');
		}

		$created = ['name' => 'Raad', 'bodyType' => $schema['properties']['bodyType']['enum'][0] ?? 'council', 'domain' => $schema['properties']['domain']['enum'][0] ?? 'legislative'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-body', payload: $created));

	}//end testThePairIsAdditive()

}//end class
