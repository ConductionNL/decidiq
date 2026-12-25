<?php
/**
 * Unit tests for the setup status report.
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

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\SetupStatusReport;
use OCA\Decidiq\Kernel\Contracts\SeedProfileServiceInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Decidiq\Controller\SetupStatusReport
 */
class SetupStatusReportTest extends TestCase {
	/**
	 * Build a report over fixed app-config values.
	 *
	 * @param array<string, string> $stored The stored values by key.
	 *
	 * @return SetupStatusReport The report.
	 */
	private function report(array $stored): SetupStatusReport {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => ($stored[$key] ?? $default)
		);
		$profiles = $this->createMock(SeedProfileServiceInterface::class);
		$profiles->method('listChoices')->willReturn([['id' => 'club']]);

		return new SetupStatusReport($appConfig, $profiles);

	}//end report()

	/**
	 * Nothing decided yet: the example-set step stays open, the rest is done.
	 *
	 * @return void
	 */
	public function testOpenExampleSetStep(): void {
		$payload = $this->report([])->payload();

		$this->assertSame(1, $payload['version']);
		$this->assertTrue($payload['completed']);
		$this->assertSame([['id' => 'club']], $payload['profiles']);
		$this->assertSame(false, $payload['steps']['example-set']['done']);
		$this->assertSame(true, $payload['steps']['welcome']['done']);
	}//end testOpenExampleSetStep()

	/**
	 * A picked set, or a declined import, finishes the example-set step.
	 *
	 * @return void
	 */
	public function testPickedOrDeclinedFinishesTheStep(): void {
		$picked = $this->report([SetupStatusReport::PROFILE_KEY => 'club, vve'])->payload();
		$declined = $this->report([SetupStatusReport::DEMO_DECIDED_KEY => 'skipped'])->payload();

		$this->assertSame(true, $picked['steps']['example-set']['done']);
		$this->assertSame(true, $declined['steps']['example-set']['done']);
		$this->assertSame(['club', 'vve'], $this->report([SetupStatusReport::PROFILE_KEY => 'club, vve'])->pickedProfiles());
	}//end testPickedOrDeclinedFinishesTheStep()
}//end class
