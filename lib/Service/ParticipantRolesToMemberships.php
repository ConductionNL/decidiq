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
	private const LIMIT = 9999;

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
	 * @return array{updated: int, created: int, unmatched: int}
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function run(): array {
		$counts  = ['updated' => 0, 'created' => 0, 'unmatched' => 0];
		$persons = $this->store->findAll(schema: 'person', filters: ['_limit' => self::LIMIT]);

		foreach ($this->strongestRoles(persons: $persons) as $wanted) {
			if ($wanted['person'] === null) {
				$counts['unmatched']++;
				continue;
			}

			$outcome = $this->apply(wanted: $wanted);
			if ($outcome !== null) {
				$counts[$outcome]++;
			}
		}

		return $counts;
	}//end run()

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
		foreach ($this->store->findAll(schema: 'participant', filters: ['_limit' => self::LIMIT]) as $participant) {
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
		$owner  = ($person ?? ('unmatched:' . (string)self::uuidOf(row: $participant)));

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
		$found = $this->store->findAll(
			schema: 'membership',
			filters: ['governanceBody' => $wanted['body'], 'person' => $wanted['person'], '_limit' => self::LIMIT]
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
	 * The membership that should hold the role: the one active on the day,
	 * else the one that started last; null when there is none.
	 *
	 * @param list<array<string, mixed>> $memberships The person's memberships of the body
	 * @param string                     $day         The day as Y-m-d
	 *
	 * @return array<string, mixed>|null
	 */
	private static function pick(array $memberships, string $day): ?array {
		$roles = new MembershipRole();
		foreach ($memberships as $membership) {
			if ($roles->isActiveOn(membership: $membership, day: $day) === true) {
				return $membership;
			}
		}

		usort($memberships, static fn (array $one, array $two): int => strcmp((string)($two['startDate'] ?? ''), (string)($one['startDate'] ?? '')));
		return ($memberships[0] ?? null);
	}//end pick()

	/**
	 * The person a participant is: the person with the same account, else
	 * the person with the same email, else null.
	 *
	 * @param array<string, mixed>             $participant The participant
	 * @param array<int, array<string, mixed>> $persons     Every person
	 *
	 * @return string|null Person UUID
	 */
	private static function personOf(array $participant, array $persons): ?string {
		foreach (['nextcloudUserId', 'email'] as $field) {
			$value = mb_strtolower(trim((string)($participant[$field] ?? '')));
			if ($value === '') {
				continue;
			}

			foreach ($persons as $person) {
				if (mb_strtolower(trim((string)($person[$field] ?? ''))) === $value) {
					return self::uuidOf(row: $person);
				}
			}
		}

		return null;
	}//end personOf()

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
