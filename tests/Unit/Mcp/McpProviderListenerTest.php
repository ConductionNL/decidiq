<?php

/**
 * Tests for McpProviderListener.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/mcp-tools/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Mcp;

use OCA\Decidiq\Mcp\DecidiqToolProvider;
use OCA\Decidiq\Mcp\McpProviderListener;
use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Decidiq announces its tool provider on OpenRegister's registration event.
 */
class McpProviderListenerTest extends TestCase {

	/**
	 * The listener puts Decidiq's provider on the collector.
	 *
	 * @return void
	 */
	public function testTheProviderIsRegisteredOnTheEvent(): void {
		$provider = $this->createMock(originalClassName: DecidiqToolProvider::class);
		$event = new RegisterMcpToolProvidersEvent();

		(new McpProviderListener(provider: $provider))->handle(event: $event);

		$this->assertSame(expected: [$provider], actual: $event->getProviders());
	}//end testTheProviderIsRegisteredOnTheEvent()

	/**
	 * Another event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$provider = $this->createMock(originalClassName: DecidiqToolProvider::class);

		(new McpProviderListener(provider: $provider))->handle(event: new Event());

		$this->addToAssertionCount(count: 1);
	}//end testAnotherEventIsIgnored()
}//end class
