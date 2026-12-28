<?php

/**
 * Wire-contract tests for the decidiq SPA host routes.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\AppInfo\Application;
use OCA\Decidiq\Controller\DashboardController;
use OCA\Decidiq\Controller\SetupStatusReport;
use OCA\Decidiq\Service\Settings\MenuStructure;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Contract tests for `GET /` (dashboard#page) and the Vue history-mode
 * catch-all (dashboard#catchAll).
 *
 * These two routes are the only way a browser ever reaches the app, and their
 * contract is narrow but load-bearing: a TemplateResponse for the decidiq app
 * naming the `index` template. Rendering a different template — or the right
 * template under the wrong app id — serves a blank page while every status-only
 * probe still reads 200.
 *
 * The catch-all matters separately from the page route: it is what makes a deep
 * link like `/apps/decidiq/meetings/<uuid>` survive a browser reload, and a
 * catch-all that diverged from `page()` would break exactly the reload path and
 * nothing a click-through test walks.
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 */
class DashboardControllerTest extends TestCase {

	/**
	 * The controller under test.
	 *
	 * @var DashboardController
	 */
	private DashboardController $controller;

	/**
	 * Initial-state writer, asserted against for the `isAdmin` key.
	 *
	 * @var IInitialState&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $initialState;

	/**
	 * The session the controller reads the acting user from.
	 *
	 * @var IUserSession&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $userSession;

	/**
	 * Group manager, mocked to answer the admin test either way.
	 *
	 * @var IGroupManager&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $groupManager;

	/**
	 * Set up the controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->initialState = $this->createMock(IInitialState::class);
		$this->userSession  = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$this->controller = new DashboardController(
			$this->createMock(IRequest::class),
			$this->initialState,
			$this->userSession,
			$this->groupManager,
			$this->appConfigThatNeverSetAnything(),
		);

	}//end setUp()

	/**
	 * An app config that answers every read with the default it was asked for.
	 *
	 * That is what an instance that never set a key does. A bare mock would
	 * answer an empty string too, but by accident of the mock, not by contract.
	 *
	 * @return \OCP\IAppConfig The app config.
	 */
	private function appConfigThatNeverSetAnything(): \OCP\IAppConfig {
		$appConfig = $this->createMock(\OCP\IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		return $appConfig;

	}//end appConfigThatNeverSetAnything()

	/**
	 * Record every key the controller publishes as initial state.
	 *
	 * The page publishes more than one key, so a test that counted the calls
	 * would break each time a key was added. This hands back the map, and each
	 * test asserts the value it is about.
	 *
	 * @return \ArrayObject<string,mixed> The published keys, filled as the page renders.
	 */
	private function capturePublished(): \ArrayObject {
		$published = new \ArrayObject();
		$this->initialState->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $value) use ($published): void {
				$published[$key] = $value;
			}
		);

