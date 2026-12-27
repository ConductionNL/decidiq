<?php

/**
 * Unit tests for SystemRepairStep, the shared shape of the copy migrations: run()
 * hands the step's own migrateAll() to the system runner, does nothing without
 * OpenRegister, and the step exposes its logger to the legacy-row traits.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/migrations-that-actually-run/spec.md
 */


declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Migration;

use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Decidiq\Migration\SystemRepairStep;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(SystemRepairStep::class)]
class SystemRepairStepTest extends TestCase {

	/**
	 * A concrete step that records what its migrateAll() was handed.
	 *
	 * @param SettingsServiceInterface $settings  The settings service.
	 * @param ContainerInterface       $container The container.
	 * @param LoggerInterface          $logger    The logger.
	 *
	 * @return SystemRepairStep
	 */
	private function recordingStep(SettingsServiceInterface $settings, ContainerInterface $container, LoggerInterface $logger): SystemRepairStep {
		return new class($settings, $container, $logger) extends SystemRepairStep {
			/** @var array<int, mixed> */
			public array $handed = [];

			/**
			 * The step's name.
			 *
			 * @return string
			 */
			public function getName(): string {
				return 'A recording step';
			}

			/**
			 * The protected logger accessor, made visible to the test.
			 *
			 * @return LoggerInterface
			 */
			public function exposedLogger(): LoggerInterface {
				return $this->migrationLogger();
			}

			/**
			 * Records what the step handed over.
			 *
			 * @param object  $objectService The service.
			 * @param IOutput $output        The output.
			 *
			 * @return void
			 */
			protected function migrateAll(object $objectService, IOutput $output): void {
				$this->handed = [$objectService, $output];
			}
		};
	}//end recordingStep()

	/**
	 * The step hands its migrateAll() the resolved service and the output, inside the system scope.
	 *
	 * @return void
	 */
	public function testRunHandsTheStepsMigrateAllTheServiceAndTheOutputAsSystem(): void {
		$objectService = new class {
			/**
			 * How many times the system scope was entered.
			 *
			 * @var integer
			 */
			public int $scopes = 0;

			/**
			 * Runs the callback as OpenRegister's system actor would.
			 *
			 * @param callable $callback The work.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $callback): mixed {
				$this->scopes++;
				return $callback();
			}
		};
		$settings = $this->createMock(type: SettingsServiceInterface::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($objectService);
		$output = $this->createMock(type: IOutput::class);
		$step   = $this->recordingStep(settings: $settings, container: $container, logger: $this->createMock(type: LoggerInterface::class));

		$step->run(output: $output);

		self::assertSame(expected: [$objectService, $output], actual: $step->handed);
		self::assertSame(expected: 1, actual: $objectService->scopes);
	}//end testRunHandsTheStepsMigrateAllTheServiceAndTheOutputAsSystem()

	/**
	 * Without OpenRegister the step says so and migrates nothing.
	 *
	 * @return void
	 */
	public function testRunDoesNothingWithoutOpenRegister(): void {
		$settings = $this->createMock(type: SettingsServiceInterface::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(false);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$output = $this->createMock(type: IOutput::class);
		$output->expects($this->once())->method('info')->with('OpenRegister unavailable — nothing to migrate.');
		$step = $this->recordingStep(settings: $settings, container: $container, logger: $this->createMock(type: LoggerInterface::class));

		$step->run(output: $output);

		self::assertSame(expected: [], actual: $step->handed);
	}//end testRunDoesNothingWithoutOpenRegister()

	/**
	 * The legacy-row traits report through the logger the step was built with.
	 *
	 * @return void
	 */
	public function testTheStepReportsThroughItsOwnLogger(): void {
		$logger = $this->createMock(type: LoggerInterface::class);
		$step   = $this->recordingStep(
			settings: $this->createMock(type: SettingsServiceInterface::class),
			container: $this->createMock(type: ContainerInterface::class),
			logger: $logger
		);

		self::assertSame(expected: $logger, actual: $step->exposedLogger());
	}//end testTheStepReportsThroughItsOwnLogger()
}//end class
