<?php

/**
 * Decidiq Ori Objects
 *
 * Reads the OpenRegister objects behind OriController's public ORI
 * resources, and holds the meeting and agenda-item visibility rule that
 * reads with the same object service.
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
 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\Contracts\OriMeetingVisibilityInterface;
use OCA\Decidiq\Service\OriMeetingVisibility;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;

/**
 * Object access for the public ORI API.
 *
 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
 */
final class OriObjects {

	/**
	 * The meeting and agenda-item rule, built on first use.
	 *
	 * @var OriMeetingVisibilityInterface|null
	 */
	private ?OriMeetingVisibilityInterface $meetingRule = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container holding OpenRegister's ObjectService.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * OpenRegister's ObjectService, looked up per call.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
	 */
	public function objectService(): mixed {
		return $this->container->get(id: 'OCA\\OpenRegister\\Service\\ObjectService');
	}//end objectService()

	/**
	 * One object's serialised data, or null when it is unknown or hidden.
	 *
	 * OpenRegister's published-predicate RBAC hides a future-dated or depublished
	 * payload from an anonymous caller by making find() THROW, not by returning
	 * null. An id we cannot read is not found, so the endpoint never separates
	 * "exists but hidden" from "unknown id".
	 *
	 * @param string $id     The object id.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function find(string $id, string $schema): ?array {
		try {
			$entity = $this->objectService()->find(id: $id, options: new ObjectFindOptions(register: 'decidiq', schema: $schema));
		} catch (DoesNotExistException) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $entity->jsonSerialize();
	}//end find()

	/**
	 * A publication rule's row, or null when the rule has no such object.
	 *
	 * @param callable(): (array<string, mixed>|null) $lookup The rule's lookup.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-mpr-006-the-public-ori-api-returns-public-votes-with-their-voter
	 */
	public function ruledRow(callable $lookup): ?array {
		try {
			return $lookup();
		} catch (DoesNotExistException) {
			return null;
		}
	}//end ruledRow()

	/**
	 * The meeting and agenda-item rule, reading with OpenRegister's object service.
	 *
	 * @return OriMeetingVisibilityInterface
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function meetingRule(): OriMeetingVisibilityInterface {
		if ($this->meetingRule === null) {
			$this->meetingRule = new OriMeetingVisibility(objectService: $this->objectService());
		}

		return $this->meetingRule;
	}//end meetingRule()
}//end class
