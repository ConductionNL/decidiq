<?php

/**
 * Decidiq TakenDecisionRecord
 *
 * Applies the record of a decision already taken (such as a ZGW besluit
 * raised by dossiq's BRC) to a decision about to be created.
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
 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Writes a taken decision's known record fields and its `decided` lifecycle.
 *
 * Used by DecisionIntegrationService::createDecision(); holds no state.
 *
 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
 */
final class TakenDecisionRecord {

	/**
	 * The lifecycle of a decision recorded after it was taken.
	 *
	 * @var string
	 */
	private const TAKEN_LIFECYCLE = 'decided';

	/**
	 * Fields a taken decision's record may carry (the BRC besluit's fields
	 * the decision-data body does not already carry).
	 *
	 * @var list<string>
	 */
	private const RECORD_FIELDS = [
		'besluittype',
		'effectiveDate',
		'expiryDate',
		'publicationDate',
		'deliveryDate',
		'responsibleOrganisation',
		'governingBody',
		'background',
	];

	/**
	 * The decision to save, with a taken decision's record applied.
	 *
	 * A record (such as a ZGW besluit) describes a decision already taken: its
	 * known fields are written and the lifecycle is `decided` rather than a
	 * draft. A taken decision carries its date, so a record without one is
	 * refused.
	 *
	 * @param array<string, mixed> $object       The decision built so far
	 * @param array<string, mixed> $decisionData The caller's decision data
	 *
	 * @return array<string, mixed>|null The decision, or null when the record has no date
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 */
	public function apply(array $object, array $decisionData): ?array {
		$record = ($decisionData['record'] ?? null);
		if (is_array($record) === false) {
			return $object;
		}

		if (isset($object['decisionDate']) === false) {
			return null;
		}

		$object = $this->takenRecordFields(record: $record) + $object;
		$object['lifecycle'] = self::TAKEN_LIFECYCLE;

		return $object;
	}//end apply()

	/**
	 * The known fields of a taken decision's record, non-empty values only.
	 *
	 * Unknown keys are dropped, so a caller cannot write provenance, the
	 * lifecycle or any other field through the record.
	 *
	 * @param array<string, mixed> $record The record block from the caller
	 *
	 * @return array<string, string> The fields to write
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 */
	private function takenRecordFields(array $record): array {
		$fields = [];
		foreach (self::RECORD_FIELDS as $field) {
			$value = $record[$field] ?? null;
			if (is_scalar($value) === true && trim((string)$value) !== '') {
				$fields[$field] = trim((string)$value);
			}
		}

		return $fields;
	}//end takenRecordFields()
}//end class
