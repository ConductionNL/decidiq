<?php

/**
 * Object Ref
 *
 * Reads a stored reference to another object, whether it was saved as a plain
 * id or as an object carrying one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * A reference's id, whether stored as a string, a number or an object.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
final class ObjectRef {
	/**
	 * A reference's id, whether stored as a string or as an object.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string The id, or '' when there is none.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function idOf(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['@self']['id'] ?? null));
		}

		if (is_string($value) === true || is_int($value) === true) {
			return trim((string)$value);
		}

		return '';
	}//end idOf()

	/**
	 * Read an object's id out of either shape OpenRegister returns (`id` or `@self.id`).
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null The id, or null when absent.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	public function idOrNull(array $row): ?string {
		$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
		if ($id === '') {
			return null;
		}

		return $id;
	}//end idOrNull()

	/**
	 * Normalise an OpenRegister result entry to a plain property array.
	 *
	 * @param mixed $value An array payload or an entity exposing jsonSerialize()
	 *
	 * @return array<string, mixed> The plain property map
	 *
	 * @spec openspec/changes/archive/2026-06-14-decidesk-contract-decision-hub/tasks.md#phase-2
	 */
	public function arrayOf(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return (array)$value->jsonSerialize();
	}//end arrayOf()

	/**
	 * The id a reference holds, as a uuid string or an expanded object with
	 * `id` or `uuid`, or null when it holds none. The value is not trimmed.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string|null The id, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-24-insight-decisions-report-by-period-and-body/specs/dashboard/spec.md#requirement-req-drp-001-a-decision-names-the-body-that-took-it
	 */
	public function uuidOrNull(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return $value;
	}//end uuidOrNull()
}//end class
