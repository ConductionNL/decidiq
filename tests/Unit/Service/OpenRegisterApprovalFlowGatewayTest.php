<?php

/**
 * Unit tests for OpenRegisterApprovalFlowGateway::startRun: a sent route's run
 * reaches its first step in the same request.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\OpenRegisterApprovalFlowGateway;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancerInterface;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

class OpenRegisterApprovalFlowGatewayTest extends TestCase {

	/**
	 * The runs the advancer was handed.
	 *
	 * @var list<FlowRun>
	 */
	private array $advanced = [];

	/**
	 * A gateway whose OpenRegister queues a run in $queued state and advances it to $reached.
	 *
	 * @param string      $queued  The status queueRun answers with.
	 * @param string      $reached The status the first pass ends in.
	 * @param string|null $error   The failed pass's error.
	 *
	 * @return OpenRegisterApprovalFlowGateway The gateway.
	 */
	private function gateway(string $queued, string $reached, ?string $error = null): OpenRegisterApprovalFlowGateway {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus($queued);

		$runs = new class($run) {
			public ?FlowRunQueueOptions $options = null;

			public function __construct(private FlowRun $run) {
			}

			public function queueRun(string $flowId, FlowRunQueueOptions $options): FlowRun {
				$this->options = $options;
				return $this->run;
			}
		};

		$advancer = $this->createMock(FlowRunAdvancerInterface::class);
		$advancer->method('advance')->willReturnCallback(function (FlowRun $run, bool $rethrow) use ($reached, $error): FlowRun {
			$this->assertFalse($rethrow);
			$this->advanced[] = $run;
			$run->setStatus($reached);
			$run->setError($error);
			return $run;
		});

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			['OCA\\OpenRegister\\Service\\Flow\\FlowRunService', $runs],
			[FlowRunAdvancerInterface::class, $advancer],
		]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('secretaris');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new OpenRegisterApprovalFlowGateway($container, $session);
	}//end gateway()

	/**
	 * The queued run is walked to its first step before the send returns.
	 */
	public function testAQueuedRunReachesItsFirstStepInTheSendingRequest(): void {
		$this->assertSame('run-1', $this->gateway(queued: 'queued', reached: 'suspended')->startRun('flow-1', 'decision-1'));
		$this->assertCount(1, $this->advanced);
	}//end testAQueuedRunReachesItsFirstStepInTheSendingRequest()

	/**
	 * A run OpenRegister parked (a delegation awaiting consent) is left parked.
	 */
	public function testAParkedRunIsNotAdvanced(): void {
		$this->assertSame('run-1', $this->gateway(queued: 'awaiting', reached: 'suspended')->startRun('flow-1', 'decision-1'));
		$this->assertSame([], $this->advanced);
	}//end testAParkedRunIsNotAdvanced()

	/**
	 * A first pass that fails refuses the send, so the decision is not marked running.
	 */
	public function testAFailedFirstPassRefusesTheSend(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The approval route could not start: Subject "decision-1" no longer exists.');

		$this->gateway(queued: 'queued', reached: 'failed', error: 'Subject "decision-1" no longer exists.')->startRun('flow-1', 'decision-1');
	}//end testAFailedFirstPassRefusesTheSend()
}//end class
