<?php

/**
 * The pure rules over a governing document's version chain.
 *
 * @category Service
 * @package  OCA\Decidiq\Service\GoverningDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service\GoverningDocument;

use OCA\Decidiq\Exception\GoverningDocumentVersionRefusedException;
use OCA\Decidiq\Service\GoverningDocumentConsolidationService;

/**
 * In-force resolution, the seal, trace, numbering and activation-order rules, and the public payload.
 *
 * Reads no storage: it works on the versions it is handed.
 *
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 */
class GoverningDocumentRules {

	/**
	 * The sealed fields that hold a date.
	 *
	 * @var string[]
	 */
	private const DATE_FIELDS = ['effectiveDate', 'deedDate'];

	/**
	 * The sealed fields that hold a reference.
	 *
	 * @var string[]
	 */
	private const REFERENCE_FIELDS = ['document', 'determinedBy'];

	/**
	 * Refuse a change to a frozen field of a version that is already sealed.
	 *
	 * The state may still move on (in effect to replaced or lapsed) and an
	 * expiry date or a note may still be set; a correction is a new version.
	 *
	 * @param array<string, mixed> $before The version as stored.
	 * @param array<string, mixed> $after  The version about to be saved.
	 *
	 * @return void
	 *
	 * @throws GoverningDocumentVersionRefusedException When it is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function assertSealedUnchanged(array $before, array $after): void {
		if ($this->isSealed(version: $before) === false) {
			return;
		}

		foreach (GoverningDocumentConsolidationService::SEALED_FIELDS as $field) {
			if ($this->comparable(field: $field, value: ($before[$field] ?? null)) !== $this->comparable(field: $field, value: ($after[$field] ?? null))) {
				throw new GoverningDocumentVersionRefusedException(
					message: 'The version was not saved: version ' . (string)($before['versionNumber'] ?? '?')
						. ' is in effect and sealed, so its ' . $field . ' cannot change. Record the correction as a new version.'
				);
			}
		}
	}//end assertSealedUnchanged()

	/**
	 * The version in force on a date, among a document's versions.
	 *
	 * @param array<int, array<string, mixed>> $versions The document's versions.
	 * @param string                           $date     The date, Y-m-d.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function resolveInForce(array $versions, string $date): ?array {
		$latest = $this->latestSealedOn(versions: $versions, date: $date);
		if ($latest === null || $this->endedBy(version: $latest, date: $date) === true) {
			return null;
		}

		return $latest;
	}//end resolveInForce()

	/**
	 * The sealed version with the latest effective date on or before a date.
	 *
	 * @param array<int, array<string, mixed>> $versions The document's versions.
	 * @param string                           $date     The date, Y-m-d.
	 *
	 * @return array<string, mixed>|null
	 */
	private function latestSealedOn(array $versions, string $date): ?array {
		$latest = null;
		$latestDate = '';
		foreach ($versions as $version) {
			$effective = $this->sealedEffectiveDate(version: $version);
			if ($this->isLater(effective: $effective, date: $date, latestDate: $latestDate) === true) {
				$latest     = $version;
				$latestDate = $effective;
			}
		}

		return $latest;
	}//end latestSealedOn()

	/**
	 * Whether a sealed effective date is on or before the date and later than the best so far.
	 *
	 * @param string $effective  The version's effective date.
	 * @param string $date       The date asked about.
	 * @param string $latestDate The best effective date so far, '' when none.
	 *
	 * @return bool
	 */
	private function isLater(string $effective, string $date, string $latestDate): bool {
		return $effective !== '' && $effective <= $date && $effective > $latestDate;
	}//end isLater()

	/**
	 * A sealed version's effective date, or '' for an unsealed or undated one.
	 *
	 * @param array<string, mixed> $version The version.
	 *
	 * @return string The date, Y-m-d.
	 */
	private function sealedEffectiveDate(array $version): string {
		if ($this->isSealed(version: $version) === false) {
			return '';
		}

		return $this->date(value: ($version['effectiveDate'] ?? null));
	}//end sealedEffectiveDate()

	/**
	 * Whether a version no longer holds on a date: it expired, or it lapsed without an expiry date.
	 *
	 * @param array<string, mixed> $version The version.
	 * @param string               $date    The date, Y-m-d.
	 *
	 * @return bool
	 */
	private function endedBy(array $version, string $date): bool {
		$expiry = $this->date(value: ($version['expiryDate'] ?? null));
		if ($expiry !== '') {
			return $expiry <= $date;
		}

		return ($version['status'] ?? null) === 'lapsed';
	}//end endedBy()

