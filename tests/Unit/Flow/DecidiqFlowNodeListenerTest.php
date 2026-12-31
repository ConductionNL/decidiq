<?php

/**
 * DecidiqFlowNodeListener puts decidiq.request-decision in the engine's catalogue.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Flow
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

namespace OCA\Decidiq\Tests\Unit\Flow;

use OCA\Decidiq\Flow\DecidiqFlowNodeListener;
use OCA\Decidiq\Flow\DecidiqRequestDecisionNode;
use OCA\Decidiq\Service\FlowDecisionService;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use stdClass;

/**
 * Asserted through the catalogue, not through the listener's internals: the
 * REAL registration event carries a registry, and the test reads the node back
 * out of it by the id a flow document names.
 *
 *
 * @spec openspec/changes/archive/2026-10-07-flow-request-decision-node/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
 */
#[CoversClass(\OCA\Decidiq\Flow\DecidiqFlowNodeListener::class)]
#[UsesClass(\OCA\Decidiq\Flow\DecidiqRequestDecisionNode::class)]
#[UsesClass(\OCA\Decidiq\Flow\DecidiqCommitteeStepNode::class)]
class DecidiqFlowNodeListenerTest extends TestCase {

	public function testTheEngineCatalogueHoldsTheNode(): void {
		$node = new DecidiqRequestDecisionNode(
			$this->getMockBuilder(FlowDecisionService::class)->disableOriginalConstructor()->onlyMethods(['raise', 'readState'])->getMock(),
			$this->createMock(IL10N::class),
			new NullLogger()
		);

		$committee = new \OCA\Decidiq\Flow\DecidiqCommitteeStepNode(
			$this->createMock(\OCA\Decidiq\Service\CommitteeMeetingAgenda::class),
			$this->createMock(IL10N::class),
			new NullLogger()
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			[DecidiqRequestDecisionNode::class, $node],
			[\OCA\Decidiq\Flow\DecidiqCommitteeStepNode::class, $committee],
		]);

		$registry = new FlowNodeRegistry(dispatcher: $this->createMock(IEventDispatcher::class), logger: new NullLogger());
		(new DecidiqFlowNodeListener($container, new NullLogger()))->handle(new RegisterFlowNodesEvent($registry));

		self::assertSame($node, $registry->get('decidiq.request-decision'));
		self::assertSame($committee, $registry->get('decidiq.committee-step'));
	}//end testTheEngineCatalogueHoldsTheNode()

	public function testANodeThatCannotBeBuiltIsLeftOutWithoutThrowing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('interface not found'));

		$registry = new FlowNodeRegistry(dispatcher: $this->createMock(IEventDispatcher::class), logger: new NullLogger());
		(new DecidiqFlowNodeListener($container, new NullLogger()))->handle(new RegisterFlowNodesEvent($registry));

		self::assertSame([], $registry->all());
	}//end testANodeThatCannotBeBuiltIsLeftOutWithoutThrowing()

	public function testAnyOtherEventIsIgnored(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');

		(new DecidiqFlowNodeListener($container, new NullLogger()))->handle(new Event());
	}//end testAnyOtherEventIsIgnored()
	public function testAFailedConstructionIsLoggedWithTheNodeAndReason(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('interface not found'));

		$warned = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::exactly(2))
			->method('warning')
			->willReturnCallback(
				static function (string $message, array $context) use (&$warned): void {
					self::assertSame('Decidiq: could not construct a flow node; it will not be offered', $message);
					self::assertSame('interface not found', $context['error']);
					$warned[] = $context['node'];
				}
			);

		$registry = new FlowNodeRegistry(dispatcher: $this->createMock(IEventDispatcher::class), logger: new NullLogger());
		(new DecidiqFlowNodeListener($container, $logger))->handle(new RegisterFlowNodesEvent($registry));

		self::assertSame([DecidiqRequestDecisionNode::class, \OCA\Decidiq\Flow\DecidiqCommitteeStepNode::class], $warned);
	}//end testAFailedConstructionIsLoggedWithTheNodeAndReason()

	public function testAResolvedObjectThatIsNotAFlowNodeIsNotRegistered(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new stdClass());

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');

		$registry = new FlowNodeRegistry(dispatcher: $this->createMock(IEventDispatcher::class), logger: new NullLogger());
		(new DecidiqFlowNodeListener($container, $logger))->handle(new RegisterFlowNodesEvent($registry));

		self::assertSame([], $registry->all());
	}//end testAResolvedObjectThatIsNotAFlowNodeIsNotRegistered()
}//end class
