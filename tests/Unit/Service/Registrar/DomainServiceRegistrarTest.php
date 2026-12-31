<?php

/**
 * What DomainServiceRegistrar registers, and what its factories resolve to.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Registrar;

use OCA\Decidiq\Mcp\McpProviderListener;
use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCA\Decidiq\Service\EIDASSignatureService;
use OCA\Decidiq\Service\IEIDASSignatureService;
use OCA\Decidiq\Service\ITranslationAdapter;
use OCA\Decidiq\Service\LogEIDASSignatureService;
use OCA\Decidiq\Service\NextcloudTranslationAdapter;
use OCA\Decidiq\Service\Registrar\DomainServiceRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the MCP provider alias, that eIDAS signing resolves to the delegating
 * service only when integriq's CallService resolves (else the dormant log
 * service), and that the translation adapter is the log adapter built from the
 * container and logger.
 */
#[CoversClass(\OCA\Decidiq\Service\Registrar\DomainServiceRegistrar::class)]
#[UsesClass(\OCA\Decidiq\Service\ContractBindings::class)]
#[UsesClass(\OCA\Decidiq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Decidiq\Service\NextcloudTranslationAdapter::class)]
class DomainServiceRegistrarTest extends TestCase {

	/**
	 * Aliases registered: alias => target.
	 *
	 * @var array<string, string>
	 */
	private array $aliases = [];

	/**
	 * Factories registered: name => factory.
	 *
	 * @var array<string, callable>
	 */
	private array $factories = [];

	/**
	 * Listeners registered: event => listener.
	 *
	 * @var array<string, string>
	 */
	private array $listeners = [];

	/**
	 * Register into a recording context.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target): void {
				$this->aliases[$alias] = $target;
			}
		);
		$context->method('registerEventListener')->willReturnCallback(
			function (string $event, string $listener): void {
				$this->listeners[$event] = $listener;
			}
		);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory): void {
				$this->factories[$name] = $factory;
			}
		);

		(new DomainServiceRegistrar())->register(context: $context);
	}//end setUp()

	/**
	 * The MCP tool provider is announced on OpenRegister's registration event, not aliased.
	 *
	 * @return void
	 */
	public function testTheMcpToolProviderIsAnnouncedOnTheEvent(): void {
		$this->assertSame(expected: McpProviderListener::class, actual: $this->listeners[RegisterMcpToolProvidersEvent::class] ?? null);
		$this->assertArrayNotHasKey(key: 'OCA\\OpenRegister\\Mcp\\IMcpToolProvider::decidiq', array: $this->aliases);
		$this->assertGreaterThan(1, count($this->aliases), 'the contract bindings are registered too');
	}//end testTheMcpToolProviderIsAnnouncedOnTheEvent()

	/**
	 * With filinq enabled, eIDAS signing goes through filinq's rail.
	 *
	 * @spec openspec/changes/archive/2026-11-29-sign-through-the-filinq-rail/tasks.md#task-4
	 *
	 * @return void
	 */
	public function testEidasDelegatesWhenFilinqIsEnabled(): void {
		$delegating = $this->createMock(IEIDASSignatureService::class);
		$container = $this->container(
			services: [EIDASSignatureService::class => $delegating, IAppManager::class => $this->appManager(enabled: ['filinq'])],
			callService: false
		);

		$this->assertSame($delegating, ($this->factories[IEIDASSignatureService::class])($container));
	}//end testEidasDelegatesWhenFilinqIsEnabled()

	/**
	 * Without filinq, eIDAS signing is the dormant log service, even when
	 * integriq is there: no integriq Source signs any more.
	 *
	 * @spec openspec/changes/archive/2026-11-29-sign-through-the-filinq-rail/tasks.md#task-4
	 *
	 * @return void
	 */
	public function testEidasIsDormantWithoutFilinq(): void {
		$dormant = $this->createMock(IEIDASSignatureService::class);
		$container = $this->container(
			services: [LogEIDASSignatureService::class => $dormant, IAppManager::class => $this->appManager(enabled: ['integriq'])],
			callService: true
		);

		$this->assertSame($dormant, ($this->factories[IEIDASSignatureService::class])($container));
	}//end testEidasIsDormantWithoutFilinq()

	/**
	 * The translation adapter is the Nextcloud TaskProcessing adapter.
	 *
	 * @return void
	 */
	public function testTheTranslationAdapterIsTheNextcloudAdapter(): void {
		$container = $this->container(
			services: [ContainerInterface::class => $this->createMock(ContainerInterface::class), LoggerInterface::class => $this->createMock(LoggerInterface::class)],
			callService: false
		);

		$adapter = ($this->factories[ITranslationAdapter::class])($container);

		$this->assertInstanceOf(expected: NextcloudTranslationAdapter::class, actual: $adapter);
	}//end testTheTranslationAdapterIsTheNextcloudAdapter()

	/**
	 * An app manager with the given apps enabled.
	 *
	 * @param array<int, string> $enabled The enabled app ids.
	 *
	 * @return IAppManager
	 */
	private function appManager(array $enabled): IAppManager {
		$manager = $this->createMock(type: IAppManager::class);
		$manager->method('isEnabledForAnyone')->willReturnCallback(static fn (string $app): bool => in_array($app, $enabled, true));
		return $manager;
	}//end appManager()

	/**
	 * A container holding the given services; any CallService id resolves only when asked to.
	 *
	 * @param array<string, object> $services    Services by id.
	 * @param bool                  $callService Whether integriq's CallService resolves.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services, bool $callService): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services, $callService): object {
				if (str_ends_with($id, '\\Service\\CallService') === true) {
					if ($callService === true) {
						return new \stdClass();
					}

					throw new RuntimeException('not registered: ' . $id);
				}

				if (isset($services[$id]) === true) {
					return $services[$id];
				}

				throw new RuntimeException('not registered: ' . $id);
			}
		);

		return $container;
	}//end container()
}//end class
