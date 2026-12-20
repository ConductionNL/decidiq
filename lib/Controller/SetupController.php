<?php
/**
 * Decidiq SetupController.
 *
 * The ADR-042 first-time setup contract, in its smallest honest form:
 *
 *   GET  /api/setup/status            per-step state
 *   POST /api/setup/action/{actionId} run a privileged server-side action
 *
 * The wizard orients, then asks the ONE question a new administrator actually
 * has: which kind of organisation is this for? The answer picks an example set,
 * and the app plants that set and nothing else.
 *
 * It deliberately does not invent further configuration steps: a wizard that
 * asks questions the app does not act on is worse than none.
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
use OCA\Decidiq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * First-time setup wizard endpoints.
 *
 * @spec exclude First-time-setup action dispatch; ADR-042 contract, no per-app behavioural spec.
 */
class SetupController extends Controller {
	/**
	 * Setup contract version; matches manifest.setup.version.
	 *
	 * @var integer
	 */
	private const SETUP_VERSION = 1;

	/**
	 * App-config key recording that the demo-data step was DEALT WITH.
	 *
	 * Not "objects exist": an operator who declines has finished the step, and
	 * re-offering the import on every visit would make "no thanks" impossible to
	 * express. Since @conduction/nextcloud-vue 2.21 that also matters visually —
	 * an OUTSTANDING OPTIONAL step opens the wizard over every page
	 * (nextcloud-vue#806), so a step that can never be marked done is a dialog
	 * that never closes.
	 *
	 * @var string
	 */
	private const DEMO_DECIDED_KEY = 'demo_data_decided';

	/**
	 * App-config key holding the example set the operator picked.
	 *
	 * The wizard's `choice` step writes it through `POST /api/setup/config`, and
	 * the `run-action` step that follows reads it back. Two steps rather than
	 * one because `CnSetupWizard::runAction()` posts to
	 * `/api/setup/action/{action}` with no body: an action cannot carry the
	 * answer, so the answer has to be stored before the action runs.
	 *
	 * @var string
	 */
	private const PROFILE_KEY = 'example_profile';

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request      The request.
	 * @param IAppConfig         $appConfig    Records the operator's answer.
	 * @param LoggerInterface    $logger       Records a failed import.
	 * @param SeedProfileServiceInterface $seedProfiles Lists and imports the example sets.
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly SeedProfileServiceInterface $seedProfiles,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * A refusal in the reader's language.
	 *
	 * @param string       $text   The English source, with %s for each parameter.
	 * @param list<string> $params The values for the %s placeholders.
	 *
	 * @return string The translated text, or the source without a translator.
	 */
	private function translate(string $text, array $params=[]): string {
		return ($this->l10n?->t($text, $params) ?? vsprintf($text, $params));
	}//end translate()

