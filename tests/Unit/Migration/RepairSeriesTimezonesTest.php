<?php

/**
 * Unit tests for the RepairSeriesTimezones repair step.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Migration;

use OCA\Decidiq\Kernel\Contracts\SeriesTimezoneRepairInterface;
use OCA\Decidiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Decidiq\Service\SeriesIdentityRepair;
use OCA\Decidiq\Migration\RepairSeriesTimezones;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The repair step reports what it did and never stops `occ upgrade`.
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 */
class RepairSeriesTimezonesTest extends TestCase {

	/**
	 * Mock settings service.
	 *
	 * @var SettingsServiceInterface&MockObject
	 */
	private SettingsServiceInterface&MockObject $settingsService;

	/**
	 * Mock container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock output.
	 *
	 * @var IOutput&MockObject
	 */
	private IOutput&MockObject $output;

	/**
	 * The step under test.
	 *
	 * @var RepairSeriesTimezones
	 */
	private RepairSeriesTimezones $step;

	/**
	 * Set up the step with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->settingsService = $this->createMock(SettingsServiceInterface::class);
		$this->container       = $this->createMock(ContainerInterface::class);
		$this->logger          = $this->createMock(LoggerInterface::class);
		$this->output          = $this->createMock(IOutput::class);
		$this->step            = new RepairSeriesTimezones(
			settingsService: $this->settingsService,
			container: $this->container,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * The step names itself for `occ upgrade`.
	 *
	 * @return void
	 */
	public function testTheStepHasAName(): void {
		$this->assertStringContainsString('series', $this->step->getName());
	}//end testTheStepHasAName()

	/**
	 * Without OpenRegister the step says so and resolves nothing.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterItReportsAndResolvesNothing(): void {
		$this->settingsService->method('isOpenRegisterAvailable')->willReturn(false);
		$this->container->expects($this->never())->method('get');
		$this->output->expects($this->once())->method('info')->with('OpenRegister unavailable, no series to repair.');

		$this->step->run($this->output);
	}//end testWithoutOpenRegisterItReportsAndResolvesNothing()

	/**
	 * A service that cannot be resolved is a warning, not a failed upgrade.
	 *
	 * @return void
	 */
	public function testAServiceThatCannotBeResolvedIsAWarning(): void {
		$this->settingsService->method('isOpenRegisterAvailable')->willReturn(true);
		$this->container->method('get')->willThrowException(new RuntimeException('no such service'));
		$this->output->expects($this->once())->method('warning')->with(
			$this->stringContains('no such service')
		);
		$this->output->expects($this->never())->method('info');

		$this->step->run($this->output);
	}//end testAServiceThatCannotBeResolvedIsAWarning()

	/**
	 * Both repairs run once, as the system, shared series ids first, and the step reports both counts.
	 *
	 * @return void
	 */
	public function testTheRepairRunsAsTheSystemAndReportsTheMovedMeetings(): void {
		$this->settingsService->method('isOpenRegisterAvailable')->willReturn(true);
		$order = [];
		$identity = $this->createMock(SeriesIdentityRepair::class);
		$identity->expects($this->once())->method('repair')->willReturnCallback(static function () use (&$order): int {
			$order[] = 'identity';
			return 7;
		});
		$repair = $this->createMock(SeriesTimezoneRepairInterface::class);
		$repair->expects($this->once())->method('repair')->willReturnCallback(static function () use (&$order): int {
			$order[] = 'timezone';
			return 4;
		});
		$this->resolves(objectService: $this->systemRunner(), repair: $repair, identity: $identity);
		$messages = [];
		$this->output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->step->run($this->output);

		$this->assertSame(['identity', 'timezone'], $order);
		$this->assertSame(
			[
				'Gave 7 meeting(s) of a series that bodies shared the series id of their own body.',
				'Moved 4 upcoming meeting(s) to their series local start time.',
			],
			$messages
		);
	}//end testTheRepairRunsAsTheSystemAndReportsTheMovedMeetings()

	/**
	 * A repair that throws is logged and skipped, so `occ upgrade` goes on.
	 *
	 * @return void
	 */
	public function testARepairThatThrowsIsLoggedAndSkipped(): void {
		$this->settingsService->method('isOpenRegisterAvailable')->willReturn(true);
		$repair = $this->createMock(SeriesTimezoneRepairInterface::class);
		$repair->method('repair')->willThrowException(new RuntimeException('store down'));
		$this->resolves(objectService: $this->systemRunner(), repair: $repair, identity: $this->createStub(SeriesIdentityRepair::class));
		$this->logger->expects($this->once())->method('warning');
		$this->output->expects($this->once())->method('warning')->with('Series timezone repair skipped: store down');
		$this->output->expects($this->once())->method('info');

		$this->step->run($this->output);
	}//end testARepairThatThrowsIsLoggedAndSkipped()

	/**
	 * Make the container hand out the object service and the repair service.
	 *
	 * @param object                         $objectService The stand-in for OpenRegister's ObjectService.
	 * @param SeriesTimezoneRepairInterface $repair        The timezone repair service.
	 * @param SeriesIdentityRepair          $identity      The series id repair service.
	 *
	 * @return void
	 */
	private function resolves(object $objectService, SeriesTimezoneRepairInterface $repair, SeriesIdentityRepair $identity): void {
		$this->container->method('get')->willReturnMap(
			[
				['OCA\OpenRegister\Service\ObjectService', $objectService],
				[SeriesIdentityRepair::class, $identity],
				[SeriesTimezoneRepairInterface::class, $repair],
			]
		);
	}//end resolves()

	/**
	 * A stand-in ObjectService whose runAsSystem runs the callback it is given.
	 *
	 * @return object
	 */
	private function systemRunner(): object {
		return new class () {

			/**
			 * Run the callback, as OpenRegister does as the system user.
			 *
			 * @param callable $callback The work.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $callback): mixed {
				return $callback();
			}//end runAsSystem()
		};
	}//end systemRunner()
}//end class
