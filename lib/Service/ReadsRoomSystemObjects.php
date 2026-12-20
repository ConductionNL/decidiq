<?php

/**
 * Decidiq ReadsRoomSystemObjects
 *
 * The two system-context reads the room-system services share: one object by
 * id, and the objects of a schema that match some filters.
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
 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Throwable;

/**
 * Reads for a class that holds `$objects` and a `REGISTER` constant.
 *
 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md
 */
trait ReadsRoomSystemObjects {
	/**
	 * One object as an array with its `id`, or null when it does not exist.
	 *
	 * @param string $id     The object UUID.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null The object.
	 *
	 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md
	 */
	private function find(string $id, string $schema): ?array {
		if ($id === '') {
			return null;
		}

		$entity = $this->findEntity(id: $id, schema: $schema);
		if ($entity === null) {
			return null;
		}

		return ['id' => (string)$entity->getUuid()] + $entity->getObject();
	}//end find()

	/**
	 * The stored object, or null when it does not exist or cannot be read.
	 *
	 * @param string $id     The object UUID.
	 * @param string $schema The schema slug.
	 *
	 * @return object|null The object entity.
	 *
	 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md
	 */
	private function findEntity(string $id, string $schema): ?object {
		try {
			return $this->objects->find(
				id: $id,
				options: new ObjectFindOptions(register: self::REGISTER, schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}
	}//end findEntity()

	/**
	 * The objects of a schema matching the filters, as arrays with their `id`.
	 *
	 * @param array<string, mixed> $filters The register, schema and other filters.
	 * @param int                  $limit   The most objects to read.
	 *
	 * @return list<array<string, mixed>> The objects.
	 *
	 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md
	 */
	private function rowsLimited(array $filters, int $limit): array {
		$found = $this->objects->findAll(
			config: ['filters' => (['register' => self::REGISTER] + $filters), 'limit' => $limit],
			_rbac: false,
			_multitenancy: false
		);

		return (new ObjectRows())->rowsOf(found: $found);
	}//end rowsLimited()
}//end trait