	/**
	 * Report per-step setup status for the wizard.
	 *
	 * `completed` is deliberately TRUE: this app declares no REQUIRED step, so
	 * setup must never gate the app. Every manifest step is reported so the
	 * wizard can stop asking once it has an answer.
	 *
	 * @return JSONResponse The status document.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function status(): JSONResponse {
		$picked      = $this->pickedProfiles();
		$demoDecided = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, '') !== '';

		return new JSONResponse(
			data: [
				'version'   => self::SETUP_VERSION,
				'completed' => true,
				'profiles'  => $this->seedProfiles->listChoices(),
				// Exactly the ids of `manifest.setup.steps`: a step the server
				// never reports stays open and reopens the wizard. The cards
				// load themselves (`loadAction`), so there is no load step.
				'steps'     => [
					'welcome'     => ['done' => true],
					'example-set' => ['done' => ($demoDecided === true || $picked !== [])],
					'done'        => ['done' => true],
				],
			]
		);

	}//end status()

	/**
	 * Persist the wizard's `choice` and `config-fields` answers.
	 *
	 * The `CnSetupWizard` contract: a `choice` step POSTs
	 * `{ <configKey>: <value> }` here before it advances.
	 *
	 * @return JSONResponse `{ success, config }`.
	 *
	 * @spec openspec/specs/seed-profiles/spec.md#requirement-record-the-chosen-example-set
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function saveConfig(): JSONResponse {
		// 🔴 ONE NAMED KEY, NEVER A CALLER-SUPPLIED ONE. The body arrives from the
		// browser, and this app's own settings share the appconfig namespace —
		// including `voter_token_secret`, the HMAC key signing every voting token
		// and mail-reply link. Looping over the posted keys would let this
		// endpoint rotate that secret and silently invalidate every outstanding
		// vote link, so the key is written in the source and only its value comes
		// from the request.
		$value = $this->request->getParam(self::PROFILE_KEY);
		if ($value === null) {
			return new JSONResponse(data: ['success' => true, 'config' => []]);
		}

		// The choice step is `multiple`, so the browser posts an ARRAY. A single
		// value still arrives from an older manifest, and from anything that
		// posts this endpoint by hand, so both shapes are read.
		$submitted = [$value];
		if (is_array($value) === true) {
			$submitted = $value;
		}

		$refusal = $this->refuseSubmittedSets(submitted: $submitted);
		if ($refusal !== null) {
			return $refusal;
		}

		$profileIds = $this->withoutNoneBesideASet(profileIds: self::distinctProfiles(submitted: $submitted));
		$stored = implode(',', $profileIds);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::PROFILE_KEY, $stored);

		return new JSONResponse(data: ['success' => true, 'config' => [self::PROFILE_KEY => $stored]]);

	}//end saveConfig()

	/**
	 * The refusal of the first submitted value that is not a string or names
	 * no selectable set, or null when every value is a selectable set.
	 *
	 * @param array<int|string, mixed> $submitted The posted values.
	 *
	 * @return JSONResponse|null The 400 refusal, or null.
	 *
	 * @spec openspec/specs/seed-profiles/spec.md#requirement-record-the-chosen-example-set
	 */
	private function refuseSubmittedSets(array $submitted): ?JSONResponse {
		foreach ($submitted as $candidate) {
			if (is_scalar($candidate) === false) {
				return new JSONResponse(
					data: ['success' => false, 'message' => 'An example set is named by a string.'],
					statusCode: Http::STATUS_BAD_REQUEST,
				);
			}

			if ($this->isSelectableProfile(profileId: (string)$candidate) === false) {
				return new JSONResponse(
					data: ['success' => false, 'message' => $this->translate(text: 'No example set is called "%s".', params: [(string)$candidate])],
					statusCode: Http::STATUS_BAD_REQUEST,
				);
			}
		}

		return null;
	}//end refuseSubmittedSets()

	/**
	 * The submitted sets as ids, each once, in the order first submitted.
	 *
	 * @param array<int|string, mixed> $submitted The posted values, all scalar.
	 *
	 * @return list<string> The ids.
	 *
	 * @spec openspec/specs/seed-profiles/spec.md#requirement-record-the-chosen-example-set
	 */
	private static function distinctProfiles(array $submitted): array {
		$profileIds = [];
		foreach ($submitted as $candidate) {
			if (in_array((string)$candidate, $profileIds, true) === false) {
				$profileIds[] = (string)$candidate;
			}
		}

		return $profileIds;
	}//end distinctProfiles()

	/**
	 * Drop "none" when a set is picked beside it.
	 *
	 * 🔴 "NONE" ALONGSIDE A SET IS A CONTRADICTION, AND THE SET WINS. The cards
	 * are checkboxes, so an operator can tick "None" and then tick a set
	 * without unticking the first. Storing both would leave `load-example-set`
	 * reading "import nothing" and "import the municipality" from one value;
	 * dropping `none` keeps the answer the operator's LAST intent rather than
	 * a state the importer has to guess at.
	 *
	 * @param list<string> $profileIds The picked ids.
	 *
	 * @return list<string> The ids to store.
	 *
	 * @spec openspec/specs/seed-profiles/spec.md#requirement-record-the-chosen-example-set
	 */
	private function withoutNoneBesideASet(array $profileIds): array {
		if (count($profileIds) > 1) {
			return array_values(
				array_filter($profileIds, static fn (string $id): bool => $id !== SeedProfileServiceInterface::NONE_PROFILE)
			);
		}

		return $profileIds;
	}//end withoutNoneBesideASet()

