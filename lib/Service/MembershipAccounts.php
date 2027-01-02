<?php

/**
 * Decidiq Membership Accounts
 *
 * Keeps a membership's copy of its person's Nextcloud account, so OpenRegister
 * read and create rules can match a body's members on their memberships.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * A membership's `nextcloudUserId` is its person's account. OpenRegister's
 * `$memberOf` rules match the caller on a field of the membership row itself,
 * so the account is copied onto the membership; the server always sets it.
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 */
class MembershipAccounts {

	/**
	 * The register every object lives in.
	 */
	private const REGISTER = 'decidiq';

	/**
	 * The field that holds the account, on the person and on the membership.
	 */
	public const FIELD = 'nextcloudUserId';

	/**
	 * Memberships read per page.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads persons and memberships and patches memberships.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The Nextcloud account of a person, or null when it has none or cannot be found.
	 *
	 * @param string|null $personId Person UUID
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function accountOf(?string $personId): ?string {
		if ($personId === null || $personId === '') {
			return null;
		}

		return self::accountIn(row: $this->person(personId: $personId));
	}//end accountOf()

	/**
	 * A person, read with the app's own authority, or [] when it does not exist.
	 *
	 * @param string $personId Person UUID
	 *
	 * @return array<string, mixed>
	 */
	private function person(string $personId): array {
		try {
			$person = $this->objectService->find(
				id: $personId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: 'person'),
				_rbac: false,
				_multitenancy: false
			);
		} catch (DoesNotExistException) {
			return [];
		}

		return self::rowOf(value: $person);
	}//end person()

	/**
	 * The account a membership should carry, or null when it already carries it.
	 *
	 * @param array<string, mixed> $membership The membership as it will be saved.
	 *
	 * @return array{account: string|null}|null The account to set, or null when nothing changes.
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function correctionFor(array $membership): ?array {
		$account = $this->accountOf(personId: self::idOf(value: ($membership['person'] ?? null)));
		if (self::accountIn(row: $membership) === $account) {
			return null;
		}

		return ['account' => $account];
	}//end correctionFor()

	/**
	 * Give every membership of the person the person's account.
	 *
	 * @param string               $personId Person UUID
	 * @param array<string, mixed> $person   The person as saved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function syncPerson(string $personId, array $person): void {
		$account = self::accountIn(row: $person);
		foreach ($this->memberships(filters: ['person' => $personId]) as $membership) {
			if (self::accountIn(row: $membership) !== $account) {
				$this->patch(membership: $membership, account: $account);
			}
		}

	}//end syncPerson()

	/**
	 * Give every membership its person's account; running it again changes nothing.
	 *
	 * @return int The number of memberships changed.
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function backfill(): int {
		$changed = 0;
		foreach ($this->memberships(filters: []) as $membership) {
			$correction = $this->correctionFor(membership: $membership);
			if ($correction !== null) {
				$this->patch(membership: $membership, account: $correction['account']);
				$changed++;
			}
		}

		return $changed;
	}//end backfill()

	/**
	 * Every membership matching the filters, page by page, read with the app's own
	 * authority: the repair step runs without a user, and a person's editor may not
	 * see every membership of that person.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function memberships(array $filters): array {
		$this->objectService->setRegister(self::REGISTER);
		$this->objectService->setSchema('membership');

		$rows   = [];
		$offset = 0;
		do {
			$page    = $this->page(filters: $filters, offset: $offset);
			$rows    = array_merge($rows, $page);
			$offset += self::PAGE_SIZE;
			$full    = (count($page) === self::PAGE_SIZE);
		} while ($full === true);

		return $rows;
	}//end memberships()

	/**
	 * One page of the memberships matching the filters, read with the app's own authority.
	 *
	 * @param array<string, mixed> $filters The filters.
	 * @param int                  $offset  The offset of the page.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function page(array $filters, int $offset): array {
		$page = $this->objectService->findAll(
			config: ['filters' => ($filters + ['_limit' => self::PAGE_SIZE, '_offset' => $offset])],
			_rbac: false,
			_multitenancy: false
		);

		return array_values(array_map(self::rowOf(...), $page));
	}//end page()

	/**
	 * Set the account on one membership, with the app's own authority.
	 *
	 * @param array<string, mixed> $membership The membership.
	 * @param string|null          $account    The account, or null for none.
	 *
	 * @return void
	 */
	private function patch(array $membership, ?string $account): void {
		$uuid = (string)($membership['@self']['id'] ?? ($membership['id'] ?? ''));
		if ($uuid === '') {
			return;
		}

		$this->objectService->patchObject(
			new ObjectPatch(
				objectId: $uuid,
				data: [self::FIELD => $account],
				target: new ObjectFindTarget(register: self::REGISTER, schema: 'membership')
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end patch()

	/**
	 * The account a row carries, or null when it carries none.
	 *
	 * @param array<string, mixed> $row A person or membership.
	 *
	 * @return string|null
	 */
	private static function accountIn(array $row): ?string {
		$account = trim((string)($row[self::FIELD] ?? ''));
		if ($account === '') {
			return null;
		}

		return $account;
	}//end accountIn()

	/**
	 * An object as an array, from an entity or an array.
	 *
	 * @param mixed $value Entity, array or null
	 *
	 * @return array<string, mixed>
	 */
	private static function rowOf(mixed $value): array {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end rowOf()

	/**
	 * Reduce a relation value (uuid string or `{id: ...}` map) to a UUID.
	 *
	 * @param mixed $value Raw relation value
	 *
	 * @return string|null
	 */
	private static function idOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? null);
		}

		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end idOf()
}//end class
