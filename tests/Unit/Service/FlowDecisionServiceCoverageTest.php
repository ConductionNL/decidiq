<?php

/**
 * Unit tests for FlowDecisionService::readState on a failing read and on a
 * status word the reader does not know.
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
 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-004-the-step-advances-on-its-decision-not-on-a-signal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\DecisionIntegrationAuthorizationGuard;
use OCA\Decidiq\Service\DecisionIntegrationService;
use OCA\Decidiq\Service\FlowDecisionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A read that throws is unreadable; an unknown status waits as open.
 */
#[CoversClass(\OCA\Decidiq\Service\FlowDecisionService::class)]
class FlowDecisionServiceCoverageTest extends TestCase {

	private DecisionIntegrationService&MockObject $integration;

	private DecisionIntegrationAuthorizationGuard&MockObject $guard;

	private LoggerInterface&MockObject $logger;

	private FlowDecisionService $service;

	/**
	 * The service over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->integration = $this->createMock(type: DecisionIntegrationService::class);
		$this->guard       = $this->createMock(type: DecisionIntegrationAuthorizationGuard::class);
		$this->logger      = $this->createMock(type: LoggerInterface::class);
		$this->service     = new FlowDecisionService(integrationService: $this->integration, authorizationGuard: $this->guard, logger: $this->logger);
	}//end setUp()

	/**
	 * A guard that throws reads as unreadable and is logged.
	 *
	 * @return void
	 */
	public function testAThrowingReadIsUnreadableAndLogged(): void {
		$this->guard->method('resolveOutcomeReadAccess')->with('d-1', 'flow')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')->with(
			'Decidiq: could not read a flow decision',
			['decisionId' => 'd-1', 'actor' => 'flow', 'exception' => 'db down']
		);

		self::assertSame(
			expected: ['state' => 'unreadable', 'status' => '', 'envelope' => []],
			actual: $this->service->readState(decisionId: ' d-1 ', actorId: 'flow')
		);
	}//end testAThrowingReadIsUnreadableAndLogged()

	/**
	 * An unknown status reads as open, with a warning.
	 *
	 * @return void
	 */
	public function testAnUnknownStatusReadsAsOpen(): void {
		$envelope = ['status' => ' Deferred '];
		$this->guard->method('resolveOutcomeReadAccess')->willReturn('allowed');
		$this->integration->method('getOutcomeEnvelope')->with('d-1')->willReturn($envelope);
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: a flow decision carries a status this reader does not know; treating it as still open',
			['decisionId' => 'd-1', 'status' => 'deferred']
		);

		self::assertSame(
			expected: ['state' => 'open', 'status' => 'deferred', 'envelope' => $envelope],
			actual: $this->service->readState(decisionId: 'd-1', actorId: 'flow')
		);
	}//end testAnUnknownStatusReadsAsOpen()

	/**
	 * A known status logs nothing.
	 *
	 * @return void
	 */
	public function testAKnownStatusLogsNothing(): void {
		$this->guard->method('resolveOutcomeReadAccess')->willReturn('allowed');
		$this->integration->method('getOutcomeEnvelope')->willReturn(['status' => 'pending']);
		$this->logger->expects($this->never())->method('warning');

		self::assertSame(expected: 'open', actual: $this->service->readState(decisionId: 'd-1', actorId: 'flow')['state']);
	}//end testAKnownStatusLogsNothing()
}//end class
