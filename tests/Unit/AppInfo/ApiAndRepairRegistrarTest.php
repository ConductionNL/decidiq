<?php

/**
 * ApiAndRepairRegistrar registers the API contract middleware and the value
 * migration's database port.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\AppInfo;

use OCA\Decidiq\AppInfo\Registrar\ApiAndRepairRegistrar;
use OCA\Decidiq\Middleware\ApiContractMiddleware;
use OCA\Decidiq\Repair\DbValueMigrationGateway;
use OCA\Decidiq\Repair\ValueMigrationGateway;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Application.php is excluded from unit coverage (it extends the server's
 * App), so the registrar it calls first is asserted here, plus a source check
 * that Application still calls it before any other registrar.
 *
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-1
 */
#[CoversClass(\OCA\Decidiq\AppInfo\Registrar\ApiAndRepairRegistrar::class)]
class ApiAndRepairRegistrarTest extends TestCase {

	/**
	 * The middleware is registered and the port resolves to the database gateway.
	 *
	 * @return void
	 */
	public function testRegistersTheMiddlewareAndBindsThePortToTheDatabaseGateway(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())
			->method('registerMiddleware')
			->with(ApiContractMiddleware::class);

		$factory = null;
		$context->expects($this->once())
			->method('registerService')
			->willReturnCallback(
				function (string $name, callable $callable) use (&$factory): void {
					$this->assertSame(ValueMigrationGateway::class, $name);
					$factory = $callable;
				}
			);

		(new ApiAndRepairRegistrar())->register(context: $context);

		$gateway   = $this->createMock(ValueMigrationGateway::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with(DbValueMigrationGateway::class)
			->willReturn($gateway);

		$this->assertSame($gateway, $factory($container));
	}//end testRegistersTheMiddlewareAndBindsThePortToTheDatabaseGateway()

	/**
	 * Application calls the registrar before any other, so the middleware stays
	 * the first one registered (afterController runs in reverse order).
	 *
	 * @return void
	 */
	public function testApplicationCallsItFirst(): void {
		$source = (string) file_get_contents(__DIR__ . '/../../../lib/AppInfo/Application.php');
		$body   = substr($source, (int) strpos($source, 'public function register('));

		$this->assertSame(
			(int) strpos($body, '->register(context: $context)'),
			(int) strpos($body, '(new ApiAndRepairRegistrar())->register(context: $context)') + strlen('(new ApiAndRepairRegistrar())')
		);
	}//end testApplicationCallsItFirst()
}//end class
