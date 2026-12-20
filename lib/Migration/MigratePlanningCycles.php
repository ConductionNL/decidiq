<?php
/**
 * Decidiq MigratePlanningCycles.
 *
 * One-shot, idempotent, resume-safe repair migration for the
 * planning-cycle-in-plain-words change: copies `pc-cyclus`, `cyclus-template`
 * and `cyclus-stap` rows onto schemas named in plain words.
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

use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Renames the planning and control cycle into plain words.
 *
 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md
 */
class MigratePlanningCycles implements IRepairStep {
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
	private const COPY_SUBJECT = 'planning-cycle';

	/**
	 * The words for one row that failed to copy.
	 *
	 * @var string
	 */
	private const COPY_ROW = 'a planning-cycle record';

	/**
	 * The three renames, IN DEPENDENCY ORDER.
	 *
	 * 🔴 ORDER MATTERS. A cycle references its template and a step references its
	 * cycle, so each has to exist and be indexable before the thing that points
	 * at it is written. Templates first, then cycles, then steps.
	 *
	 * @var array<string,string>
	 */
	private const RENAMES = [
		'cyclus-template' => 'planning-cycle-template',
		'pc-cyclus' => 'planning-cycle',
		'cyclus-stap' => 'planning-cycle-step',
	];

	/**
	 * Reference properties, and the LEGACY schema each points at.
	 *
	 * `cyclus` is the one property renamed with its schema, because it was the
	 * one property that was itself Dutch.
	 *
	 * @var array<string, array{schema: string, target: string}>
	 */
	private const REFERENCES = [
		'governanceBody' => ['schema' => 'governance-body', 'target' => 'governanceBody'],
		'handlingCommittee' => ['schema' => 'governance-body', 'target' => 'handlingCommittee'],
		'decisionMakingBody' => ['schema' => 'governance-body', 'target' => 'decisionMakingBody'],
		'template' => ['schema' => 'cyclus-template', 'target' => 'template'],
		'cyclus' => ['schema' => 'pc-cyclus', 'target' => 'cycle'],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface    $settingsService Reports whether OpenRegister is usable.
	 * @param ContainerInterface $container       Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface    $logger          Records what was migrated.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The logger the shared legacy-row reads report through.
	 *
	 * @return LoggerInterface The logger.
	 *
	 * @spec exclude Trait accessor; exposes an already-injected dependency.
	 */
	#[Override]
	protected function migrationLogger(): LoggerInterface {
		return $this->logger;

	}//end migrationLogger()

	/**
	 * Repair-step label.
	 *
	 * @return string The label.
	 *
	 * @spec exclude Trivial repair-step label accessor.
	 */
	#[Override]
	public function getName(): string {
		return 'Copy Decidiq planning and control cycles onto schemas named in plain words';

	}//end getName()

	/**
	 * Run the copy.
	 *
	 * 🔴 FAIL SOFT. A repair step that throws fails the whole `occ upgrade`.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/planning-cycle-in-plain-words/spec.md#requirement-existing-cycles-are-carried-across
	 */
	#[Override]
	public function run(IOutput $output): void {
		$runner = new SystemMigrationRunner(settingsService: $this->settingsService, container: $this->container);
		$runner->run(output: $output, migrateAll: $this->migrateAll(...));
	}//end run()
}//end class
