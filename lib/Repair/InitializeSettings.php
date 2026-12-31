<?php

/**
 * Decidiq Initialize Settings Repair Step
 *
 * Repair step that initializes Decidiq register and schemas on install/upgrade.
 *
 * @category Repair
 * @package  OCA\Decidiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p1-schemas-and-data-model/tasks.md#task-3
 * @spec openspec/changes/archive/2026-05-11-p1-crud-operations/tasks.md#task-2.1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Repair;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repair step that initializes Decidiq configuration via SettingsService.
 *
 * @spec openspec/changes/archive/2026-05-11-p1-schemas-and-data-model/tasks.md#task-3
 * @spec openspec/changes/archive/2026-05-11-p1-crud-operations/tasks.md#task-2.1
 *
 * @psalm-api Reached through IRepairStep, so psalm sees no caller of its public methods.
 */
class InitializeSettings implements IRepairStep {
	/**
	 * Constructor for InitializeSettings.
	 *
	 * @param SettingsServiceInterface $settingsService The settings service
	 * @param IAppConfig $appConfig The app config
	 * @param LoggerInterface $logger The logger interface
	 *
	 * @return void
	 */
	public function __construct(
		private SettingsServiceInterface $settingsService,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-05-11-p1-schemas-and-data-model/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 */
	#[Override]
	public function getName(): string {
		return 'Initialize Decidiq register and schemas via ConfigurationService';
	}//end getName()

	/**
	 * Run the repair step to initialize Decidiq configuration.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p1-schemas-and-data-model/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 */
	#[Override]
	public function run(IOutput $output): void {
		$output->info('Initializing Decidiq configuration...');

		$this->ensureVoterTokenSecret(output: $output);

		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			$output->warning(
				'OpenRegister is not installed or enabled. Skipping auto-configuration.'
			);
			$this->logger->warning(
				'Decidiq: OpenRegister not available, skipping register initialization'
			);
			return;
		}

		$this->importConfiguration(output: $output);
	}//end run()

	/**
	 * Make sure the voter token secret exists, and is flagged sensitive.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function ensureVoterTokenSecret(IOutput $output): void {
		// Ensure voter_token_secret is initialized exactly once, at install/upgrade time,
		// to prevent a concurrent first-call race in VotingService::voterTokenSecret().
		//
		// The namespace below is AppIdentity::APP_ID rather than a literal. It used to
		// be the bare string 'decidesk', which is the app-config namespace and NOT the
		// (frozen) OpenRegister register slug — two different `'decidesk'` literals that
		// grep cannot tell apart. Left as a literal it would read and write the secret
		// under the pre-rename namespace while VotingService looked for it under the new
		// one, so this step would keep "finding" a secret the rest of the app cannot see.
		// MigrateAppConfigKeys runs BEFORE this step precisely so the copied value is
		// already here and no fresh key is minted over it.
		if ($this->appConfig->getValueString(AppIdentity::APP_ID, 'voter_token_secret', '') === '') {
			// The `sensitive: true` flag below is required: this is the HMAC key that
			// signs voting tokens and mail-reply links. Without the flag it is stored as
			// an ordinary appconfig string, so it prints in cleartext in `occ config:list`
			// and every support dump that feeds. Anyone who reads it can forge a vote.
			$this->appConfig->setValueString(
				AppIdentity::APP_ID,
				'voter_token_secret',
				bin2hex(random_bytes(32)),
				sensitive: true
			);
			$output->info('Generated voter_token_secret for Decidiq.');
		}

		// Re-flag a token stored before this release: flagging the WRITE path only fixes
		// new installs, and nobody regenerates the key. `updateSensitive()` re-encrypts
		// the existing row at rest and redacts it from CLI output in place.
		if ($this->appConfig->getValueString(AppIdentity::APP_ID, 'voter_token_secret', '') !== '') {
			try {
				$this->appConfig->updateSensitive(AppIdentity::APP_ID, 'voter_token_secret', true);
			} catch (Throwable $e) {
				// Never fatal — leaving it as-is is the pre-existing state, not a regression.
				$output->warning('Could not flag voter_token_secret as sensitive: ' . $e->getMessage());
			}
		}
	}//end ensureVoterTokenSecret()

	/**
	 * Import the register configuration and report how that went.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p1-schemas-and-data-model/tasks.md#task-3
	 */
	private function importConfiguration(IOutput $output): void {
		try {
			$result = $this->settingsService->loadConfiguration();

			if ($result['success'] === true) {
				$version = ($result['version'] ?? 'unknown');
				$output->info(
					'Decidiq configuration imported successfully (version: ' . $version . ')'
				);
				return;
			}

			$message = ($result['message'] ?? 'unknown error');
			$output->warning(
				'Decidiq configuration import issue: ' . $message
			);
		} catch (Throwable $e) {
			$output->warning('Could not auto-configure Decidiq: ' . $e->getMessage());
			$this->logger->error(
				'Decidiq initialization failed',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end importConfiguration()
}//end class
