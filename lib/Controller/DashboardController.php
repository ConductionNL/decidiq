<?php

/**
 * Decidiq Dashboard Controller
 *
 * SPA host: renders the SPA from `templates/index.php` and serves the Vue
 * history-mode catch-all. Behaviourally identical to the OpenRegister AppHost
 * `GenericDashboardController`, but implemented locally and depending on
 * nothing outside Decidiq and OCP.
 *
 * ⚠️ This class MUST NOT `extends` — nor name in any resolved position — a
 * class from another app. Nextcloud's router `ReflectionClass()`es every file
 * in `lib/Controller/` while MATCHING a route, so an unresolvable parent makes
 * EVERY route in Decidiq return HTTP 500 — including routes with no
 * OpenRegister involvement at all. `extends` is resolved by the AUTOLOADER,
 * not the DI container, so no amount of lazy registration can rescue it, and
 * the 10 lines below are cheaper than a whole-app outage. See decidiq#377.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.1
 * @spec openspec/specs/apphost-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\Settings\MenuStructure;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * SPA host for Decidiq.
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class DashboardController extends Controller {

	/**
	 * The walkthrough's `completionConfigKey` in `src/manifest.json`; its progress is this key plus `-progress`.
	 *
	 * @var string
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_completed_version';

	/**
	 * Initial-state key the nextcloud-vue shell (useSetupStatus) reads before it asks GET /api/setup/status.
	 *
	 * @var string
	 */
	public const SETUP_STATUS_KEY = 'setup_status';
	/**
	 * Constructor.
	 *
	 * @param IRequest      $request      The request object.
	 * @param IInitialState $initialState Initial-state writer for the SPA bootstrap.
	 * @param IUserSession  $userSession  The current session, for the acting user.
	 * @param IGroupManager $groupManager Group manager, used only for the admin test.
	 * @param IAppConfig    $appConfig    App config, read for the structure setting.
	 * @param IConfig|null  $config       User values, read for the walkthrough preferences the page carries.
	 * @param SetupStatusReport|null $setupStatus The setup status an administrator's page carries.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IAppConfig $appConfig,
		private readonly ?IConfig $config=null,
		private readonly ?SetupStatusReport $setupStatus=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Render the main SPA page from `templates/index.php`.
	 *
	 * @return TemplateResponse The rendered Decidiq index template.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function page(): TemplateResponse {
		return $this->renderIndex();
	}//end page()

	/**
	 * Serve the SPA for deep links (Vue history mode). Delegates to {@see page()}.
	 *
	 * @return TemplateResponse The rendered Decidiq index template.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function catchAll(): TemplateResponse {
		return $this->page();
	}//end catchAll()

	/**
	 * Build the `index` TemplateResponse.
	 *
	 * Publishes `isAdmin` into initial state. It is the ONLY input to the
	 * frontend's permission list (`src/utils/permissions.js`), which feeds both
	 * the CnAppNav filter and the router's permission guard. The frontend used
	 * to derive that list from `window.OC.currentUser.permissions`, a property
	 * that does not exist, so the list was always empty and the nav filter
	 * failed open.
	 *
	 * Defaults to `false` when there is no session, so an unauthenticated or
	 * half-booted request denies rather than permits.
	 *
	 * @return TemplateResponse The rendered Decidiq index template.
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-008-a-manifest-permission-gates-the-nav-entry-and-the-route-and-fails-closed
	 */
	protected function renderIndex(): TemplateResponse {
		$user = $this->userSession->getUser();
		$isAdmin = ($user !== null && $this->groupManager->isAdmin($user->getUID()));

		$this->initialState->provideInitialState('isAdmin', $isAdmin);
		$this->initialState->provideInitialState(MenuStructure::KEY, $this->menuStructure());

		// Speed: an administrator's page carries the setup status, so the shell skips GET /api/setup/status.
		// Anyone else (also a delegated admin) is left to ask the endpoint, which decides.
		if ($isAdmin === true && $this->setupStatus !== null) {
			$this->initialState->provideLazyInitialState(self::SETUP_STATUS_KEY, fn (): array => $this->setupStatusPayload());
		}

		$this->initialState->provideLazyInitialState('walkthrough_preferences', fn (): array => $this->walkthroughPreferences());
		// Every stored preference travels too: nextcloud-vue answers the saved-view menu and list columns from it.
		$this->initialState->provideLazyInitialState('user_preferences', fn (): array => $this->userPreferences());

		return new TemplateResponse($this->appName, 'index');
	}//end renderIndex()

	/**
	 * The setup status document, or an empty list when it cannot be read.
	 *
	 * The shell treats an empty list like no carried status and asks the endpoint.
	 * Null is not an option: IInitialState accepts no nullable closure.
	 *
	 * @return array<array-key, mixed> The status document, or [].
	 */
	private function setupStatusPayload(): array {
		try {
			return ($this->setupStatus?->payload() ?? []);
		} catch (\Throwable) {
			return [];
		}

	}//end setupStatusPayload()

	/**
	 * Which structure this instance shows: `simple` or `full`.
	 *
	 * The frontend picks its layout file from this before it builds a single
	 * route, so it travels as initial state and not over HTTP: a menu that
	 * arrives after the first render makes the navigation rebuild in front of
	 * the reader. The default is asked for as an empty string and decided in
	 * one place, {@see MenuStructure::normalise()}.
	 *
	 * @return string `simple` or `full`.
	 *
	 * @spec openspec/specs/app-navigation/spec.md#requirement-req-ssp-004-the-structure-is-an-app-setting-and-simple-is-the-default
	 */
	protected function menuStructure(): string {
		return (new MenuStructure())->normalise(
			stored: $this->appConfig->getValueString(AppIdentity::APP_ID, MenuStructure::KEY, '')
		);
	}//end menuStructure()

	/**
	 * The two walkthrough preferences the shell reads on every page, or an empty list when they cannot be read.
	 *
	 * The CnAppRoot of nextcloud-vue reads `walkthrough_preferences` (`{seen,
	 * progress}`, each the stored value or null) before it asks `GET
	 * /api/preferences/{key}` for them; carried here, those two requests leave
	 * the page's boot burst (filinq#2644). Each is the user value
	 * PreferencesController keeps: `pref_` plus the key in lower case with only
	 * a-z, 0-9 and `-` kept. An empty list (signed out, no config) is not an
	 * object, so the shell asks the endpoint as before.
	 *
	 * @return array{seen?: string|null, progress?: string|null} The preferences, or an empty list.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	private function walkthroughPreferences(): array {
		$user = $this->userSession->getUser();
		if ($this->config === null || $user === null) {
			return [];
		}

		$read = function (string $key) use ($user): ?string {
			$safeKey = substr((string)preg_replace(pattern: '/[^a-z0-9-]/', replacement: '', subject: strtolower($key)), offset: 0, length: 59);
			$value   = (string)$this->config?->getUserValue(userId: $user->getUID(), appName: AppIdentity::APP_ID, key: 'pref_'.$safeKey, default: '');
			if ($value === '') {
				return null;
			}

			return $value;
		};

		return [
			'seen'     => $read(self::WALKTHROUGH_KEY),
			'progress' => $read(self::WALKTHROUGH_KEY.'-progress'),
		];
	}//end walkthroughPreferences()

	/**
	 * Every preference the signed-in user stored, as nextcloud-vue reads them from the page, or an empty list when they cannot be read.
	 *
	 * `{values: {<stored key>: <value>}}` with each key as PreferencesController
	 * stores it (`pref_` stripped); a key never set is absent, which reads as
	 * `{value: null}`. `values` is always a JSON object, so the library answers
	 * from it.
	 *
	 * @return array{values?: object} The carried preferences, or an empty list.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	private function userPreferences(): array {
		$user = $this->userSession->getUser();
		if ($this->config === null || $user === null) {
			return [];
		}

		$values = [];
		foreach ($this->config->getUserKeys(userId: $user->getUID(), appName: AppIdentity::APP_ID) as $stored) {
			$value = (string)$this->config->getUserValue(userId: $user->getUID(), appName: AppIdentity::APP_ID, key: $stored, default: '');
			$name = $this->preferenceName(stored: $stored, value: $value);
			if ($name !== null) {
				$values[$name] = $value;
			}
		}

		return ['values' => (object)$values];
	}//end userPreferences()

	/**
	 * The preference a stored user key and value stand for.
	 *
	 * @param string $stored The stored key, `pref_` followed by the preference name.
	 * @param string $value  The stored value.
	 *
	 * @return string|null The name, or null for a key that is no preference or has no value.
	 */
	private function preferenceName(string $stored, string $value): ?string {
		if (str_starts_with($stored, 'pref_') === false || strlen($stored) <= 5 || $value === '') {
			return null;
		}

		return substr($stored, offset: 5);
	}//end preferenceName()
}//end class
