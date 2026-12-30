<?php

/**
 * Decidiq PositionPrincipalResolver
 *
 * The `position` principal type of OpenRegister's flow engine: a step that
 * names `{type: 'position', id: <position-type id>}` is answerable by whoever
 * holds that position today. A holder is a position hold (`position-hold`)
 * on the position whose start date has come and whose end date, when it has
 * one, has not passed; the hold's membership names the person, and the
 * person's `nextcloudUserId` is who may answer. A hold whose person has no
 * Nextcloud account answers for nobody.
 *
 * Nothing is cached, so the chair who steps down today cannot answer tomorrow
 * (flow-typed-principals D-1).
 *
 * @category Flow
 * @package  OCA\Decidiq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Flow;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Flow\Principal\IPrincipalResolver;
use Override;

/**
 * Resolves a position to the Nextcloud users holding it today.
 *
 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
 *
 * @psalm-api Reached through IPrincipalResolver, so psalm sees no caller of its public methods.
 */
class PositionPrincipalResolver implements IPrincipalResolver {

	/**
	 * The principal type this resolver answers for.
	 */
	public const TYPE = 'position';

	/**
	 * The register every decidiq object lives in.
	 */
	private const REGISTER = 'decidiq';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object store.
	 * @param string|null            $today         The day to judge holds on (Y-m-d), for tests; today when null.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ?string $today = null,
	) {
	}//end __construct()

	/**
	 * The type this resolver answers for.
	 *
	 * @return string Always `position`.
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
	 */
	#[Override]
	public function type(): string {
		return self::TYPE;
	}//end type()

	/**
	 * The users holding the position today.
	 *
	 * Read regardless of the caller: a task is also created from a background
	 * job, which has no session, and OpenRegister answers an anonymous scoped
	 * read with nothing. Only user ids leave this method.
	 *
	 * @param string $id The position-type id.
	 *
	 * @return array<int, string> The user ids, sorted, without repeats.
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
	 */
	#[Override]
	public function resolve(string $id): array {
		$position = trim($id);
		if ($position === '') {
			return [];
		}

		$uids = array_map('strval', array_keys($this->holderIds(position: $position)));
		sort($uids);

		return $uids;
	}//end resolve()

	/**
	 * The user ids holding a position today, as array keys.
	 *
	 * @param string $position The position-type id.
	 *
	 * @return array<string|int, true> The holders.
	 */
	private function holderIds(string $position): array {
		$today = ($this->today ?? (new DateTimeImmutable())->format('Y-m-d'));
		$uids = [];
		foreach ($this->rows(schema: 'position-hold', filters: ['position' => $position]) as $hold) {
			if ((string)($hold['position'] ?? '') !== $position || self::holdsOn(hold: $hold, day: $today) === false) {
				continue;
			}

			$uid = $this->userOfMembership(membershipId: (string)($hold['membership'] ?? ''));
			if ($uid !== '') {
				$uids[$uid] = true;
			}
		}

		return $uids;
	}//end holderIds()

	/**
	 * Whether a hold runs on the day: started, and not yet ended.
	 *
	 * @param array<string, mixed> $hold The position-hold row.
	 * @param string               $day  The day, Y-m-d.
	 *
	 * @return bool Whether the hold is held that day.
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-a-flow-step-can-name-a-position
	 */
	public static function holdsOn(array $hold, string $day): bool {
		$start = substr(trim((string)($hold['startDate'] ?? '')), 0, 10);
		$end = substr(trim((string)($hold['endDate'] ?? '')), 0, 10);

		return $start !== '' && $start <= $day && ($end === '' || $end >= $day);
	}//end holdsOn()

	/**
	 * The Nextcloud user a membership's person carries, or '' for none.
	 *
	 * @param string $membershipId The membership id.
	 *
	 * @return string The user id.
	 */
	private function userOfMembership(string $membershipId): string {
		$membership = $this->read(schema: 'membership', id: $membershipId);
		if ($membership === null) {
			return '';
		}

		$person = $this->read(schema: 'person', id: self::idOf(value: ($membership['person'] ?? '')));
		if ($person === null) {
			return '';
		}

		return trim((string)($person['nextcloudUserId'] ?? ''));
	}//end userOfMembership()

	/**
	 * An id from a stored reference: a string, or an object carrying `id`/`uuid`.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string The id, or ''.
	 */
	private static function idOf(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? ''));
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end idOf()

	/**
	 * One decidiq object, unscoped, or null.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The object id.
	 *
	 * @return array<string, mixed>|null The object.
	 */
	private function read(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		$entity = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: self::REGISTER, schema: $schema),
			_rbac: false,
			_multitenancy: false
		);

		if ($entity === null) {
			return null;
		}

		return (array)$entity->jsonSerialize();
	}//end read()

	/**
	 * Decidiq objects of a schema matching filters, unscoped.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The field filters.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rows(string $schema, array $filters): array {
		$rows = [];
		$config = ['filters' => (['register' => self::REGISTER, 'schema' => $schema] + $filters)];
		foreach ($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false) as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			$rows[] = (array)$row;
		}

		return $rows;
	}//end rows()
}//end class
