<?php
/**
 * Decidiq MigrateConfidentialityRecords.
 *
 * One-shot, idempotent, resume-safe repair migration for the
 * confidentiality-in-plain-words change: copies `geheimhouding-grond` and
 * `geheimhouding` rows onto schemas named in plain words.
 *
 * 🔴 PURELY ADDITIVE. Source rows are never edited or deleted, and every source
 * schema keeps its definition (`active:false`, `hardDelete:false`).
 *
 * @category Migration
 * @package  OCA\Decidiq\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Migration;

use OCP\Migration\IOutput;
use Override;

/**
 * Renames the confidentiality records into plain words.
 *
 * @spec openspec/specs/confidentiality-in-plain-words/spec.md
 * @spec openspec/specs/confidentiality-in-plain-words/spec.md#requirement-existing-restrictions-are-carried-across
 */
class MigrateConfidentialityRecords extends SystemRepairStep {
	use CopiesRenamedRows;

	/**
	 * The decidiq register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * The key recording which source row a copied record came from.
	 *
	 * @var string
	 */
	private const ORIGIN_KEY = 'migratedFromObject';

	/**
	 * The words the shared copy loop logs this migration under.
	 *
	 * @var string
	 */
	private const COPY_SUBJECT = 'confidentiality';

	/**
	 * The words for one row that failed to copy.
	 *
	 * @var string
	 */
	private const COPY_ROW = 'a confidentiality record';

	/**
	 * The two renames, IN DEPENDENCY ORDER.
	 *
	 * 🔴 ORDER MATTERS. A restriction names the ground it was imposed on, so the
	 * grounds have to exist and be indexable before the restrictions that point
	 * at them are written. Otherwise every copied restriction would carry a
	 * reference to the RETIRED ground it came from: readable, plausible, and
	 * joined to the wrong side of the migration.
	 *
	 * @var array<string,string>
	 */
	private const RENAMES = [
		'geheimhouding-grond' => 'confidentiality-ground',
		'geheimhouding' => 'confidentiality-restriction',
	];

	/**
	 * Reference properties, and the LEGACY schema each points at.
	 *
	 * No property is renamed here: they were all already in plain words. Only
	 * `ground` needs retargeting, because the thing it points at moves too.
	 *
	 * @var array<string, array{schema: string, target: string}>
	 */
	private const REFERENCES = [
		'imposedByBody' => ['schema' => 'governance-body', 'target' => 'imposedByBody'],
		'ground' => ['schema' => 'geheimhouding-grond', 'target' => 'ground'],
	];

	/**
	 * Repair-step label.
	 *
	 * @return string The label.
	 *
	 * @spec exclude Trivial repair-step label accessor.
	 */
	#[Override]
	public function getName(): string {
		return 'Copy Decidiq confidentiality records onto schemas named in plain words';

	}//end getName()
}//end class
