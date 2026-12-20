<?php

/**
 * Decidiq RequiresReadableRestriction
 *
 * The restriction read the lifting and ratifying services share: the
 * restriction by id, read with the caller's rights, or a 404 refusal.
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

use OCA\Decidiq\Exception\ConfidentialityImposeRefusedException;
use OCP\AppFramework\Http;
use Throwable;

/**
 * Reads for a class that holds `SCHEMA` and a `load()` of its own.
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-004-opheffing-workflow-routing-into-the-normal-publication-machinery
 */
trait RequiresReadableRestriction {
	/**
	 * The restriction, read with the caller's rights.
	 *
	 * @param string $id The restriction.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws ConfidentialityImposeRefusedException With 404.
	 *
	 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-004-opheffing-workflow-routing-into-the-normal-publication-machinery
	 */
	private function readable(string $id): array {
		try {
			$restriction = $this->load(id: $id, schema: self::SCHEMA, asCaller: true);
		} catch (Throwable) {
			// OpenRegister answers an object the caller may not read with an exception or with null.
			$restriction = null;
		}

		if ($restriction === null) {
			throw new ConfidentialityImposeRefusedException(message: 'The restriction was not found.', status: Http::STATUS_NOT_FOUND);
		}

		return $restriction;
	}//end readable()
}//end trait