		return $published;

	}//end capturePublished()

	/**
	 * Point the session at a user with the given uid, or at no user at all.
	 *
	 * @param string|null $uid The uid to sign in as, or null for no session.
	 *
	 * @return void
	 */
	private function signInAs(?string $uid): void {
		if ($uid === null) {
			$this->userSession->method('getUser')->willReturn(null);
			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);

	}//end signInAs()

	/**
	 * page() renders the decidiq `index` template with HTTP 200.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	public function testPageRendersIndexTemplate(): void {
		$response = $this->controller->page();

		self::assertInstanceOf(TemplateResponse::class, $response);
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('index', $response->getTemplateName());
		self::assertSame(Application::APP_ID, $response->getApp());

	}//end testPageRendersIndexTemplate()

	/**
	 * catchAll() serves the same template as page() so a reloaded deep link
	 * boots the SPA instead of 404ing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	public function testCatchAllServesTheSameSpaShell(): void {
		$response = $this->controller->catchAll();

		self::assertInstanceOf(TemplateResponse::class, $response);
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('index', $response->getTemplateName());
		self::assertSame(Application::APP_ID, $response->getApp());
		self::assertSame($this->controller->page()->getTemplateName(), $response->getTemplateName());

	}//end testCatchAllServesTheSameSpaShell()

	/**
	 * An administrator is published to the SPA as `isAdmin: true`.
	 *
	 * 🔴 THIS IS THE ONLY INPUT TO THE FRONTEND'S PERMISSION LIST.
	 *
	 * `src/utils/permissions.js` turns this boolean into the list read by BOTH
	 * the CnAppNav filter and the router's permission guard. If this key stops
	 * being published, `loadState`'s fallback denies — which is the safe
	 * direction, and is asserted separately below.
	 *
	 * @return void
	 *
	 * @spec exclude Bootstrap wiring for the manifest permission gate; no behavioural spec yet.
	 */
	public function testAdminIsPublishedAsIsAdminTrue(): void {
		$this->signInAs('alice');
		$this->groupManager->method('isAdmin')->with('alice')->willReturn(true);

		$published = $this->capturePublished();

		$this->controller->page();

		self::assertSame(true, $published['isAdmin']);
		self::assertSame(MenuStructure::SIMPLE, $published[MenuStructure::KEY]);
		// An admin may read GET /api/setup/status, so the shell asks it.
		self::assertArrayNotHasKey(key: DashboardController::SETUP_STATUS_KEY, array: $published->getArrayCopy());

	}//end testAdminIsPublishedAsIsAdminTrue()

	/**
	 * An ordinary account is published as `isAdmin: false`.
	 *
	 * The assertion that matters is the VALUE, not the call. Publishing the key
	 * with a truthy value for a non-admin is precisely the failure this pair
	 * exists to catch, and it would be invisible from the nav: the entry would
	 * simply be there.
	 *
	 * @return void
	 *
	 * @spec exclude Bootstrap wiring for the manifest permission gate; no behavioural spec yet.
	 */
	public function testOrdinaryAccountIsPublishedAsIsAdminFalse(): void {
		$this->signInAs('bob');
		$this->groupManager->method('isAdmin')->with('bob')->willReturn(false);

		$published = $this->capturePublished();

		$this->controller->page();

		self::assertSame(false, $published['isAdmin']);
		self::assertSame(MenuStructure::SIMPLE, $published[MenuStructure::KEY]);
		// The setup status is admin-only: the page says so, and the shell skips the request.
		self::assertSame(expected: ['forbidden' => true], actual: $published[DashboardController::SETUP_STATUS_KEY]);

	}//end testOrdinaryAccountIsPublishedAsIsAdminFalse()

	/**
	 * With no session the controller denies rather than consulting the group
	 * manager with a null uid.
	 *
	 * @return void
	 *
	 * @spec exclude Bootstrap wiring for the manifest permission gate; no behavioural spec yet.
	 */
	public function testNoSessionDenies(): void {
		$this->signInAs(null);
		$this->groupManager->expects(self::never())->method('isAdmin');

		$published = $this->capturePublished();

		$this->controller->page();

		self::assertSame(false, $published['isAdmin']);
		self::assertSame(MenuStructure::SIMPLE, $published[MenuStructure::KEY]);

	}//end testNoSessionDenies()

	/**
	 * The page carries the two walkthrough preferences lazily, as the preferences endpoint keeps them.
	 *
	 * @return void
	 */
	public function testThePageCarriesTheWalkthroughPreferences(): void {
		$lazy = [];
		$this->initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$lazy): void {
				$lazy[$key] = $data;
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('griffier');
		$this->userSession->method('getUser')->willReturn($user);
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnMap(
			[
				['griffier', 'decidiq', 'pref_walkthroughcompletedversion', '', '0.5.1'],
				['griffier', 'decidiq', 'pref_walkthroughcompletedversion-progress', '', ''],
			]
		);
		$config->method('getUserKeys')->willReturn(['pref_walkthroughcompletedversion', 'pref_cnsavedviewmenu', 'pref_emptyone', 'other']);
		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$this->initialState,
			$this->userSession,
			$this->groupManager,
			$this->appConfigThatNeverSetAnything(),
			$config,
		);

		$controller->page();

		$this->assertSame(['seen' => '0.5.1', 'progress' => null], $lazy['walkthrough_preferences']());
		$this->assertEquals(['values' => (object) ['walkthroughcompletedversion' => '0.5.1']], $lazy['user_preferences']());
	}//end testThePageCarriesTheWalkthroughPreferences()

	/**
	 * Without the config the page carries nothing, so the shell asks the endpoint as before.
	 *
	 * @return void
	 */
	public function testWithoutTheConfigThePageCarriesNoPreferences(): void {
		$lazy = [];
		$this->initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$lazy): void {
				$lazy[$key] = $data;
			}
		);

		$this->controller->page();

		$this->assertSame([], $lazy['walkthrough_preferences']());
		$this->assertSame([], $lazy['user_preferences']());
	}//end testWithoutTheConfigThePageCarriesNoPreferences()

	/**
	 * Build a controller whose page carries the setup status for the given kind of account.
	 *
	 * @param boolean          $isAdmin Whether the signed-in user is a full administrator.
	 * @param SetupStatusReport $report The report the page may carry.
	 * @param array            $lazy    Receives the lazily provided initial state, by reference.
	 *
	 * @return DashboardController The controller, with page() ready to call.
	 */
	private function controllerWithReport(bool $isAdmin, SetupStatusReport $report, array &$lazy): DashboardController {
		$this->initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$lazy): void {
				$lazy[$key] = $data;
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheer');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn($isAdmin);

		return new DashboardController(
			$this->createMock(IRequest::class),
			$this->initialState,
			$this->userSession,
			$this->groupManager,
			$this->appConfigThatNeverSetAnything(),
			null,
			$report,
		);

	}//end controllerWithReport()

	/**
	 * An administrator's page carries the setup status document the endpoint answers.
	 *
	 * @return void
	 */
	public function testAdminPageCarriesTheSetupStatus(): void {
		$report = $this->createMock(SetupStatusReport::class);
		$report->method('payload')->willReturn(['version' => 1, 'completed' => true]);
		$lazy = [];

		$this->controllerWithReport(isAdmin: true, report: $report, lazy: $lazy)->page();

		$this->assertSame(['version' => 1, 'completed' => true], $lazy[DashboardController::SETUP_STATUS_KEY]());
	}//end testAdminPageCarriesTheSetupStatus()

	/**
	 * Anyone else is left to ask the endpoint, which also serves delegated administrators.
	 *
	 * @return void
	 */
	public function testOrdinaryPageCarriesNoSetupStatus(): void {
		$report = $this->createMock(SetupStatusReport::class);
		$report->expects($this->never())->method('payload');
		$lazy = [];

		$this->controllerWithReport(isAdmin: false, report: $report, lazy: $lazy)->page();

		$this->assertArrayNotHasKey(DashboardController::SETUP_STATUS_KEY, $lazy);
	}//end testOrdinaryPageCarriesNoSetupStatus()

	/**
	 * A failing report gives an empty list, so the shell asks the endpoint and the page never fails.
	 *
	 * @return void
	 */
	public function testFailingReportCarriesAnEmptyList(): void {
		$report = $this->createMock(SetupStatusReport::class);
		$report->method('payload')->willThrowException(new \RuntimeException('register down'));
		$lazy = [];

		$this->controllerWithReport(isAdmin: true, report: $report, lazy: $lazy)->page();

		$this->assertSame([], $lazy[DashboardController::SETUP_STATUS_KEY]());
	}//end testFailingReportCarriesAnEmptyList()
}//end class
