<?php

/**
 * Decidiq Body Roster Reader
 *
 * Reads a governance body's roster from its memberships: each active
 * membership's role, and the Nextcloud account of its person.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Reads a body's memberships and their persons' accounts.
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 */
class BodyRosterReader {

	/**
	 * Keys under which a member row may carry its GovernanceBody relation,
	 * checked in this order (relations map first, then the direct property).
	 *
	 * @var string[]
	 */
	private const BODY_RELATION_KEYS = ['governanceBody', 'GovernanceBody'];

	/**
	 * The role and date rules of a membership.
	 *
	 * @var MembershipRole
	 */
	private readonly MembershipRole $roles;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
		$this->roles = new MembershipRole();
	}//end __construct()

	/**
	 * Every active membership holding one of the roles of the body whose person has an
	 * account, as uid and role, in roster order.
	 *
	 * @param string             $bodyId GovernanceBody UUID
	 * @param array<int, string> $roles  The roles that count
	 *
	 * @return list<array{uid: string, role: string}>
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function memberRoles(string $bodyId, array $roles): array {
		$memberRoles = [];
		foreach ($this->bodyMemberships(bodyId: $bodyId) as $membershipEntity) {
			$membership = $this->rowOf(value: $membershipEntity);
			$role       = $this->roles->canonical(role: (string)($membership['role'] ?? ''));
			if (in_array($role, $roles, true) === false || $this->isActiveMemberOf(membership: $membership, bodyId: $bodyId) === false) {
				continue;
			}

			$uid = $this->accountOf(personId: $this->relationToId(value: ($membership['person'] ?? null)));
			if ($uid !== '') {
				$memberRoles[] = ['uid' => $uid, 'role' => $role];
			}
		}

		return $memberRoles;
	}//end memberRoles()

	/**
	 * Whether the membership belongs to the body and is active today.
	 *
	 * @param array<string, mixed> $membership The membership row
	 * @param string               $bodyId     GovernanceBody UUID
	 *
	 * @return bool
	 */
	private function isActiveMemberOf(array $membership, string $bodyId): bool {
		return $this->bodyIdOf(row: $membership) === $bodyId
			&& $this->roles->isActiveOn(membership: $membership, day: gmdate('Y-m-d')) === true;
	}//end isActiveMemberOf()

	/**
	 * The bodies a person is a member of, each once.
	 *
	 * @param string $personId Person UUID
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function bodiesOf(string $personId): array {
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('membership');

		$bodies = [];
		foreach ($this->objectService->findAll(['filters' => ['person' => $personId, '_limit' => 9999]]) as $membership) {
			$bodyId = $this->bodyIdOf(row: $this->rowOf(value: $membership));
			if ($bodyId !== null) {
				$bodies[$bodyId] = $bodyId;
			}
		}

		return array_values($bodies);
	}//end bodiesOf()

	/**
	 * Extract the GovernanceBody UUID from a serialised member row (relations
	 * map or a direct governanceBody property).
	 *
	 * @param array<string, mixed> $row Serialised object
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function bodyIdOf(array $row): ?string {
		$sources = [
			$this->relationsOf(row: $row),
			$row,
		];

		foreach ($sources as $source) {
			$bodyId = $this->bodyIdIn(source: $source);
			if ($bodyId !== null) {
				return $bodyId;
			}
		}

		return null;
	}//end bodyIdOf()

	/**
	 * Read the body's memberships.
	 *
	 * @param string $bodyId GovernanceBody UUID
	 *
	 * @return iterable<mixed> Membership entities
	 */
	private function bodyMemberships(string $bodyId): iterable {
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('membership');
		return $this->objectService->findAll(
			[
				'filters' => [
					'governanceBody' => $bodyId,
					'_limit' => 9999,
				],
			]
		);
	}//end bodyMemberships()

	/**
	 * The Nextcloud account of a person, or an empty string when it has none
	 * or cannot be read.
	 *
	 * @param string|null $personId Person UUID
	 *
	 * @return string
	 */
	private function accountOf(?string $personId): string {
		if ($personId === null) {
			return '';
		}

		$person = $this->rowOf(
			value: $this->objectService->find(
				id: $personId,
				options: new ObjectFindOptions(register: 'decidiq', schema: 'person'),
				_rbac: false,
				_multitenancy: false
			)
		);

		return trim((string)($person['nextcloudUserId'] ?? ''));
	}//end accountOf()

	/**
	 * An object as an array, from an entity or an array.
	 *
	 * @param mixed $value Entity, array or null
	 *
	 * @return array<string, mixed>
	 */
	private function rowOf(mixed $value): array {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end rowOf()

	/**
	 * A row's relations map, or [] when it carries none.
	 *
	 * @param array<string, mixed> $row Participant or member object
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
	 */
	private function relationsOf(array $row): array {
		$relations = ($row['relations'] ?? []);
		if (is_array($relations) === false) {
			$relations = [];
		}

		return $relations;
	}//end relationsOf()

	/**
	 * The first governance-body reference among one source's relation keys.
	 *
	 * @param array<string, mixed> $source The relations map or the row itself
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-001-governance-body-roles-project-into-openregister-rbac-scopes
	 */
	private function bodyIdIn(array $source): ?string {
		foreach (self::BODY_RELATION_KEYS as $key) {
			$bodyId = $this->relationToId(value: ($source[$key] ?? null));
			if ($bodyId !== null) {
				return $bodyId;
			}
		}

		return null;
	}//end bodyIdIn()

	/**
	 * Reduce a relation value (uuid string, `{id: ...}` map, or list) to a UUID.
	 *
	 * @param mixed $value Raw relation value
	 *
	 * @return string|null The UUID, or null when the value carries none
	 */
	private function relationToId(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value[0] ?? null));
		}

		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end relationToId()
}//end class
