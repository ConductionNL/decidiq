<?php
/**
 * Decidiq MigrateCommitments.
 *
 * One-shot, idempotent, resume-safe repair migration for the
 * commitment-in-plain-words change: copies `toezegging` rows onto
 * `governance-commitment`.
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
 * Renames the commitment schema into plain words.
 *
 * @spec openspec/specs/commitment-in-plain-words/spec.md
 * @spec openspec/specs/commitment-in-plain-words/spec.md#requirement-existing-commitments-are-carried-across
 */
class MigrateCommitments extends SystemRepairStep {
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
	private const COPY_SUBJECT = 'commitment';

	/**
	 * The words for one row that failed to copy.
	 *
	 * @var string
	 */
	private const COPY_ROW = 'a commitment';

	/**
	 * The one rename this change makes.
	 *
	 * @var array<string,string>
	 */
	private const RENAMES = [
		'toezegging' => 'governance-commitment',
	];

	/**
	 * Reference properties, and the schema each points at.
	 *
	 * No property is renamed: they were all already in plain words. These are
	 * resolved because the target declares `format: uuid` and a SEEDED row holds
	 * a slug, which `saveObject()` rejects outright.
	 *
	 * @var array<string, array{schema: string, target: string}>
	 */
	private const REFERENCES = [
		'directedTo' => ['schema' => 'governance-body', 'target' => 'directedTo'],
		'madeBy' => ['schema' => 'person', 'target' => 'madeBy'],
		'meeting' => ['schema' => 'meeting', 'target' => 'meeting'],
		'agendaItem' => ['schema' => 'agenda-item', 'target' => 'agendaItem'],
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
		return 'Copy Decidiq commitments onto a schema named in plain words';

	}//end getName()
}//end class
