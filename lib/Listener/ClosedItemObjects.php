<?php

/**
 * Decidiq Closed Item Objects
 *
 * Reads and writes the agenda items and papers that AgendaItemConfidentialityListener
 * closes, as the system, change agenda-item-confidential-papers.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-003-a-paper-of-a-non-public-item-is-not-public
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Object access for AgendaItemConfidentialityListener: load, save and close papers.
 *
 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-003-a-paper-of-a-non-public-item-is-not-public
 */
class ClosedItemObjects {

	/**
	 * The most papers closed for one item in one pass.
	 *
	 * @var integer
	 */
	private const PAPER_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads and writes the item and its papers.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-003-a-paper-of-a-non-public-item-is-not-public
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The data of a saved entity.
	 *
	 * @param object $entity The entity.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-004-an-imposed-confidentiality-restriction-closes-the-item
	 */
	public function payloadOf(object $entity): array {
		return (new EntityPayloadReader())->payloadOf(entity: $entity);
	}//end payloadOf()

	/**
	 * Close every paper of a non-public item and give it the item's body and readers.
	 *
	 * @param string              $itemId The agenda item id.
	 * @param array<string,mixed> $item   The agenda item.
	 * @param string              $schema The paper schema slug.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-003-a-paper-of-a-non-public-item-is-not-public
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/tasks.md#task-1-fields-and-read-rules
	 */
	public function closePapers(string $itemId, array $item, string $schema): void {
		if ($itemId === '') {
			return;
		}

		$papers = $this->objectService->findAll(
			config: [
				'filters' => ['register' => 'decidiq', 'schema' => $schema, 'agendaItem' => $itemId],
				'limit'   => self::PAPER_LIMIT,
			],
			_rbac: false,
			_multitenancy: false
		);

		$audience = new ClosedItemAudience();
		foreach ($papers as $paper) {
			$data    = $this->payloadOf(entity: $paper);
			$changes = $audience->closing(paper: $data) + $audience->audience(row: $data, item: $item);
			if ($changes === []) {
				continue;
			}

			$uuid = (string)($paper->getUuid() ?? ($data['id'] ?? ''));
			$this->save(object: array_merge($data, $changes), schema: $schema, uuid: $uuid);
		}
	}//end closePapers()

	/**
	 * Save an object as the system: closing is an invariant, not the saver's choice.
	 *
	 * @param array<string,mixed> $object The object.
	 * @param string              $schema The schema slug.
	 * @param string              $uuid   The object id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#scenario-geheimhouding-imposed-by-the-college
	 */
	public function save(array $object, string $schema, string $uuid): void {
		$this->objectService->saveObject(
			object: $object,
			options: (new RegisterOptions())->save(schema: $schema, uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * Load an object's data, or null when it does not exist.
	 *
	 * @param string $id     The object id.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#scenario-a-paper-added-later
	 */
	public function load(string $id, string $schema): ?array {
		$entity = $this->objectService->find(
			id: $id,
			options: (new RegisterOptions())->find(schema: $schema),
			_rbac: false,
			_multitenancy: false
		);
		if ($entity === null) {
			return null;
		}

		return $this->payloadOf(entity: $entity);
	}//end load()
}//end class
