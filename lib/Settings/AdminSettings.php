<?php

/**
 * Decidiq Admin Settings
 *
 * Provides the admin settings form for the Decidiq application.
 *
 * @category Settings
 * @package  OCA\Decidiq\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Settings;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\PublicationConfigServiceInterface;
use OCA\Decidiq\Service\Settings\MenuStructure;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\Settings\IDelegatedSettings;
use Override;

/**
 * Provides the admin settings form for the Decidiq application.
 *
 * Implements IDelegatedSettings so the form can be guarded by
 * #[AuthorizedAdminSetting(AdminSettings::class)] on the controllers that
 * mutate Decidiq configuration.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
 *
 * @psalm-api Reached through IDelegatedSettings, so psalm sees no caller of its public methods.
 */
class AdminSettings implements IDelegatedSettings {
	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param IInitialState $initialState The initial state service.
	 * @param PublicationConfigServiceInterface $publicationConfig The publication configuration service.
	 * @param IAppConfig $appConfig App config, read for the structure setting.
	 */
	public function __construct(
		private IAppManager $appManager,
		private IInitialState $initialState,
		private PublicationConfigServiceInterface $publicationConfig,
		private IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Get the settings form template.
	 *
	 * @return TemplateResponse
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 * @spec openspec/specs/app-navigation/spec.md#requirement-req-ssp-004-the-structure-is-an-app-setting-and-simple-is-the-default
	 */
	#[Override]
	public function getForm(): TemplateResponse {
		$version = $this->appManager->getAppVersion(appId: AppIdentity::APP_ID);
		$this->initialState->provideInitialState('version', $version);

		// @spec openspec/specs/public-publication/spec.md
		// Provide the publication configuration (per-body catalog/policy/attendance)
		// and policy enums to the admin settings page via IInitialState — rendered
		// by the NC settings framework, NOT added to the in-app vue-router.
		$this->initialState->provideInitialState('publicationConfig', $this->publicationConfig->getAll());
		$this->initialState->provideInitialState(
			'publicationPolicies',
			[
				'policies' => PublicationConfigServiceInterface::POLICIES,
				'attendance' => PublicationConfigServiceInterface::ATTENDANCE_POLICIES,
			]
		);

		// @spec openspec/specs/meeting-transcription/spec.md
		// Default per-body transcript/recording retention policy
		// (meeting-transcription-ai-minutes). Bodies inherit these defaults
		// until a chair/secretary overrides them on the body detail view; the
		// frontend reads them via loadState (NOT DOM data-attributes).
		$this->initialState->provideInitialState('transcriptRetentionDefaultPolicy', 'delete-both');
		$this->initialState->provideInitialState('transcriptRetentionDefaultDays', 30);

		// @spec openspec/specs/app-navigation/spec.md#requirement-req-ssp-004-the-structure-is-an-app-setting-and-simple-is-the-default
		// The structure choice reads what is stored now, already normalised, so
		// a mistyped stored value shows as the simple structure it behaves as.
		$this->initialState->provideInitialState(
			MenuStructure::KEY,
			(new MenuStructure())->normalise(
				stored: $this->appConfig->getValueString(AppIdentity::APP_ID, MenuStructure::KEY, '')
			)
		);

		// The last accessibility audit, as scripts/wcag-audit-report.mjs wrote
		// it next to this class (board DcAdminSystem, Toegankelijkheid).
		$this->initialState->provideInitialState('accessibilityAudit', $this->accessibilityAudit());

		return new TemplateResponse(
			AppIdentity::APP_ID,
			'settings/admin',
			[]
		);
	}//end getForm()

	/**
	 * The accessibility audit digest the app ships, or null without one.
	 *
	 * @return array<string, mixed>|null
	 */
	private function accessibilityAudit(): ?array {
		$path = __DIR__ . '/accessibility-audit.json';
		if (is_readable($path) === false) {
			return null;
		}

		$digest = json_decode((string)file_get_contents($path), true);
		if (is_array($digest) === false) {
			return null;
		}

		return $digest;
	}//end accessibilityAudit()

	/**
	 * Get the section ID this settings page belongs to.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 */
	#[Override]
	public function getSection(): string {
		return AppIdentity::APP_ID;
	}//end getSection()

	/**
	 * Get the priority for ordering within the section.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 */
	#[Override]
	public function getPriority(): int {
		return 10;
	}//end getPriority()

	/**
	 * Human-readable name of the delegated settings section.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 *
	 * @return string|null The section name, or null to use the section default.
	 */
	#[Override]
	public function getName(): ?string {
		return null;
	}//end getName()

	/**
	 * App config keys an authorized (delegated) admin may manage.
	 *
	 * Returned as a map of appId => list of allowed config keys. Decidiq
	 * exposes no delegatable sub-keys yet, so this is intentionally empty;
	 * the attribute still scopes the endpoint to full admins.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 *
	 * @return array<string,string[]> Map of appId to allowed config keys.
	 */
	#[Override]
	public function getAuthorizedAppConfig(): array {
		return [];
	}//end getAuthorizedAppConfig()
}//end class
