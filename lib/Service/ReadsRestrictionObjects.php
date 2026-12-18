<?php

/**
 * Decidiq ReadsRestrictionObjects
 *
 * The object read the confidentiality services share: an object's data by id.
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
 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-004-opheffing-workflow-routing-into-the-normal-publication-machinery
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Listener\EntityPayloadReader;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * The read for a class that holds `$objectService`.
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-004-opheffing-workflow-routing-into-the-normal-publication-machinery
 */
trait ReadsRestrictionObjects {
	/**
	 * An object's data, or null when it does not exist (or, as the caller, cannot be read).
	 *
	 * @param string                                $id     The object id.
	 * @param array{schema: string, asCaller: bool} $source The schema slug and whether to read as the caller (true) or the system.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-004-opheffing-workflow-routing-into-the-normal-publication-machinery
	 */
	private function loadObject(string $id, array $source): ?array {
		$entity = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: 'decidiq', schema: $source['schema']),
			_rbac: $source['asCaller'],
			_multitenancy: $source['asCaller']
		);
		if ($entity === null) {
			return null;
		}

		return (new EntityPayloadReader())->payloadOf(entity: $entity);
	}//end loadObject()
}//end trait
