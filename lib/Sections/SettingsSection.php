<?php

/**
 * Decidiq Settings Section
 *
 * Defines the Decidiq section in the Nextcloud admin settings.
 *
 * @category Sections
 * @package  OCA\Decidiq\Sections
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

namespace OCA\Decidiq\Sections;

use OCA\Decidiq\Kernel\AppIdentity;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;
use Override;

/**
 * Defines the Decidiq section in the Nextcloud admin settings.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
 *
 * @psalm-api Reached through IIconSection, so psalm sees no caller of its public methods.
 */
class SettingsSection implements IIconSection {
	/**
	 * Constructor for SettingsSection.
	 *
	 * @param IL10N $l The localization service
	 * @param IURLGenerator $urlGenerator The URL generator service
	 *
	 * @return void
	 */
	public function __construct(
		private IL10N $l,
		private IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * Get the section identifier.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 */
	#[Override]
	public function getID(): string {
		return AppIdentity::APP_ID;
	}//end getID()

	/**
	 * Get the display name of this section.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 */
	#[Override]
	public function getName(): string {
		return $this->l->t('Decidiq');
	}//end getName()

	/**
	 * Get the priority for ordering this section.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 */
	#[Override]
	public function getPriority(): int {
		return 75;
	}//end getPriority()

	/**
	 * Get the icon path for this section.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1.5
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-1
	 */
	#[Override]
	public function getIcon(): string {
		return $this->urlGenerator->imagePath(appName: AppIdentity::APP_ID, file: 'app-dark.svg');
	}//end getIcon()
}//end class
