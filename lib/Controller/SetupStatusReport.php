<?php
/**
 * Decidiq setup status report.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\SeedProfileServiceInterface;
use OCP\IAppConfig;

/**
 * The document GET /api/setup/status answers, also carried in the page's initial state.
 *
 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
 */
class SetupStatusReport {
	/**
	 * Setup contract version; matches manifest.setup.version.
	 *
	 * @var integer
	 */
	public const SETUP_VERSION = 1;

	/**
	 * App-config key recording that the demo-data step was dealt with.
	 *
	 * @var string
	 */
	public const DEMO_DECIDED_KEY = 'demo_data_decided';

	/**
	 * App-config key holding the example sets the operator picked.
	 *
	 * @var string
	 */
	public const PROFILE_KEY = 'example_profile';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                  $appConfig    App config the step state is read from.
	 * @param SeedProfileServiceInterface $seedProfiles Lists the example sets.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly SeedProfileServiceInterface $seedProfiles,
	) {

	}//end __construct()

	/**
	 * The example-set ids the operator picked, in order.
	 *
	 * Stored as a comma-separated list so `occ config:app:get decidiq example_profile` stays readable.
	 *
	 * @return array<int, string> The picked ids, empty when nothing is picked.
	 *
	 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
	 */
	public function pickedProfiles(): array {
		$stored = $this->appConfig->getValueString(AppIdentity::APP_ID, self::PROFILE_KEY, '');
		if ($stored === '') {
			return [];
		}

		return array_values(array_filter(array_map('trim', explode(',', $stored))));

	}//end pickedProfiles()

	/**
	 * Per-step setup status for the wizard.
	 *
	 * `completed` is deliberately TRUE: this app declares no REQUIRED step, so setup never gates the app.
	 * Every manifest step is reported so the wizard can stop asking once it has an answer.
	 *
	 * @return array<string, mixed> The status document.
	 *
	 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
	 */
	public function payload(): array {
		$picked      = $this->pickedProfiles();
		$demoDecided = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, '') !== '';

		return [
			'version'   => self::SETUP_VERSION,
			'completed' => true,
			'profiles'  => $this->seedProfiles->listChoices(),
			// Exactly the ids of `manifest.setup.steps`: a step the server never reports stays open.
			'steps'     => [
				'welcome'     => ['done' => true],
				'example-set' => ['done' => ($demoDecided === true || $picked !== [])],
				'done'        => ['done' => true],
			],
		];

	}//end payload()
}//end class
