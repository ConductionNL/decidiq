<?php
/**
 * Decidiq SystemRepairStep.
 *
 * The shared shape of every one-shot OpenRegister copy migration: the three
 * injected services, the logger the legacy-row traits report through, and a
 * `run()` that hands the step's own `migrateAll()` to SystemMigrationRunner
 * (OpenRegister availability check, system actor, fail soft).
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
 * A repair step that copies OpenRegister objects as the system actor.
 *
 * A subclass supplies `getName()` and `migrateAll()`; this class owns the
 * wiring every copy migration used to repeat.
 *
 * @spec exclude Shared wiring for the copy migrations; each subclass's migrateAll() carries its own spec anchor.
 *
 * @psalm-api Reached through IRepairStep, so psalm sees no caller of its public methods.
 */
abstract class SystemRepairStep implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Reports whether OpenRegister is usable.
	 * @param ContainerInterface       $container       Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface          $logger          Records what was migrated.
	 *
	 * @return void
	 */
	public function __construct(
		protected readonly SettingsServiceInterface $settingsService,
		protected readonly ContainerInterface $container,
		protected readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The logger the shared legacy-row reads report through.
	 *
	 * @return LoggerInterface The logger.
	 *
	 * @spec exclude Trait accessor; exposes an already-injected dependency.
	 */
	protected function migrationLogger(): LoggerInterface {
		return $this->logger;

	}//end migrationLogger()

	/**
	 * Run the copy.
	 *
	 * 🔴 FAIL SOFT. A repair step that throws fails the whole `occ upgrade`;
	 * SystemMigrationRunner turns every failure into a warning.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec exclude Delegates to the subclass's migrateAll(), which carries the spec anchor.
	 */
	#[Override]
	public function run(IOutput $output): void {
		$runner = new SystemMigrationRunner(settingsService: $this->settingsService, container: $this->container);
		$runner->run(output: $output, migrateAll: $this->migrateAll(...));

	}//end run()

	/**
	 * Copy everything this step migrates.
	 *
	 * @param object  $objectService The OR ObjectService.
	 * @param IOutput $output        Progress reporting.
	 *
	 * @return void
	 */
	abstract protected function migrateAll(object $objectService, IOutput $output): void;
}//end class
