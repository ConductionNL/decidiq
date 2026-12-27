<?php

/**
 * Ratification Rows
 *
 * Stateless readers over the rows OpenRegister hands back (entities or arrays):
 * ids, relation references, result envelopes and a decision's stage scan. Kept
 * apart from UrgentRatificationService so that class holds only the writes.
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
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-004-mandatory-ratification-stage-is-auto-appended
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Stateless row readers for the ratification writes.
 *
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-004-mandatory-ratification-stage-is-auto-appended
 */
final class RatificationRows {

	/**
	 * A decision's ratifying stage if it has one, and the highest sequence among its stages.
	 *
	 * @param array<int, array<string, mixed>> $stages The decision's stages.
	 *
	 * @return array{ratifying: array<string, mixed>|null, last: int}
	 */
	public function stageScan(array $stages): array {
		$last = 0;
		foreach ($stages as $stage) {
			if (($stage['stageType'] ?? '') === 'ratifying') {
				return ['ratifying' => $stage, 'last' => $last];
			}

			$last = max($last, (int)($stage['sequence'] ?? 0));
		}

		return ['ratifying' => null, 'last' => $last];
	}//end stageScan()

	/**
	 * A findAll result as a list of arrays.
	 *
	 * @param mixed $result The result: a list, or an envelope with `results`.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function rows(mixed $result): array {
		if (is_array($result) === true && isset($result['results']) === true && is_array($result['results']) === true) {
			$result = $result['results'];
		}

		$rows = [];
		foreach ((array)$result as $item) {
			$rows[] = $this->rowOf(value: $item);
		}

		return $rows;
	}//end rows()

	/**
	 * An object entity or array as an array.
	 *
	 * @param mixed $value The entity or array.
	 *
	 * @return array<string, mixed>
	 */
	public function rowOf(mixed $value): array {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		return (array)$value;
	}//end rowOf()

	/**
	 * An object without its `@self` metadata, ready to save back.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return array<string, mixed>
	 */
	public function withoutMeta(array $row): array {
		unset($row['@self']);
		return $row;
	}//end withoutMeta()

	/**
	 * An object's uuid: `@self.id`, else `id`, else `uuid`.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return string
	 */
	public function idOf(array $row): string {
		foreach ([($row['@self']['id'] ?? null), ($row['id'] ?? null), ($row['uuid'] ?? null)] as $candidate) {
			if (is_scalar($candidate) === true && (string)$candidate !== '') {
				return (string)$candidate;
			}
		}

		return '';
	}//end idOf()

	/**
	 * A relation value (uuid or `{id}`) as a uuid string.
	 *
	 * @param mixed $value The relation value.
	 *
	 * @return string
	 */
	public function refOf(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? null);
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end refOf()
}//end class
