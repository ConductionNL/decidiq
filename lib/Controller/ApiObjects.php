<?php

/**
 * Decidiq Api Objects
 *
 * Reads and writes the OpenRegister objects behind ApiController's public
 * REST resources: one object by id, and a save that tells an RBAC refusal
 * apart from any other failure.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;

/**
 * Object access for the public REST API.
 *
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1
 */
final class ApiObjects {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container holding OpenRegister's ObjectService.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * One object's serialised data, or null when OpenRegister has no such object.
	 *
	 * @param string $id     The object id.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1
	 */
	public function find(string $id, string $schema): ?array {
		try {
			$entity = $this->objectService()->find(id: $id, options: (new RegisterOptions())->find(schema: $schema));
		} catch (DoesNotExistException) {
			// OpenRegister throws for an id it has in no table: an unknown id is
			// Not Found, as a null result is, not a server error.
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $entity->jsonSerialize();
	}//end find()

	/**
	 * Save an object: the stored object, or the message of an RBAC refusal.
	 *
	 * @param array<string, mixed> $body   The object data.
	 * @param string               $schema The schema slug.
	 * @param string|null          $id     The object id, null to create.
	 *
	 * @return array{stored?: mixed, refused?: string} Either the stored object or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-2
	 */
	public function save(array $body, string $schema, ?string $id): array {
		try {
			return [
				'stored' => $this->objectService()->saveObject(
					object: $body,
					options: (new RegisterOptions())->save(schema: $schema, uuid: $id)
				),
			];
		} catch (NotAuthorizedException $e) {
			// OpenRegister's RBAC refused the acting user (a governance body
			// they may not change): that is a 403, not a malformed request.
			return ['refused' => $e->getMessage()];
		}
	}//end save()

	/**
	 * OpenRegister's ObjectService, looked up per call.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1
	 */
	public function objectService(): mixed {
		return $this->container->get(id: 'OCA\\OpenRegister\\Service\\ObjectService');
	}//end objectService()
}//end class
