<?php

/**
 * Decidiq repair step: give older series that bodies share an id per body, then move the meetings
 * of series stored before the series timezone existed.
 *
 * The work lives in {@see \OCA\Decidiq\Service\SeriesIdentityRepair} and
 * {@see \OCA\Decidiq\Service\SeriesTimezoneRepair}. Idempotent: no id is shared after a run, and a
 * repaired series has a timezone and is skipped on a re-run. Registered under <post-migration> only: a
 * fresh install has no series yet.
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 */

declare(strict_types=1);

namespace OCA\Decidiq\Migration;

use OCA\Decidiq\Kernel\Contracts\SeriesTimezoneRepairInterface;
use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Decidiq\Service\SeriesIdentityRepair;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Moves the draft and scheduled meetings of older series to their local start time. Idempotent.
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 *
 * @psalm-api Reached through IRepairStep, so psalm sees no caller of its public methods.
 */
class RepairSeriesTimezones implements IRepairStep {

	/**
	 * Constructor. The repair service is resolved lazily so `occ upgrade` does not fail without OpenRegister.
	 *
	 * @param SettingsServiceInterface $settingsService Reports whether OpenRegister is usable.
	 * @param ContainerInterface       $container       Resolves the repair service and OR's ObjectService.
	 * @param LoggerInterface          $logger          Records a skipped repair.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name, as `occ upgrade` prints it.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
	 */
	#[Override]
	public function getName(): string {
		return 'Split older Decidiq series that bodies share and move their upcoming meetings to their local start time';
	}//end getName()

	/**
	 * Run the repair as the system, so every series is reached.
	 *
	 * @param IOutput $output Where progress is reported.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			$output->info('OpenRegister unavailable, no series to repair.');
			return;
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$identityRepair = $this->container->get(SeriesIdentityRepair::class);
			$repairService = $this->container->get(SeriesTimezoneRepairInterface::class);
		} catch (Throwable $e) {
			$output->warning('Could not resolve the series timezone repair: ' . $e->getMessage());
			return;
		}

		try {
			$renamed = $objectService->runAsSystem(static fn (): int => (int)$identityRepair->repair());
			$output->info(sprintf('Gave %d meeting(s) of a series that bodies shared the series id of their own body.', (int)$renamed));
			$moved = $objectService->runAsSystem(static fn (): int => (int)$repairService->repair());
			$output->info(sprintf('Moved %d upcoming meeting(s) to their series local start time.', (int)$moved));
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: series timezone repair skipped', ['exception' => $e->getMessage()]);
			$output->warning('Series timezone repair skipped: ' . $e->getMessage());
		}
	}//end run()
}//end class
