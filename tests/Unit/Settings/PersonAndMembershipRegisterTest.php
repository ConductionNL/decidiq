<?php

/**
 * Person and membership as the merged register and its example sets ship them.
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
 * @spec openspec/specs/person-and-membership/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for person-and-membership.
 *
 * @spec openspec/specs/person-and-membership/spec.md
 */
class PersonAndMembershipRegisterTest extends TestCase {

	/**
	 * The seeded objects of one example set.
	 *
	 * @param string $profile The example set file name, without extension.
	 *
	 * @return array<string, list<array<string, mixed>>> Objects by schema slug.
	 */
	private static function seeds(string $profile): array {
		$path = __DIR__ . '/../../../lib/Settings/profiles/' . $profile . '.json';
		$doc  = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		return $doc['x-openregister']['seedData']['objects'];

	}//end seeds()

	/**
	 * Scenario: Person holds identity only. The person schema exposes the identity
	 * fields and none of role, party or voting weight.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-req-pmb-010-person-schema-popolo-identity
	 */
	public function testAPersonHoldsIdentityOnly(): void {
		$properties = array_keys(MergedRegisterSchema::forSlug(slug: 'person')['properties']);
		foreach (['name', 'familyName', 'givenName', 'gender', 'birthDate', 'image', 'biography', 'email'] as $field) {
			self::assertContains($field, $properties);
		}

		foreach (['role', 'party', 'votingWeight'] as $field) {
			self::assertNotContains($field, $properties);
		}

	}//end testAPersonHoldsIdentityOnly()

	/**
	 * Scenario: Membership links person to body with role. A chair membership
	 * referencing a person and a body fits, and carries role, party, voting
	 * weight and its dates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-req-pmb-011-membership-schema-orgmembership-relationship
	 */
	public function testAMembershipLinksAPersonToABodyWithARole(): void {
		$membership = [
			'person'         => '0b1c2d3e-0000-4000-8000-000000000031',
			'governanceBody' => '0b1c2d3e-0000-4000-8000-000000000032',
			'role'           => 'chair',
			'party'          => 'D66',
			'votingWeight'   => 1,
			'startDate'      => '2022-03-30T00:00:00Z',
			'endDate'        => null,
		];
		$violations = MergedRegisterSchema::violations(slug: 'membership', payload: array_filter($membership, static fn (mixed $value): bool => $value !== null));
		self::assertSame([], $violations);

		$properties = MergedRegisterSchema::forSlug(slug: 'membership')['properties'];
		self::assertSame(['uuid', 'Person'], [$properties['person']['format'], $properties['person']['$ref']]);
		self::assertSame(['uuid', 'governance-body'], [$properties['governanceBody']['format'], $properties['governanceBody']['$ref']]);
		self::assertSame(1, $properties['votingWeight']['default']);
		foreach (['party', 'startDate', 'endDate'] as $field) {
			self::assertArrayHasKey($field, $properties);
		}

	}//end testAMembershipLinksAPersonToABodyWithARole()

	/**
	 * Scenario: One person, multiple bodies. In the municipality example a person
	 * appears once and holds memberships of two different bodies.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-req-pmb-010-person-schema-popolo-identity
	 */
	public function testOnePersonHoldsMembershipsOfSeveralBodies(): void {
		$objects = self::seeds(profile: 'municipality');
		$bodies  = [];
		foreach ($objects['membership'] as $membership) {
			$bodies[(string)$membership['person']][(string)$membership['governanceBody']] = true;
		}

		$persons = array_count_values(array_column($objects['person'], 'slug'));
		$shared  = array_keys(array_filter($bodies, static fn (array $set): bool => count($set) > 1));
		self::assertNotSame([], $shared);
		foreach ($shared as $person) {
			self::assertSame(1, ($persons[$person] ?? 0), $person . ' is one person record');
		}

	}//end testOnePersonHoldsMembershipsOfSeveralBodies()

	/**
	 * Scenario: Seeded demo across org types. The council, corporate and
	 * association example sets each seed person and membership pairs, and the
	 * chair, secretary and member roles all occur.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-req-pmb-013-popolo-seed-data-for-persons-memberships-and-posts
	 */
	public function testEveryOrganisationTypeSeedsPersonsWithMemberships(): void {
		$roles = [];
		foreach (['municipality', 'corporate', 'association'] as $profile) {
			$objects = self::seeds(profile: $profile);
			$slugs   = array_column($objects['person'], 'slug');
			self::assertNotSame([], $objects['membership'], $profile);
			foreach ($objects['membership'] as $membership) {
				self::assertContains($membership['person'], $slugs, $profile . ' membership names a seeded person');
				$roles[] = $membership['role'];
			}
		}

		foreach (['chair', 'secretary', 'member'] as $role) {
			self::assertContains($role, $roles);
		}

	}//end testEveryOrganisationTypeSeedsPersonsWithMemberships()
}//end class
