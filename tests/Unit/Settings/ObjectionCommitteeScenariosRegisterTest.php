<?php

/**
 * The objection advisory committee fields as the merged register, its example
 * set and the route table ship them.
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
 * @spec openspec/specs/objection-advisory-committee/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for objection-advisory-committee.
 *
 * @spec openspec/specs/objection-advisory-committee/spec.md
 */
class ObjectionCommitteeScenariosRegisterTest extends TestCase {

	/**
	 * A governance body payload that fits the schema.
	 *
	 * @param array<string,mixed> $extra Extra properties.
	 *
	 * @return array<string,mixed> The payload.
	 */
	private static function body(array $extra=[]): array {
		return array_merge(['name' => 'Bezwaaradviescommissie', 'bodyType' => 'advisory-body', 'domain' => 'municipal'], $extra);

	}//end body()

	/**
	 * A membership payload that fits the schema.
	 *
	 * @param array<string,mixed> $extra Extra properties.
	 *
	 * @return array<string,mixed> The payload.
	 */
	private static function membership(array $extra=[]): array {
		return array_merge(['role' => 'chair', 'person' => '0b1c2d3e-0000-4000-8000-000000000041', 'governanceBody' => '0b1c2d3e-0000-4000-8000-000000000042'], $extra);

	}//end membership()

	/**
	 * Scenario: A suspended committee within its term. A body inside its term with
	 * active false fits, and active is its own field beside the term dates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objection-advisory-committee/spec.md#requirement-req-oac-001-governancebody-carries-an-operational-active-flag
	 */
	public function testABodyInsideItsTermCanBeSuspended(): void {
		$suspended = self::body(['termStart' => '2024-01-01', 'termEnd' => '2028-01-01', 'active' => false]);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-body', payload: $suspended));

		$properties = MergedRegisterSchema::forSlug(slug: 'governance-body')['properties'];
		self::assertSame('boolean', $properties['active']['type']);
		self::assertArrayHasKey('termStart', $properties);
		self::assertArrayHasKey('termEnd', $properties);

	}//end testABodyInsideItsTermCanBeSuspended()

	/**
	 * Scenario: Awb 7:13 minimum expressed. A quorum of three is stored as an
	 * integer next to an independent quorum rule.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objection-advisory-committee/spec.md#requirement-req-oac-002-governancebody-carries-a-numeric-quorum
	 */
	public function testAQuorumOfThreeSitsBesideTheQuorumRule(): void {
		$committee = self::body(['quorum' => 3, 'quorumRule' => 'majority']);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-body', payload: $committee));
		self::assertSame('integer', MergedRegisterSchema::forSlug(slug: 'governance-body')['properties']['quorum']['type']);
		self::assertGreaterThanOrEqual($committee['quorum'], 3, 'an attendance of three meets it');

	}//end testAQuorumOfThreeSitsBesideTheQuorumRule()

	/**
	 * Scenario: A quorum below the legal floor is rejected. The schema's minimum
	 * of two is what OpenRegister validates a quorum of one against.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objection-advisory-committee/spec.md#requirement-req-oac-002-governancebody-carries-a-numeric-quorum
	 */
	public function testAQuorumOfOneIsBelowTheDeclaredMinimum(): void {
		$minimum = MergedRegisterSchema::forSlug(slug: 'governance-body')['properties']['quorum']['minimum'];
		self::assertSame(2, $minimum);
		self::assertLessThan($minimum, 1);

	}//end testAQuorumOfOneIsBelowTheDeclaredMinimum()

	/**
	 * Scenario: Three Dutch committee regimes distinguished without an enum.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objection-advisory-committee/spec.md#requirement-req-oac-003-governancebody-carries-jurisdiction-and-statutory-basis
	 */
	public function testThreeRegimesStayDistinguishable(): void {
		$bases = ['Awb 7:13', 'Verordening bezwaarschriftencommissie 2024', 'Ambtenarenwet art. 125'];
		foreach ($bases as $basis) {
			self::assertSame([], MergedRegisterSchema::violations(slug: 'governance-body', payload: self::body(['statutoryBasis' => $basis])), $basis);
		}

		self::assertCount(3, array_unique($bases));

	}//end testThreeRegimesStayDistinguishable()

	/**
	 * Scenario: An Awb 7:13(2) chair. An external chair with an unknown
	 * independence status fits.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objection-advisory-committee/spec.md#requirement-req-oac-004-membership-records-whether-a-member-sits-from-outside
	 */
	public function testAnExternalChairLeavesIndependenceUnknown(): void {
		self::assertSame([], MergedRegisterSchema::violations(slug: 'membership', payload: self::membership(['external' => true, 'independenceStatus' => 'unknown'])));

	}//end testAnExternalChairLeavesIndependenceUnknown()

	/**
	 * Scenario: The two fields disagree without contradiction. External and
	 * non-independent fit together, so neither is derived from the other.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objection-advisory-committee/spec.md#requirement-req-oac-004-membership-records-whether-a-member-sits-from-outside
	 */
	public function testExternalAndNonIndependentStandTogether(): void {
		$member = self::membership(['role' => 'member', 'external' => true, 'independenceStatus' => 'non-independent']);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'membership', payload: $member));
		self::assertArrayNotHasKey('readOnly', MergedRegisterSchema::forSlug(slug: 'membership')['properties']['external']);

	}//end testExternalAndNonIndependentStandTogether()

	/**
	 * Scenario: The seeded committee demonstrates the fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objection-advisory-committee/spec.md
	 */
	public function testTheMunicipalityExampleSeedsAnAwbCommittee(): void {
		$path    = __DIR__ . '/../../../lib/Settings/profiles/municipality.json';
		$objects = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['x-openregister']['seedData']['objects'];
		$found   = array_values(
			array_filter(
				$objects['governance-body'],
				static fn (array $body): bool => ($body['bodyType'] ?? null) === 'advisory-body' && str_contains((string)($body['statutoryBasis'] ?? ''), 'Awb 7:13')
			)
		);

		self::assertNotSame([], $found);
		self::assertGreaterThanOrEqual(2, $found[0]['quorum']);
		self::assertTrue($found[0]['active']);

	}//end testTheMunicipalityExampleSeedsAnAwbCommittee()

	/**
	 * Scenario: The whole table survives adding a route. Route names are unique,
	 * and the literal decision-hub POST is declared before the generic writer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objection-advisory-committee/spec.md
	 */
	public function testTheDecisionHubPostStaysAheadOfTheGenericWriter(): void {
		$routes = (include __DIR__ . '/../../../appinfo/routes.php')['routes'];
		$names  = array_map(static fn (array $route): string => $route['name'] . ($route['postfix'] ?? ''), $routes);
		self::assertSame(count($names), count(array_unique($names)));

		$position = static function (string $name, string $url, string $verb) use ($routes): int {
			foreach ($routes as $index => $route) {
				if ($route['name'] === $name && $route['url'] === $url && ($route['verb'] ?? 'GET') === $verb) {
					return $index;
				}
			}

			return -1;
		};

		$hub    = $position('integration#createDecision', '/api/v1/decisions', 'POST');
		$writer = $position('api#create', '/api/v1/{resource}', 'POST');
		self::assertGreaterThanOrEqual(0, $hub);
		self::assertGreaterThan($hub, $writer);
		self::assertGreaterThanOrEqual(0, $position('api#update', '/api/v1/{resource}/{id}', 'PUT'));

	}//end testTheDecisionHubPostStaysAheadOfTheGenericWriter()
}//end class
