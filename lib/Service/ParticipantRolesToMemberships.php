<?php

/**
 * Decidiq Participant Roles To Memberships
 *
 * Moves body-level roles held on participants onto the memberships of the
 * same body, so a body's roles live in one place. Used once by a repair step.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * For each participant with a body and a body-level role, finds the person
 * (by account, then by email) and their membership of that body: a missing
 * membership is created, a membership with no or a weaker role gets the
 * participant's role. Never deletes a participant; a second run changes
 * nothing.
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 */
class ParticipantRolesToMemberships {

	/**
	 * Body-level roles from strongest to weakest. A guest belongs to one
	 * meeting, so it is not moved.
	 *
	 * @var list<string>
	 */
	public const ROLE_ORDER = ['chair', 'vice-chair', 'secretary', 'treasurer', 'member', 'observer'];

	/**
	 * The most rows read per schema.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * Stands in for the person when a participant matches more than one.
	 */
	private const AMBIGUOUS = 'ambiguous';

	/**
	 * The role and date rules of a membership.
	 *
	 * @var MembershipRole
	 */
	private readonly MembershipRole $roles;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectStore $store The register's objects
	 */
	public function __construct(
		private readonly RegisterObjectStore $store,
	) {
		$this->roles = new MembershipRole();
	}//end __construct()

	/**
	 * Move every body-level participant role onto a membership.
	 *
	 * @return array{updated: int, created: int, unmatched: int, ambiguous: int, bodyless: int}
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function run(): array {
		$persons  = $this->findEvery(schema: 'person', filters: []);
		$outcomes = [];
		foreach ($this->strongestRoles(persons: $persons) as $wanted) {
			$outcomes[] = $this->outcomeOf(wanted: $wanted);
		}

		$tally = array_count_values(array_filter($outcomes));
		return [
			'updated'   => ($tally['updated'] ?? 0),
			'created'   => ($tally['created'] ?? 0),
			'unmatched' => ($tally['unmatched'] ?? 0),
			'ambiguous' => ($tally['ambiguous'] ?? 0),
			'bodyless'  => $this->bodylessCount(),
		];
	}//end run()

	/**
	 * What moving one wanted role did: 'created', 'updated', 'unmatched' (no
	 * person), 'ambiguous' (more than one person), or null when nothing changed.
	 *
	 * @param array{person: string|null, body: string, role: string} $wanted The wanted role
	 *
	 * @return string|null The outcome
	 */
	private function outcomeOf(array $wanted): ?string {
		if ($wanted['person'] === null) {
			return 'unmatched';
		}

		if ($wanted['person'] === self::AMBIGUOUS) {
			return 'ambiguous';
		}

		return $this->apply(wanted: $wanted);
	}//end outcomeOf()

	/**
	 * How many memberships have no body.
	 *
	 * @return int
	 */
	private function bodylessCount(): int {
		$bodyless = array_filter(
			$this->findEvery(schema: 'membership', filters: []),
			static fn (array $row): bool => self::idOf(value: ($row['governanceBody'] ?? null)) === null
		);

		return count($bodyless);
	}//end bodylessCount()

	/**
	 * The strongest role per person and body across the participants; a
	 * participant whose person cannot be found is kept under its own id with
	 * a null person.
	 *
	 * @param array<int, array<string, mixed>> $persons Every person
	 *
	 * @return array<string, array{person: string|null, body: string, role: string}>
	 */
	private function strongestRoles(array $persons): array {
		$wanted = [];
		foreach ($this->findEvery(schema: 'participant', filters: []) as $participant) {
			$candidate = $this->candidateOf(participant: $participant, persons: $persons);
			if ($candidate === null) {
				continue;
			}

			$key = $candidate['key'];
			unset($candidate['key']);
			if (isset($wanted[$key]) === false || self::isStronger(role: $candidate['role'], than: $wanted[$key]['role']) === true) {
				$wanted[$key] = $candidate;
			}
		}

		return $wanted;
	}//end strongestRoles()

	/**
	 * The role a participant asks for, or null when it has no body or no
	 * body-level role.
	 *
	 * @param array<string, mixed>             $participant The participant
	 * @param array<int, array<string, mixed>> $persons     Every person
	 *
	 * @return array{key: string, person: string|null, body: string, role: string}|null
	 */
	private function candidateOf(array $participant, array $persons): ?array {
		$role = $this->roles->canonical(role: (string)($participant['role'] ?? ''));
		$body = self::idOf(value: ($participant['governanceBody'] ?? null));
		if ($body === null || in_array($role, self::ROLE_ORDER, true) === false) {
			return null;
		}

		$person = self::personOf(participant: $participant, persons: $persons);
		$owner  = $person;
		if ($person === null || $person === self::AMBIGUOUS) {
			$owner = ($person ?? 'unmatched') . ':' . (string)self::uuidOf(row: $participant);
		}

		return ['key' => $owner . '|' . $body, 'person' => $person, 'body' => $body, 'role' => $role];
	}//end candidateOf()

