<?php

/**
 * Unit tests for StampClosedAgendaItemAudience.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Migration;

use OCA\Decidiq\Migration\StampClosedAgendaItemAudience;
use OCA\Decidiq\Service\SettingsService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The repair step that restamps non-public agenda items with their meeting's body.
 *
 * @covers \OCA\Decidiq\Migration\StampClosedAgendaItemAudience
 */
final class StampClosedAgendaItemAudienceTest extends TestCase {

	/**
	 * An object service that records whether work ran inside its system scope.
	 *
	 * @return object
	 */
	private function objectService(): object {
		return new class {
			public bool $inSystemScope = false;

			public function runAsSystem(callable $callback): mixed {
				$this->inSystemScope = true;
				try {
					return $callback();
				} finally {
					$this->inSystemScope = false;
				}
			}
		};

	}//end objectService()

	/**
	 * Build the step over the given container entries.
	 *
	 * @param bool                  $available Whether OpenRegister is available
	 * @param array<string, object> $services  Container entries by id
	 * @param LoggerInterface|null  $logger    The logger
	 *
	 * @return StampClosedAgendaItemAudience
	 */
	private function step(bool $available, array $services, ?LoggerInterface $logger = null): StampClosedAgendaItemAudience {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn($available);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === false) {
					throw new RuntimeException("no $id");
				}

				return $services[$id];
			}
		);

		return new StampClosedAgendaItemAudience(
			settingsService: $settings,
			container: $container,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
		);

	}//end step()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepNamesWhatItDoes(): void {
		self::assertSame(
			'Give Decidiq non-public agenda items and their papers their governance body',
			$this->step(true, [])->getName()
		);

	}//end testTheStepNamesWhatItDoes()

	/**
	 * Without OpenRegister there are no agenda items to stamp.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsStamped(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')->with('OpenRegister unavailable — no agenda items to stamp.');
		$output->expects(self::never())->method('warning');

		$this->step(false, [])->run($output);

	}//end testWithoutOpenRegisterNothingIsStamped()

	/**
	 * The restamp runs in the system scope and the number it returns is reported.
	 *
	 * @return void
	 */
	public function testTheRestampRunsAsSystemAndIsCounted(): void {
		$objectService = $this->objectService();
		$restamp       = new class ($objectService) {
			public ?bool $ranAsSystem = null;

			public function __construct(private readonly object $objectService) {
			}

			public function restamp(): int {
				$this->ranAsSystem = $this->objectService->inSystemScope;
				return 3;
			}
		};

		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')->with('Gave 3 non-public agenda item(s) their governance body.');
		$output->expects(self::never())->method('warning');

		$this->step(
			true,
			[
				'OCA\OpenRegister\Service\ObjectService'      => $objectService,
				'OCA\Decidiq\Service\ClosedAgendaItemRestamp' => $restamp,
			]
		)->run($output);

		self::assertTrue($restamp->ranAsSystem);

	}//end testTheRestampRunsAsSystemAndIsCounted()

	/**
	 * A restamp that cannot run is a warning in the output and the log, not a failure.
	 *
	 * @return void
	 */
	public function testAnUnresolvableRestampWarnsAndIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'Decidiq: stamping non-public agenda items skipped',
			['exception' => 'no OCA\Decidiq\Service\ClosedAgendaItemRestamp']
		);
		$output = $this->createMock(IOutput::class);
		$output->expects(self::never())->method('info');
		$output->expects(self::once())->method('warning')
			->with('Stamping non-public agenda items skipped: no OCA\Decidiq\Service\ClosedAgendaItemRestamp');

		$this->step(true, ['OCA\OpenRegister\Service\ObjectService' => $this->objectService()], $logger)->run($output);

	}//end testAnUnresolvableRestampWarnsAndIsLogged()

}//end class
