<?php

/**
 * Decidiq Selection Category Reader
 *
 * Reads the Selectielijst category of an archival dossier: the dossier's own
 * category when the schema's archive block points at a property for it
 * (`classificationProperty`) and the dossier sets one, otherwise the schema's
 * `archive.classification`, each matched against the rows the register ships
 * under `components.selectionLists`. OpenRegister reads the same keys when it
 * resolves a dossier's retention, so decidiq never keeps a second copy.
 *
 * @category Service
 * @package  OCA\Decidiq\Service\Records
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service\Records;

use OCA\Decidiq\Service\SettingsService;

/**
 * The Selectielijst category of a schema, as the merged register declares it.
 *
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
 */
class SelectionCategoryReader {
	/**
	 * Keep and transfer to the archive.
	 */
	public const KEEP = 'bewaren';

	/**
	 * Destroy when the retention period has passed.
	 */
	public const DESTROY = 'vernietigen';

	/**
	 * The archive block key that names the property holding an object's own
	 * category, the pointer OpenRegister's per-object override reads
	 * (openregister#4261).
	 */
	public const POINTER = 'classificationProperty';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings The merged register
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
	 */
	public function __construct(
		private readonly SettingsService $settings,
	) {
	}//end __construct()

	/**
	 * The category a schema is archived under, with its Selectielijst row.
	 *
	 * @param string $schemaKey The schema's key in the register, for example ArchivalDossier
	 *
	 * @return array{category: string, action: string, retentionYears: int|null, description: string}|null
	 *         Null when the schema names no category, or a category the register ships no row for
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
	 */
	public function forSchema(string $schemaKey): ?array {
		$config = $this->settings->mergedRegisterConfig();
		$archive = ($config['components']['schemas'][$schemaKey]['archive'] ?? []);
		if (is_array($archive) === false || ($archive['enabled'] ?? false) !== true) {
			return null;
		}

		$category = (string)($archive['classification'] ?? '');
		if ($category === '') {
			return null;
		}

		return $this->row(rows: ($config['components']['selectionLists'] ?? []), category: $category);
	}//end forSchema()

	/**
	 * The category one object is archived under: its own category when its
	 * schema points at one (`archive.classificationProperty`) and the register
	 * ships a row for it, otherwise the schema's. This is the one place decidiq
	 * decides a dossier's category; OpenRegister reads the same pointer.
	 *
	 * @param string               $schemaKey The schema's key in the register, for example ArchivalDossier
	 * @param array<string, mixed> $object    The object
	 *
	 * @return array{category: string, action: string, retentionYears: int|null, description: string, overridden: bool}|null
	 *         Null when neither the object nor its schema names a category with a row
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
	 */
	public function forObject(string $schemaKey, array $object): ?array {
		$schemaRow = $this->forSchema(schemaKey: $schemaKey);
		$property = $this->overrideProperty(schemaKey: $schemaKey);
		$own = $this->ownCategory(object: $object, property: $property);
		$ownRow = $this->overrideRow(own: $own, schemaRow: $schemaRow);
		if ($ownRow !== null) {
			return $ownRow + ['overridden' => true];
		}

		if ($schemaRow === null) {
			return null;
		}

		return $schemaRow + ['overridden' => false];
	}//end forObject()

	/**
	 * The row of an object's own category when it differs from the schema's.
	 *
	 * @param string                    $own       The object's own category, '' when none
	 * @param array<string, mixed>|null $schemaRow The schema's row
	 *
	 * @return array{category: string, action: string, retentionYears: int|null, description: string}|null
	 */
	private function overrideRow(string $own, ?array $schemaRow): ?array {
		if ($own === '' || $own === ($schemaRow['category'] ?? null)) {
			return null;
		}

		return $this->row(rows: ($this->settings->mergedRegisterConfig()['components']['selectionLists'] ?? []), category: $own);
	}//end overrideRow()

	/**
	 * The category an object names itself under the given property, '' when it names none.
	 *
	 * @param array<string, mixed> $object   The object
	 * @param string|null          $property The property that holds the category, if any
	 *
	 * @return string
	 */
	private function ownCategory(array $object, ?string $property): string {
		if ($property === null || is_string($object[$property] ?? null) === false) {
			return '';
		}

		return $object[$property];
	}//end ownCategory()

	/**
	 * The property a schema names for an object's own category, or null when it names none.
	 *
	 * @param string $schemaKey The schema's key in the register
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
	 */
	public function overrideProperty(string $schemaKey): ?string {
		$archive = ($this->settings->mergedRegisterConfig()['components']['schemas'][$schemaKey]['archive'] ?? []);
		$property = null;
		if (is_array($archive) === true) {
			$property = ($archive[self::POINTER] ?? null);
		}

		if (is_string($property) === false || $property === '') {
			return null;
		}

		return $property;
	}//end overrideProperty()

	/**
	 * Whether the register ships a usable Selectielijst row for a category.
	 *
	 * @param string $category The category
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
	 */
	public function isKnown(string $category): bool {
		return $this->row(rows: ($this->settings->mergedRegisterConfig()['components']['selectionLists'] ?? []), category: $category) !== null;
	}//end isKnown()

	/**
	 * The Selectielijst row of a category, or null when the register ships none.
	 *
	 * @param mixed  $rows     The register's selectionLists
	 * @param string $category The category
	 *
	 * @return array{category: string, action: string, retentionYears: int|null, description: string}|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
	 */
	private function row(mixed $rows, string $category): ?array {
		if (is_array($rows) === false) {
			return null;
		}

		foreach ($rows as $row) {
			if ($this->isCategory(row: $row, category: $category) === true) {
				return $this->shaped(row: $row, category: $category);
			}
		}

		return null;
	}//end row()

	/**
	 * A matching selection row as the reader's shape, or null for an unknown action.
	 *
	 * @param array<mixed> $row      The stored row
	 * @param string       $category The category it matched
	 *
	 * @return array{category: string, action: string, retentionYears: int|null, description: string}|null
	 */
	private function shaped(array $row, string $category): ?array {
		$action = (string)($row['action'] ?? '');
		if (in_array($action, [self::KEEP, self::DESTROY], true) === false) {
			return null;
		}

		return [
			'category' => $category,
			'action' => $action,
			'retentionYears' => $this->yearsOf(row: $row),
			'description' => (string)($row['description'] ?? ''),
		];
	}//end shaped()

	/**
	 * Whether a stored row is an array for the given category.
	 *
	 * @param mixed  $row      The stored row
	 * @param string $category The category looked for
	 *
	 * @return bool True when it matches
	 */
	private function isCategory(mixed $row, string $category): bool {
		return is_array($row) === true && (string)($row['category'] ?? '') === $category;
	}//end isCategory()

	/**
	 * The retention in whole years, or null when none is stored.
	 *
	 * @param array<mixed> $row The stored row
	 *
	 * @return int|null The years
	 */
	private function yearsOf(array $row): ?int {
		if (is_int($row['retentionYears'] ?? null) === true) {
			return $row['retentionYears'];
		}

		return null;
	}//end yearsOf()
}//end class
