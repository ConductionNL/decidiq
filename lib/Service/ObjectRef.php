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
}//end class
