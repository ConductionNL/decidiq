<?php

/**
 * FlowNodeRegistrar registers the flow listeners only when the engine exists.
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
 * @spec openspec/changes/archive/2026-10-07-flow-request-decision-node/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\AppInfo;

use OCA\Decidiq\Listener\Registrar\CrossAppEventRegistrar;
use OCA\Decidiq\Listener\Registrar\FlowNodeRegistrar;
use OCA\Decidiq\Event\DecisionConcludedEvent;
use OCA\Decidiq\Flow\DecidiqFlowNodeListener;
use OCA\Decidiq\Listener\ApprovalRunEndedListener;
use OCA\Decidiq\Listener\FlowDecisionConcludedListener;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCA\Decidiq\Flow\DecidiqPrincipalResolverListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The wiring is asserted from the CALLER: what CrossAppEventRegistrar, which
 * Application::register() calls, hands the registration context.
 * Application.php itself is excluded from unit coverage (it extends the
 * server's App), so a source check pins that it calls that registrar.
 *
 *
 * @spec openspec/changes/archive/2026-10-07-flow-request-decision-node/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
 */
#[CoversClass(\OCA\Decidiq\Listener\Registrar\FlowNodeRegistrar::class)]
#[UsesClass(\OCA\Decidiq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Decidiq\Listener\Registrar\CrossAppEventRegistrar::class)]
#[UsesClass(\OCA\Decidiq\Listener\Registrar\FilesEventRegistrar::class)]
#[UsesClass(\OCA\Decidiq\Listener\Registrar\TaskProcessingEventRegistrar::class)]
#[UsesClass(\OCA\Decidiq\Support\FleetAppId::class)]
class FlowNodeRegistrarTest extends TestCase {

	/**
	 * Run the registrar and collect what it registered.
	 *
	 * @param FlowNodeRegistrar $registrar The registrar
	 *
	 * @return array<int, array{0: string, 1: string}> [event, listener] pairs
	 */
	private function registrations(FlowNodeRegistrar $registrar): array {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		$registrar->register(context: $context);

		return $registered;
	}//end registrations()

	public function testWithTheEngineBothListenersAreRegistered(): void {
		$expected = [
			[RegisterFlowNodesEvent::class, DecidiqFlowNodeListener::class],
			[DecisionConcludedEvent::class, FlowDecisionConcludedListener::class],
		];
		// A full-server run has OpenRegister's run-terminal event as well, and
		// the registrar then subscribes the route-run listener before the resolver.
		if (class_exists('OCA\\OpenRegister\\Event\\FlowRunTerminalEvent') === true) {
			$expected[] = ['OCA\\OpenRegister\\Event\\FlowRunTerminalEvent', ApprovalRunEndedListener::class];
		}

		$expected[] = [RegisterPrincipalResolversEvent::class, DecidiqPrincipalResolverListener::class];

		self::assertSame($expected, $this->registrations(registrar: new FlowNodeRegistrar()));
	}//end testWithTheEngineBothListenersAreRegistered()

	public function testWithoutTheEngineNothingIsRegisteredAndNothingThrows(): void {
		self::assertSame(
			[],
			$this->registrations(registrar: new FlowNodeRegistrar(engineEvent: 'OCA\\OpenRegister\\Service\\Flow\\NoSuchEngineEvent'))
		);
	}//end testWithoutTheEngineNothingIsRegisteredAndNothingThrows()

	public function testTheCrossAppRegistrarCallsItFromTheApplication(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new CrossAppEventRegistrar())->register(context: $context);

		self::assertContains([RegisterFlowNodesEvent::class, DecidiqFlowNodeListener::class], $registered);
		self::assertContains([DecisionConcludedEvent::class, FlowDecisionConcludedListener::class], $registered);

		$application = (string)file_get_contents(__DIR__ . '/../../../lib/AppInfo/Application.php');
		self::assertStringContainsString('(new CrossAppEventRegistrar())->register(context: $context);', $application);
	}//end testTheCrossAppRegistrarCallsItFromTheApplication()

	/**
	 * With OpenRegister's run-terminal event a route that ran as a flow is
	 * concluded by ApprovalRunEndedListener. Runs in its own process so the
	 * stub event it declares cannot reach another test.
	 *
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testWithTheRunTerminalEventTheRunEndedListenerIsRegistered(): void {
		// A full-server run has OpenRegister's own event; declare one only without it.
		if (class_exists('OCA\\OpenRegister\\Event\\FlowRunTerminalEvent') === false) {
			eval('namespace OCA\\OpenRegister\\Event; class FlowRunTerminalEvent extends \\OCP\\EventDispatcher\\Event {}');
		}

		$registered = $this->registrations(registrar: new FlowNodeRegistrar());

		self::assertSame([DecisionConcludedEvent::class, FlowDecisionConcludedListener::class], $registered[1]);
		self::assertSame(['OCA\\OpenRegister\\Event\\FlowRunTerminalEvent', ApprovalRunEndedListener::class], $registered[2]);
	}//end testWithTheRunTerminalEventTheRunEndedListenerIsRegistered()
}//end class