	/**
	 * The example sets the operator picked, in the order they were stored.
	 *
	 * Stored as a comma-separated list rather than JSON so
	 * `occ config:app:get decidiq example_profile` stays readable, and so a
	 * value written before the step accepted several sets still reads back as
	 * the one-element list it is.
	 *
	 * @return array<int, string> The picked ids, empty when nothing is picked.
	 */
	private function pickedProfiles(): array {
		$stored = $this->appConfig->getValueString(AppIdentity::APP_ID, self::PROFILE_KEY, '');
		if ($stored === '') {
			return [];
		}

		return array_values(array_filter(array_map('trim', explode(',', $stored))));

	}//end pickedProfiles()

	/**
	 * Whether a value is one the choice step may legitimately carry.
	 *
	 * @param string $profileId The submitted value.
	 *
	 * @return boolean True when it names a set, or declines one.
	 */
	private function isSelectableProfile(string $profileId): bool {
		if ($profileId === SeedProfileServiceInterface::NONE_PROFILE) {
			return true;
		}

		return $this->seedProfiles->isKnown(profileId: $profileId);

	}//end isSelectableProfile()

	/**
	 * Run a privileged server-side setup action.
	 *
	 * Admin-only by Nextcloud's default for an un-attributed method.
	 *
	 * @param string $actionId One of `load-example-set` | `skip-example-set`.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec exclude Setup action dispatch; ADR-042 contract, no per-app behavioural spec.
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function runAction(string $actionId): JSONResponse {
		if ($actionId === 'load-example-set') {
			return $this->loadExampleSet();
		}

		// DECLINING IS AN ANSWER — see DEMO_DECIDED_KEY.
		//
		// Skipping IS choosing none, so it records that choice as well as the
		// decision: an older runbook may read either key.
		if ($actionId === 'skip-example-set') {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::PROFILE_KEY, SeedProfileServiceInterface::NONE_PROFILE);
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'skipped');

			return new JSONResponse(data: ['success' => true, 'message' => $this->translate(text: 'No example data was loaded.')]);
		}

		return new JSONResponse(
			data: ['success' => false, 'message' => 'Unknown setup action: ' . $actionId],
			statusCode: Http::STATUS_NOT_FOUND,
		);

	}//end runAction()

	/**
	 * Read the example set a card's Load button posted as `dataset`.
	 *
	 * @return string|null The posted id, empty when the body held no scalar,
	 *                     or null when nothing was posted.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function postedProfile(): ?string {
		$posted = $this->request->getParam('dataset');
		if ($posted === null) {
			return null;
		}

		// A non-scalar body names no set; the empty id matches none.
		if (is_scalar($posted) === false) {
			return '';
		}

		return (string)$posted;

	}//end postedProfile()

	/**
	 * Refuse a posted example set id no set answers to.
	 *
	 * @param string $profileId The posted id, empty when it was not a scalar.
	 *
	 * @return JSONResponse|null The refusal, or null when the set is selectable.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function refuseUnknownSet(string $profileId): ?JSONResponse {
		if ($profileId !== '' && $this->isSelectableProfile(profileId: $profileId) === true) {
			return null;
		}

		$named = $profileId;
		if ($profileId === '') {
			$named = 'that';
		}

		return new JSONResponse(
			data: ['success' => false, 'message' => $this->translate(text: 'No example set is called "%s".', params: [$named])],
			statusCode: Http::STATUS_BAD_REQUEST,
		);

	}//end refuseUnknownSet()

	/**
	 * Import the example set a card's Load button posted as `dataset`, or the
	 * stored picks when nothing is posted.
	 *
	 * Reports the FAILURE rather than a quiet success: an operator who asked for
	 * example data and got none must be told, which is why
	 * SeedProfileService::install() throws instead of returning an empty result.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function loadExampleSet(): JSONResponse {
		$profileIds = $this->pickedProfiles();

		// The card's Load button names ONE set in the body. An older wizard
		// posts nothing and relies on the picks stored a step earlier.
		$posted = $this->postedProfile();
		if ($posted !== null) {
			$refusal = $this->refuseUnknownSet(profileId: $posted);
			if ($refusal !== null) {
				return $refusal;
			}

			$profileIds = [$posted];
		}

		// 🔴 NO SILENT DEFAULT. Guessing a set here would plant a municipality
		// into an operator's register because they clicked Run one step early,
		// which is the exact failure this whole change exists to remove.
		if ($profileIds === []) {
			return new JSONResponse(
				data: ['success' => false, 'message' => $this->translate(text: 'Pick an example set first.')],
				statusCode: Http::STATUS_BAD_REQUEST,
			);
		}

		if ($profileIds === [SeedProfileServiceInterface::NONE_PROFILE]) {
			return $this->recordNoExampleData();
		}

		return $this->importExampleSets(profileIds: $profileIds);

	}//end loadExampleSet()

	/**
	 * Record that the operator chose no example data, and close the step.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function recordNoExampleData(): JSONResponse {
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::PROFILE_KEY, SeedProfileServiceInterface::NONE_PROFILE);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'skipped');

		return new JSONResponse(data: ['success' => true, 'message' => $this->translate(text: 'No example data was loaded.')]);
	}//end recordNoExampleData()

	/**
	 * Import each example set in turn and report how much landed.
	 *
	 * 🔴 A PARTIAL IMPORT IS REPORTED AS A FAILURE, NOT AS A SUCCESS WITH A
	 * SMALLER NUMBER. Three sets were asked for; if the second throws, the
	 * operator has a register holding one of them and no reason to think so.
	 * The sets that DID land stay landed, because the import is idempotent by
	 * slug: running the step again finishes the job rather than doubling what
	 * already arrived.
	 *
	 * @param list<string> $profileIds The sets to import.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function importExampleSets(array $profileIds): JSONResponse {
		$objects  = 0;
		$imported = [];
		foreach ($profileIds as $profileId) {
			try {
				$result = $this->seedProfiles->install(profileId: $profileId);
			} catch (Throwable $e) {
				$this->logger->error(
					'Setup load-example-set failed for "' . $profileId . '": ' . $e->getMessage(),
					['app' => AppIdentity::APP_ID, 'exception' => $e]
				);

				return $this->importFailure(error: $e, imported: $imported);
			}

			$objects  += $result['objects'];
			$imported[] = $profileId;
		}

		$this->storeLoadedPicks(imported: $imported);

		return new JSONResponse(
			data: [
				'success' => true,
				'message' => $this->translate(
					text: 'Example objects imported: %s. Example sets: %s.',
					params: [(string)$objects, (string)count($imported)]
				),
			]
		);
	}//end importExampleSets()

	/**
	 * The failure of an import, naming the sets that already landed.
	 *
	 * @param Throwable    $error    Why the import stopped.
	 * @param list<string> $imported The sets imported before it stopped.
	 *
	 * @return JSONResponse `{ success: false, message }` with status 500.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function importFailure(Throwable $error, array $imported): JSONResponse {
		$partial = '';
		if ($imported !== []) {
			$partial = ' ' . $this->translate(text: 'Already imported: %s.', params: [implode(', ', $imported)]);
		}

		return new JSONResponse(
			data: [
				'success' => false,
				'message' => $this->translate(text: 'Could not import the example data: %s', params: [$error->getMessage()]) . $partial,
			],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR,
		);
	}//end importFailure()

	/**
	 * Add the loaded sets to the stored picks and close the step as installed.
	 *
	 * Loading IS choosing, so the loaded sets join the stored picks. The step
	 * is `multiple`: a second card adds to the first, and "none" next to a
	 * loaded set is dropped (see saveConfig()).
	 *
	 * @param list<string> $imported The sets that were imported.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function storeLoadedPicks(array $imported): void {
		$picks = array_values(
			array_filter(
				array_unique(array_merge($this->pickedProfiles(), $imported)),
				static fn (string $id): bool => $id !== SeedProfileServiceInterface::NONE_PROFILE
			)
		);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::PROFILE_KEY, implode(',', $picks));
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'installed');
	}//end storeLoadedPicks()
}//end class
