<?php

/**
 * Unit tests for the AddDecisionTypesSinceSeed repair step.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Repair;

use OCA\Decidiq\Kernel\Contracts\DecisionTypeRegistryInterface;
use OCA\Decidiq\Repair\AddDecisionTypesSinceSeed;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A type the seed gained later reaches a seeded instance once, and an
 * administrator's later removal of it sticks.
 *
 *
 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
 */
#[CoversClass(\OCA\Decidiq\Repair\AddDecisionTypesSinceSeed::class)]
class AddDecisionTypesSinceSeedTest extends TestCase {

	/**
	 * The app config as an in-memory store.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * Run the step once against the in-memory store.
	 *
	 * @return void
	 */
	private function runStep(): void {
		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueArray')->willReturnCallback(
			fn (string $app, string $key, array $default): array => ($this->store[$key] ?? $default)
		);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default): string => ($this->store[$key] ?? $default)
		);
		$appConfig->method('setValueArray')->willReturnCallback(
			function (string $app, string $key, array $value): bool {
				$this->store[$key] = $value;
				return true;
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		(new AddDecisionTypesSinceSeed(appConfig: $appConfig))->run(output: $this->createMock(type: IOutput::class));
	}//end runStep()

	/**
	 * A stored vocabulary without the new type gains it, keeping its own entries.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testASeededInstanceGainsTheNewTypeOnce(): void {
		$this->store[DecisionTypeRegistryInterface::CONFIG_KEY] = ['motion', 'subsidy-award'];

		$this->runStep();

		self::assertSame(
			expected: ['motion', 'subsidy-award', 'zgw-besluit', 'contract-termination'],
			actual: $this->store[DecisionTypeRegistryInterface::CONFIG_KEY]
		);
	}//end testASeededInstanceGainsTheNewTypeOnce()

	/**
	 * An instance that already gained zgw-besluit gains contract-termination on the next upgrade.
	 *
	 * Dossiq asks decidiq for a contract's termination decision under
	 * `contract-termination`; without it in the stored vocabulary every such
	 * request failed closed and dossiq answered 503.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
	 *
	 * @return void
	 */
	public function testAnInstanceSeededBeforeTheTerminationTypeGainsIt(): void {
		$this->store[DecisionTypeRegistryInterface::CONFIG_KEY] = ['contract', 'contract-renewal', 'zgw-besluit'];
		$this->store[AddDecisionTypesSinceSeed::MARKER_PREFIX.'zgw-besluit'] = '1';

		$this->runStep();

		self::assertSame(
			expected: ['contract', 'contract-renewal', 'zgw-besluit', 'contract-termination'],
			actual: $this->store[DecisionTypeRegistryInterface::CONFIG_KEY]
		);
		self::assertSame(expected: '1', actual: $this->store[AddDecisionTypesSinceSeed::MARKER_PREFIX.'contract-termination']);
	}//end testAnInstanceSeededBeforeTheTerminationTypeGainsIt()

	/**
	 * An administrator who removes the type after the step ran keeps that removal.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testARemovalAfterTheAddSticks(): void {
		$this->store[DecisionTypeRegistryInterface::CONFIG_KEY] = ['motion'];
		$this->runStep();

		$this->store[DecisionTypeRegistryInterface::CONFIG_KEY] = ['motion'];
		$this->runStep();

		self::assertSame(expected: ['motion'], actual: $this->store[DecisionTypeRegistryInterface::CONFIG_KEY]);
	}//end testARemovalAfterTheAddSticks()

	/**
	 * With no stored vocabulary the step leaves the row to the seed, and marks the type.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testAnUnseededInstanceIsLeftToTheSeed(): void {
		$this->runStep();

		self::assertArrayNotHasKey(key: DecisionTypeRegistryInterface::CONFIG_KEY, array: $this->store);
		self::assertSame(expected: '1', actual: $this->store[AddDecisionTypesSinceSeed::MARKER_PREFIX.'zgw-besluit']);
	}//end testAnUnseededInstanceIsLeftToTheSeed()

	/**
	 * Every type the step adds is in the shipped seed, so fresh and upgraded instances agree.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testEveryAddedTypeIsInTheSeed(): void {
		foreach (AddDecisionTypesSinceSeed::TYPES as $type) {
			self::assertContains(needle: $type, haystack: DecisionTypeRegistryInterface::DEFAULT_TYPES);
		}
	}//end testEveryAddedTypeIsInTheSeed()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepIsNamed(): void {
		$step = new AddDecisionTypesSinceSeed(appConfig: $this->createMock(type: IAppConfig::class));

		self::assertSame(expected: 'Add decision types the shipped seed gained since this instance was seeded', actual: $step->getName());
	}//end testTheStepIsNamed()
}//end class
