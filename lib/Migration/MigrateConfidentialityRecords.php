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

use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Renames the confidentiality records into plain words.
 *
 * @spec openspec/specs/confidentiality-in-plain-words/spec.md
 */
class MigrateConfidentialityRecords implements IRepairStep {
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
		return 'Copy Decidiq confidentiality records onto schemas named in plain words';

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
	 * @spec openspec/specs/confidentiality-in-plain-words/spec.md#requirement-existing-restrictions-are-carried-across
	 */
	#[Override]
	public function run(IOutput $output): void {
		$runner = new SystemMigrationRunner(settingsService: $this->settingsService, container: $this->container);
		$runner->run(output: $output, migrateAll: $this->migrateAll(...));
	}//end run()
}//end class
