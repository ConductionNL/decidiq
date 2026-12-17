<?php

/**
 * SettingsService when decidesk_register.json or a register fragment cannot be
 * read: the import answers with a named failure and logs it, the merged
 * register is empty, and a malformed fragment is skipped with a warning.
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
 *
 * @spec openspec/changes/archive/2026-05-11-p1-crud-operations/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\Settings\RegisterFragmentMerger;
use OCA\Decidiq\Service\SettingsService;
use OCA\Decidiq\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Decidiq\Service\SettingsService
 * @covers \OCA\Decidiq\Service\Settings\RegisterFragmentMerger
 * @uses   \OCA\Decidiq\Service\RoleGroupMapping
 */
class SettingsServiceConfigReadTest extends TestCase {

	/**
	 * The logger the service writes to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Drop every function override.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The service, with OpenRegister installed and no container services.
	 *
	 * @return SettingsService
	 */
	private function service(): SettingsService {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isEnabledForAnyone')->willReturn(true);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');

		return new SettingsService(
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			appManager: $appManager,
			container: $container,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->logger,
		);
	}//end service()

	/**
	 * Make one function answer for the base register file only.
	 *
	 * @param string $function The function name.
	 * @param mixed  $answer   What it answers for decidesk_register.json.
	 *
	 * @return void
	 */
	private function baseFileAnswers(string $function, mixed $answer): void {
		$base = SettingsService::baseDescriptorPath();
		FunctionShadow::override(
			$function,
			static fn (array $args, callable $real): mixed => ($args[0] === $base) ? $answer : $real(...$args)
		);
	}//end baseFileAnswers()

	/**
	 * A missing base file fails the import by name and empties the merged register.
	 *
	 * @return void
	 */
	public function testAMissingBaseFileFailsTheImportAndEmptiesTheMergedRegister(): void {
		$this->baseFileAnswers(function: 'file_exists', answer: false);
		$service = $this->service();
		$this->logger->expects($this->exactly(2))->method('error')
			->with($this->stringStartsWith('Decidiq: decidesk_register.json not found at '));

		$result = $service->loadConfiguration();

		$this->assertFalse($result['success']);
		$this->assertSame('Configuration file decidesk_register.json not found.', $result['message']);
		$this->assertSame([], $service->mergedRegisterConfig());
	}//end testAMissingBaseFileFailsTheImportAndEmptiesTheMergedRegister()

	/**
	 * An unreadable base file fails the import by name.
	 *
	 * @return void
	 */
	public function testAnUnreadableBaseFileFailsTheImport(): void {
		$this->baseFileAnswers(function: 'file_get_contents', answer: false);
		$service = $this->service();
		$this->logger->expects($this->once())->method('error')->with('Decidiq: failed to read decidesk_register.json');

		$result = $service->reloadConfiguration();

		$this->assertFalse($result['success']);
		$this->assertSame('Failed to read configuration file.', $result['message']);
	}//end testAnUnreadableBaseFileFailsTheImport()

	/**
	 * A base file that is not JSON fails the import with the parser's reason.
	 *
	 * @return void
	 */
	public function testABaseFileThatIsNotJsonFailsTheImportWithTheReason(): void {
		$this->baseFileAnswers(function: 'file_get_contents', answer: '{"components": ');
		$service = $this->service();
		$this->logger->expects($this->once())->method('error')
			->with('Decidiq: failed to parse decidesk_register.json: Syntax error');

		$result = $service->loadConfiguration();

		$this->assertFalse($result['success']);
		$this->assertSame('Failed to parse configuration file: Syntax error', $result['message']);
	}//end testABaseFileThatIsNotJsonFailsTheImportWithTheReason()

	/**
	 * A malformed fragment is skipped with a warning naming it; the base survives.
	 *
	 * @return void
	 */
	public function testAMalformedFragmentIsSkippedWithAWarning(): void {
		$dir = sys_get_temp_dir() . '/decidiq-fragments-' . bin2hex(random_bytes(4));
		mkdir($dir);
		file_put_contents($dir . '/10-bad.json', '{"components": ');
		$fragmentDir = SettingsService::fragmentDirectory();
		FunctionShadow::override(
			'glob',
			static fn (array $args, callable $real): mixed => ($args[0] === $fragmentDir . '/*.json') ? [$dir . '/10-bad.json'] : $real(...$args)
		);
		$service = $this->service();
		$this->logger->expects($this->once())->method('warning')
			->with('Decidiq: skipping malformed register fragment 10-bad.json: Syntax error');

		try {
			$merged = $service->mergedRegisterConfig();
		} finally {
			unlink($dir . '/10-bad.json');
			rmdir($dir);
		}

		$this->assertNotSame([], $merged);
		$this->assertArrayHasKey('components', $merged);
	}//end testAMalformedFragmentIsSkippedWithAWarning()

	/**
	 * A directory whose listing fails merges nothing and signs nothing.
	 *
	 * @return void
	 */
	public function testAFragmentDirectoryThatCannotBeListedMergesNothing(): void {
		FunctionShadow::override('glob', static fn (array $args, callable $real): mixed => false);

		$this->assertSame(
			[['base' => 1], ''],
			(new RegisterFragmentMerger())->mergeDirectory(configData: ['base' => 1], fragmentDir: sys_get_temp_dir())
		);
	}//end testAFragmentDirectoryThatCannotBeListedMergesNothing()

	/**
	 * The shipped schemas are the merged descriptor's schemas.
	 *
	 * @return void
	 */
	public function testShippedSchemasAreTheMergedDescriptorsSchemas(): void {
		$schemas = $this->service()->shippedSchemas();

		$this->assertSame(SettingsService::shippedRegisterDescriptor()['components']['schemas'], $schemas);
		$this->assertArrayHasKey('Meeting', $schemas);
	}//end testShippedSchemasAreTheMergedDescriptorsSchemas()
}//end class
