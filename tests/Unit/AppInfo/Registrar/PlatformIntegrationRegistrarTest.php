<?php

/**
 * Unit tests for PlatformIntegrationRegistrar: search, guard, widget and notifier registration.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\AppInfo\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\AppInfo\Registrar;

use OCA\Decidiq\AppInfo\Registrar\PlatformIntegrationRegistrar;
use OCA\Decidiq\Dashboard\DecidiqDashboardWidget;
use OCA\Decidiq\Kernel\Contracts\DashboardWidgetServiceInterface;
use OCA\Decidiq\Listener\PortalCreateOpenParentGuardListener;
use OCA\Decidiq\Notification\Notifier;
use OCA\Decidiq\Search\DecidiqSearchProvider;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for PlatformIntegrationRegistrar.
 *
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */
#[CoversClass(\OCA\Decidiq\AppInfo\Registrar\PlatformIntegrationRegistrar::class)]
#[UsesClass(\OCA\Decidiq\Search\DecidiqSearchProvider::class)]
#[UsesClass(\OCA\Decidiq\Dashboard\DecidiqDashboardWidget::class)]
class PlatformIntegrationRegistrarTest extends TestCase {

	/**
	 * Every integration is registered and each service factory builds its class from the container.
	 *
	 * @return void
	 */
	public function testRegisterWiresEveryIntegration(): void {
		$factories = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(2))
			->method('registerService')
			->willReturnCallback(
				static function (string $name, \Closure $factory) use (&$factories): void {
					$factories[$name] = $factory;
				}
			);
		$context->expects($this->once())->method('registerSearchProvider')->with(DecidiqSearchProvider::class);
		$context->expects($this->once())->method('registerDashboardWidget')->with(DecidiqDashboardWidget::class);
		$context->expects($this->once())->method('registerNotifierService')->with(Notifier::class);
		$context->expects($this->once())
			->method('registerEventListener')
			->with(ObjectCreatingEvent::class, PortalCreateOpenParentGuardListener::class);

		(new PlatformIntegrationRegistrar())->register($context);

		$this->assertSame([DecidiqSearchProvider::class, DecidiqDashboardWidget::class], array_keys($factories));

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);
		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->exactly(2))->method('get')->with('decidiq')->willReturn($l10n);
		$services = [
			ObjectServiceInterface::class          => $this->createMock(ObjectServiceInterface::class),
			IURLGenerator::class                   => $this->createMock(IURLGenerator::class),
			IFactory::class                        => $factory,
			LoggerInterface::class                 => $this->createMock(LoggerInterface::class),
			ITimeFactory::class                    => $this->createMock(ITimeFactory::class),
			DashboardWidgetServiceInterface::class => $this->createMock(DashboardWidgetServiceInterface::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id) => $services[$id]);

		$this->assertInstanceOf(DecidiqSearchProvider::class, $factories[DecidiqSearchProvider::class]($container));
		$widget = $factories[DecidiqDashboardWidget::class]($container);
		$this->assertInstanceOf(DecidiqDashboardWidget::class, $widget);
		$this->assertSame('nl:Decidiq', $widget->getTitle());
	}//end testRegisterWiresEveryIntegration()

}//end class
