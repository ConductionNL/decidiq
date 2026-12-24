<?php

/**
 * The shipped demo dataset and seed profiles when the disk refuses a read:
 * an unreadable dataset throws instead of passing for "nothing to install",
 * and a profile directory that cannot be listed offers no profiles.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\DemoDataService;
use OCA\Decidiq\Service\SeedProfileService;
use OCA\Decidiq\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\DemoDataService::class)]
#[CoversClass(\OCA\Decidiq\Service\SeedProfileService::class)]
class ShippedFileReadFailuresTest extends TestCase {

	/**
	 * A scratch app root with lib/Settings/profiles.
	 *
	 * @var string
	 */
	private string $appRoot;

	/**
	 * Create the scratch app root.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appRoot = sys_get_temp_dir() . '/decidiq-read-failures-' . bin2hex(random_bytes(6));
		mkdir($this->appRoot . '/lib/Settings/profiles', 0777, true);
	}//end setUp()

	/**
	 * Drop the overrides and the scratch files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ((\glob($this->appRoot . '/lib/Settings/profiles/*') ?: []) as $file) {
			unlink($file);
		}

		@unlink($this->appRoot . '/lib/Settings/decidiq_mock_register.json');
		rmdir($this->appRoot . '/lib/Settings/profiles');
		rmdir($this->appRoot . '/lib/Settings');
		rmdir($this->appRoot . '/lib');
		rmdir($this->appRoot);
		parent::tearDown();
	}//end tearDown()

	/**
	 * An app manager rooted at the scratch app.
	 *
	 * @return IAppManager
	 */
	private function appManager(): IAppManager {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->appRoot);
		$appManager->method('getAppVersion')->willReturn('1.2.3');
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		return $appManager;
	}//end appManager()

	/**
	 * A dataset that exists but cannot be read throws, naming the file.
	 *
	 * @return void
	 */
	public function testADatasetThatCannotBeReadThrows(): void {
		$descriptor = $this->appRoot . '/lib/Settings/decidiq_mock_register.json';
		file_put_contents($descriptor, '{"components": {}}');
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): mixed => ($args[0] === $descriptor) ? false : $real(...$args)
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$service = new DemoDataService($this->appManager(), $container, $this->createMock(LoggerInterface::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The demo dataset could not be read: ' . $descriptor);
		$service->install();
	}//end testADatasetThatCannotBeReadThrows()

	/**
	 * A profile directory whose listing fails offers no profiles, though a
	 * descriptor sits in it.
	 *
	 * @return void
	 */
	public function testAProfileDirectoryThatCannotBeListedOffersNoProfiles(): void {
		file_put_contents($this->appRoot . '/lib/Settings/profiles/basis.json', '{"x-openregister": {"type": "profile", "profile": {"id": "basis", "label": "Basis"}}}');
		$profiles = $this->appRoot . '/lib/Settings/profiles/*.json';
		$service  = new SeedProfileService(
			$this->appManager(),
			$this->createMock(ContainerInterface::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(DemoDataService::class)
		);
		$this->assertNotSame([], $service->listProfiles());

		FunctionShadow::override(
			'glob',
			static fn (array $args, callable $real): mixed => ($args[0] === $profiles) ? false : $real(...$args)
		);

		$this->assertSame([], $service->listProfiles());
	}//end testAProfileDirectoryThatCannotBeListedOffersNoProfiles()
}//end class