	/**
	 * Create or strengthen the person's membership of the body.
	 *
	 * @param array{person: string|null, body: string, role: string} $wanted The role to hold
	 *
	 * @return string|null 'created', 'updated', or null when nothing changed
	 */
	private function apply(array $wanted): ?string {
		$membership = self::pick(memberships: $this->membershipsOf(wanted: $wanted), day: gmdate('Y-m-d'));
		if ($membership === null) {
			$this->store->save(schema: 'membership', object: ['person' => $wanted['person'], 'governanceBody' => $wanted['body'], 'role' => $wanted['role']]);
			return 'created';
		}

		$current = $this->roles->canonical(role: (string)($membership['role'] ?? ''));
		if ($current !== '' && self::isStronger(role: $wanted['role'], than: $current) === false) {
			return null;
		}

		$this->store->patch(schema: 'membership', data: ['role' => $wanted['role']], uuid: (string)self::uuidOf(row: $membership));
		return 'updated';
	}//end apply()

	/**
	 * The person's memberships of the body.
	 *
	 * @param array{person: string|null, body: string, role: string} $wanted The role to hold
	 *
	 * @return list<array<string, mixed>>
	 */
	private function membershipsOf(array $wanted): array {
		$found = $this->findEvery(
			schema: 'membership',
			filters: ['governanceBody' => $wanted['body'], 'person' => $wanted['person']]
		);

		return array_values(
			array_filter(
				$found,
				static fn (array $row): bool => self::idOf(value: ($row['person'] ?? null)) === $wanted['person']
					&& self::idOf(value: ($row['governanceBody'] ?? null)) === $wanted['body']
			)
		);
	}//end membershipsOf()

	/**
	 * The person's membership of the body that is active on the day, or null.
	 *
	 * A participant role is meant as a current role, so when every term has
	 * ended the step creates a new membership rather than putting the role on
	 * an ended term.
	 *
	 * @param list<array<string, mixed>> $memberships The person's memberships of the body.
	 * @param string                     $day         The day, as Y-m-d.
	 *
	 * @return array<string, mixed>|null The active membership.
	 */
	private static function pick(array $memberships, string $day): ?array {
		$roles = new MembershipRole();
		foreach ($memberships as $membership) {
			if ($roles->isActiveOn(membership: $membership, day: $day) === true) {
				return $membership;
			}
		}

		return null;
	}//end pick()

	/**
	 * Every object of the schema that matches the filters, read page by page.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return list<array<string, mixed>> The objects.
	 */
	private function findEvery(string $schema, array $filters): array {
		$rows   = [];
		$offset = 0;
		do {
			$page   = $this->store->findAll(schema: $schema, filters: ($filters + ['_limit' => self::PAGE_SIZE, '_offset' => $offset]));
			$rows   = array_merge($rows, array_values($page));
			$offset = ($offset + self::PAGE_SIZE);
			$full   = (count($page) === self::PAGE_SIZE);
		} while ($full === true);

		return $rows;
	}//end findEvery()

	/**
	 * The person a participant is: the person with the same account, else
	 * the person with the same email, else null. When more than one person
	 * matches, AMBIGUOUS, so the step reports it instead of guessing.
	 *
	 * @param array<string, mixed>             $participant The participant
	 * @param array<int, array<string, mixed>> $persons     Every person
	 *
	 * @return string|null Person UUID
	 */
	private static function personOf(array $participant, array $persons): ?string {
		foreach (['nextcloudUserId', 'email'] as $field) {
			$wanted  = mb_strtolower(trim((string)($participant[$field] ?? '')));
			$matches = (self::personsBy(field: $field, persons: $persons)[$wanted] ?? []);
			if (count($matches) > 1) {
				return self::AMBIGUOUS;
			}

			if ($matches !== []) {
				return $matches[0];
			}
		}

		return null;
	}//end personOf()

	/**
	 * The persons by their value of one field, case and surrounding spaces
	 * ignored, each value with the distinct ids that hold it. An empty value
	 * is left out, so it never matches.
	 *
	 * @param string                           $field   The field
	 * @param array<int, array<string, mixed>> $persons Every person
	 *
	 * @return array<string, list<string>> Person UUIDs by value
	 */
	private static function personsBy(string $field, array $persons): array {
		$index = [];
		foreach ($persons as $person) {
			$value = mb_strtolower(trim((string)($person[$field] ?? '')));
			if ($value !== '') {
				$index[$value][] = (string)self::uuidOf(row: $person);
			}
		}

		return array_map(static fn (array $ids): array => array_values(array_unique($ids)), $index);
	}//end personsBy()

	/**
	 * Whether a role ranks above another.
	 *
	 * @param string $role The role
	 * @param string $than The role it is compared with
	 *
	 * @return bool
	 */
	private static function isStronger(string $role, string $than): bool {
		$rank  = array_search($role, self::ROLE_ORDER, true);
		$other = array_search($than, self::ROLE_ORDER, true);
		if ($rank === false) {
			return false;
		}

		return ($other === false || $rank < $other);
	}//end isStronger()

	/**
	 * An object's own UUID, from its id or its @self block.
	 *
	 * @param array<string, mixed> $row The object
	 *
	 * @return string|null
	 */
	private static function uuidOf(array $row): ?string {
		return self::idOf(value: ($row['id'] ?? ($row['@self']['id'] ?? null)));
	}//end uuidOf()

	/**
	 * A relation value as a UUID: a string, or the id of a relation object.
	 *
	 * @param mixed $value The relation value
	 *
	 * @return string|null
	 */
	private static function idOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value[0] ?? null));
		}

		if (is_string($value) === true && trim($value) !== '') {
			return $value;
		}

		return null;
	}//end idOf()
}//end class
