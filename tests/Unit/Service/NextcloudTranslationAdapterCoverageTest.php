<?php

/**
 * Unit tests for NextcloudTranslationAdapter's degraded paths (manager, task types, provider id).
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\NextcloudTranslationAdapter;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for NextcloudTranslationAdapter.
 */
#[CoversClass(\OCA\Decidiq\Service\NextcloudTranslationAdapter::class)]
class NextcloudTranslationAdapterCoverageTest extends TestCase {

	/**
	 * An adapter whose container answers the given manager.
	 *
	 * @param mixed                $manager What the container returns for IManager.
	 * @param LoggerInterface|null $logger  The logger.
	 *
	 * @return NextcloudTranslationAdapter
	 */
	private function adapter(mixed $manager, ?LoggerInterface $logger=null): NextcloudTranslationAdapter {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(IManager::class)->willReturn($manager);
		return new NextcloudTranslationAdapter(container: $container, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end adapter()

	/**
	 * Something other than a TaskProcessing manager in the container means no translation.
	 *
	 * @return void
	 */
	public function testAForeignManagerIsUnavailable(): void {
		$adapter = $this->adapter(new \stdClass());

		$this->assertFalse($adapter->isAvailable());
		$this->assertSame('none', $adapter->translate('Hallo', 'nl', 'en')['provider']);
	}//end testAForeignManagerIsUnavailable()

	/**
	 * Unreadable task types are logged and mean unavailable.
	 *
	 * @return void
	 */
	public function testUnreadableTaskTypesAreUnavailable(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('getAvailableTaskTypeIds')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('debug')
			->with('Decidiq: the TaskProcessing task types could not be read', ['error' => 'db down']);

		$this->assertFalse($this->adapter($manager, $logger)->isAvailable());
	}//end testUnreadableTaskTypesAreUnavailable()

	/**
	 * Without a resolvable preferred provider the answer names TaskProcessing itself.
	 *
	 * @return void
	 */
	public function testAnUnknownProviderIsReportedAsTaskProcessing(): void {
		$result = new Task(NextcloudTranslationAdapter::TASK_TYPE, [], 'decidiq', null);
		$result->setStatus(Task::STATUS_SUCCESSFUL);
		$result->setOutput(['output' => 'Hello']);
		$manager = $this->createMock(IManager::class);
		$manager->method('getAvailableTaskTypeIds')->willReturn([NextcloudTranslationAdapter::TASK_TYPE]);
		$manager->method('getPreferredProvider')->willThrowException(new RuntimeException('none preferred'));
		$manager->expects($this->once())->method('runTask')->willReturn($result);

		$this->assertSame(
			['success' => true, 'text' => 'Hello', 'provider' => 'taskprocessing', 'message' => 'Translated via Nextcloud TaskProcessing.'],
			$this->adapter($manager)->translate('Hallo', 'nl', 'en')
		);
	}//end testAnUnknownProviderIsReportedAsTaskProcessing()

}//end class
