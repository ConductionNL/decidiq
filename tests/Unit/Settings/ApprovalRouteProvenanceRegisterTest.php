<?php

/**
 * The approval route carries where it came from, additively.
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
 * @spec openspec/specs/approval-route-events/spec.md#requirement-req-are-001-a-route-carries-where-it-came-from
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for REQ-ARE-001.
 *
 * @spec openspec/specs/approval-route-events/spec.md#requirement-req-are-001-a-route-carries-where-it-came-from
 */
class ApprovalRouteProvenanceRegisterTest extends TestCase {

	/**
	 * Scenario: The pair is additive. The route has sourceApp and externalReference,
	 * neither is required, and the seeded collegeadvies-standaard route leaves both empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-route-events/spec.md#requirement-req-are-001-a-route-carries-where-it-came-from
	 */
	public function testThePairIsAdditive(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'approval-route');

		foreach (['sourceApp', 'externalReference'] as $field) {
			self::assertSame('string', ($schema['properties'][$field]['type'] ?? null), $field);
			self::assertNotContains($field, ($schema['required'] ?? []), $field . ' must stay optional');
		}

		self::assertSame(['name', 'steps'], ($schema['required'] ?? null));

		$profile = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/profiles/municipality.json'),
			true
		);
		$seeded = array_values(
			array_filter(
				($profile['x-openregister']['seedData']['objects']['approval-route'] ?? []),
				static fn (array $route): bool => ($route['slug'] ?? null) === 'collegeadvies-standaard'
			)
		);

		self::assertCount(1, $seeded);
		self::assertSame('', (string)($seeded[0]['sourceApp'] ?? ''));
		self::assertSame('', (string)($seeded[0]['externalReference'] ?? ''));

		$payload = array_diff_key($seeded[0], array_flip(['@self', 'slug']));
		self::assertSame([], MergedRegisterSchema::violations(slug: 'approval-route', payload: $payload));

	}//end testThePairIsAdditive()

	/**
	 * Scenario: A route without steps is rejected. The seeded route passes the
	 * schema; the same route without `steps`, or without `name`, does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-routes/spec.md
	 */
	public function testARouteWithoutStepsOrNameIsRefused(): void {
		$profile = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/profiles/municipality.json'),
			true
		);
		$seeded = array_values(
			array_filter(
				($profile['x-openregister']['seedData']['objects']['approval-route'] ?? []),
				static fn (array $route): bool => ($route['slug'] ?? null) === 'collegeadvies-standaard'
			)
		);
		$payload = array_diff_key($seeded[0], array_flip(['@self', 'slug']));
		self::assertSame([], MergedRegisterSchema::violations(slug: 'approval-route', payload: $payload));

		foreach (['steps', 'name'] as $field) {
			$without = array_diff_key($payload, [$field => true]);
			self::assertContains('missing required property ' . $field, MergedRegisterSchema::violations(slug: 'approval-route', payload: $without));
		}

	}//end testARouteWithoutStepsOrNameIsRefused()

}//end class
