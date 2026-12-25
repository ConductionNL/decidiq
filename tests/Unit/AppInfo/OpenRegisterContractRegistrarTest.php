<?php

/**
 * The OpenRegister contract registrar binds each published interface to its
 * implementation by alias, without resolving anything at registration.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\AppInfo;

use OCA\Decidiq\AppInfo\Registrar\OpenRegisterContractRegistrar;
use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\OpenRegisterApprovalFlowGateway;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSlugResolverInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\AppInfo\Registrar\OpenRegisterContractRegistrar::class)]
class OpenRegisterContractRegistrarTest extends TestCase {

	/**
	 * Every contract is aliased to its implementation, and nothing else is registered.
	 *
	 * @return void
	 */
	public function testEveryContractIsAliasedToItsImplementation(): void {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);
		$context->expects($this->never())->method('registerService');

		(new OpenRegisterContractRegistrar())->register($context);

		$this->assertSame(
			[
				ObjectServiceInterface::class => 'OCA\OpenRegister\Service\ObjectService',
				RegisterSlugResolverInterface::class => 'OCA\OpenRegister\Service\RegisterSlugResolver',
				ApprovalFlowGateway::class => OpenRegisterApprovalFlowGateway::class,
			],
			$aliases
		);
	}//end testEveryContractIsAliasedToItsImplementation()
}//end class