	/**
	 * Refuse an amendment version without the decision that enacted it.
	 *
	 * Only a document's first, constitutive version may omit it.
	 *
	 * @param array<int, array<string, mixed>> $others  The document's other versions.
	 * @param array<string, mixed>             $version The version about to be saved.
	 *
	 * @return void
	 *
	 * @throws GoverningDocumentVersionRefusedException When it is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function assertTraced(array $others, array $version): void {
		if ($this->reference(value: ($version['determinedBy'] ?? null)) !== '') {
			return;
		}

		foreach ($others as $other) {
			if ($this->isSealed(version: $other) === true && $this->precedes(other: $other, version: $version) === true) {
				throw new GoverningDocumentVersionRefusedException(
					message: 'The version was not saved: this document already has a version in effect, '
						. 'so an amendment must name the decision that enacted it (determinedBy).'
				);
			}
		}
	}//end assertTraced()

	/**
	 * Whether another version comes before this one in the document's numbering.
	 *
	 * Only an earlier sealed version makes this one an amendment: the
	 * constitutive first version stays untraced when a later version seals,
	 * and moves on to replaced or lapsed without naming a decision. Without
	 * two version numbers to compare, the other version counts as earlier.
	 *
	 * @param array<string, mixed> $other   Another version of the document.
	 * @param array<string, mixed> $version The version about to be saved.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register/specs/governing-documents-register/spec.md#requirement-req-gdr-002-governingdocumentversie-traced-to-its-enacting-decision
	 */
	private function precedes(array $other, array $version): bool {
		$theirs = ($other['versionNumber'] ?? null);
		$mine   = ($version['versionNumber'] ?? null);
		if (is_numeric($theirs) === false || is_numeric($mine) === false) {
			return true;
		}

		return (int)$theirs < (int)$mine;
	}//end precedes()

	/**
	 * Refuse a version number the document already has.
	 *
	 * @param array<int, array<string, mixed>> $others  The document's other versions.
	 * @param array<string, mixed>             $version The version about to be saved.
	 *
	 * @return void
	 *
	 * @throws GoverningDocumentVersionRefusedException When it is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function assertUniqueNumber(array $others, array $version): void {
		$number = ($version['versionNumber'] ?? null);
		if (is_numeric($number) === false) {
			return;
		}

		foreach ($others as $other) {
			if (is_numeric($other['versionNumber'] ?? null) === true && (int)$other['versionNumber'] === (int)$number) {
				throw new GoverningDocumentVersionRefusedException(
					message: 'The version was not saved: this document already has a version ' . (int)$number . '. Version numbers are unique per document.'
				);
			}
		}
	}//end assertUniqueNumber()

	/**
	 * Refuse sealing a version that does not take effect after the latest sealed one.
	 *
	 * Applies when the version is saved in the sealed `in-effect` state.
	 *
	 * @param array<int, array<string, mixed>> $others  The document's other versions.
	 * @param array<string, mixed>             $version The version about to be saved.
	 *
	 * @return void
	 *
	 * @throws GoverningDocumentVersionRefusedException When it is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function assertActivationOrder(array $others, array $version): void {
		if (($version['status'] ?? null) !== 'in-effect') {
			return;
		}

		$effective = $this->date(value: ($version['effectiveDate'] ?? null));
		if ($effective === '') {
			throw new GoverningDocumentVersionRefusedException(
				message: 'The version was not put in effect: it has no effective date (effectiveDate).'
			);
		}

		foreach ($others as $other) {
			$this->assertAfter(effective: $effective, other: $other);
		}
	}//end assertActivationOrder()

	/**
	 * Refuse an effective date that is not after the one of a sealed version.
	 *
	 * @param string               $effective The effective date of the version going into effect.
	 * @param array<string, mixed> $other     Another version of the document.
	 *
	 * @return void
	 *
	 * @throws GoverningDocumentVersionRefusedException When the other version is sealed and not earlier.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	private function assertAfter(string $effective, array $other): void {
		$sealed = $this->date(value: ($other['effectiveDate'] ?? null));
		if ($this->isSealed(version: $other) === true && $sealed !== '' && $effective <= $sealed) {
			throw new GoverningDocumentVersionRefusedException(
				message: 'The version was not put in effect: its effective date ' . $effective . ' is not after ' . $sealed
					. ', the effective date of version ' . (string)($other['versionNumber'] ?? '?') . ' already in effect.'
			);
		}
	}//end assertAfter()

	/**
	 * A sealed field's value in a form two saves can be compared in.
	 *
	 * @param string $field The field.
	 * @param mixed  $value The stored value.
	 *
	 * @return string
	 */
	private function comparable(string $field, mixed $value): string {
		if (in_array($field, self::REFERENCE_FIELDS, true) === true) {
			return $this->reference(value: $value);
		}

		if (in_array($field, self::DATE_FIELDS, true) === true) {
			return $this->date(value: $value);
		}

		if ($value === null || is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end comparable()

	/**
	 * Whether a version is sealed.
	 *
	 * @param array<string, mixed> $version The version.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function isSealed(array $version): bool {
		return in_array(($version['status'] ?? null), GoverningDocumentConsolidationService::SEALED_STATES, true);
	}//end isSealed()

	/**
	 * A stored date as Y-m-d, or '' when there is none.
	 *
	 * @param mixed $value The stored date.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function date(mixed $value): string {
		if (is_string($value) === false || strlen($value) < 10) {
			return '';
		}

		return substr($value, 0, 10);
	}//end date()

	/**
	 * A row's own id.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The id, or '' when it has none yet.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function idOf(array $row): string {
		return $this->reference(value: ($row['id'] ?? ($row['uuid'] ?? ($row['@self']['id'] ?? null))));
	}//end idOf()

	/**
	 * A reference as a uuid string: a plain id, or an object carrying one.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string The id, or '' when there is none.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? ($value['@self']['id'] ?? null)));
		}

		if (is_string($value) === true) {
			return $value;
		}

		if (is_int($value) === true) {
			return (string)$value;
		}

		return '';
	}//end reference()

}//end class
