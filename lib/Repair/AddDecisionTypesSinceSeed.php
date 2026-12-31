<?php

/**
 * Decidiq repair step: decision types added to the seed after an instance
 * stored its vocabulary reach that instance once (a-zgw-besluit-is-a-taken-decision).
 *
 * @category Repair
 * @package  OCA\Decidiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Repair;

use OCA\Decidiq\AppInfo\Application;
use OCA\Decidiq\Kernel\Contracts\DecisionTypeRegistryInterface;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;

/**
 * Adds each type in TYPES to a stored vocabulary exactly once.
 *
 * SeedDecisionTypes never touches a stored vocabulary, so a type a fleet
 * caller starts to send after an instance was seeded would fail that caller
 * closed until an administrator added it by hand. This step adds such a type
 * once and records that it did, under `decision_type_added_<type>`. A later
 * removal by an administrator therefore survives every upgrade, as the seed's
 * own promise says. An instance with no stored vocabulary is left to the seed,
 * which writes the full shipped list.
 *
 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
 *
 * @psalm-api Reached through IRepairStep, so psalm sees no caller of its public methods.
 */
class AddDecisionTypesSinceSeed implements IRepairStep {

	/**
	 * Types the shipped seed gained after its first release, oldest first.
	 *
	 * @var list<string>
	 */
	public const TYPES = ['zgw-besluit', 'contract-termination'];

	/**
	 * Prefix of the app-config key that records a type was added once.
	 *
	 * @var string
	 */
	public const MARKER_PREFIX = 'decision_type_added_';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App configuration store
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Add decision types the shipped seed gained since this instance was seeded';
	}//end getName()

	/**
	 * Add each new type once to the stored vocabulary.
	 *
	 * @param IOutput $output Progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$stored = $this->appConfig->getValueArray(
			Application::APP_ID,
			DecisionTypeRegistryInterface::CONFIG_KEY,
			[]
		);

		$added = [];
		foreach (self::TYPES as $type) {
			if ($this->wasAdded(type: $type) === true) {
				continue;
			}

			// No stored vocabulary yet: the seed writes the shipped list,
			// which already holds the type. Mark it so a later removal sticks.
			if (count($stored) > 0 && in_array($type, $stored, true) === false) {
				$stored[] = $type;
				$added[]  = $type;
			}

			$this->appConfig->setValueString(Application::APP_ID, self::MARKER_PREFIX.$type, '1');
		}

		if ($added === []) {
			$output->info('No decision types to add.');
			return;
		}

		$this->appConfig->setValueArray(
			Application::APP_ID,
			DecisionTypeRegistryInterface::CONFIG_KEY,
			array_values($stored)
		);
		$output->info('Added decision types: '.implode(', ', $added).'.');
	}//end run()

	/**
	 * Whether this step already added a type on an earlier run.
	 *
	 * @param string $type The decision type
	 *
	 * @return bool True when the marker is set
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 */
	private function wasAdded(string $type): bool {
		return $this->appConfig->getValueString(Application::APP_ID, self::MARKER_PREFIX.$type, '') === '1';
	}//end wasAdded()
}//end class
