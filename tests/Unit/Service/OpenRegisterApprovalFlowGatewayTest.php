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
use OCA\Decidiq\Tests\Support\FlowDoubles;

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
	/**
	 * A fake task as OpenRegister's TaskMapper hands it back.
	 *
	 * @param string $run      The run that raised it ('' for a standalone task).
	 * @param string $node     The node id.
	 * @param bool   $terminal Whether it has concluded.
	 *
	 * @return object The task.
	 */
	private static function task(string $run, string $node, bool $terminal = false): object {
		return new class($run, $node, $terminal) {
			public function __construct(private string $run, private string $node, private bool $terminal) {
			}

			public function getRunUuid(): string {
				return $this->run;
			}

			public function getNodeId(): string {
				return $this->node;
			}

			public function getIsTerminal(): bool {
				return $this->terminal;
			}

			public function getTitle(): string {
				return 'Endorse';
			}

			public function getAssignee(): string {
				return 'j.jansen';
			}

			public function getDueAt(): ?\DateTime {
				return new \DateTime('2026-12-10T00:00:00+00:00');
			}

			public function getUuid(): string {
				return 'task-' . $this->node;
			}

			public function getOutcome(): ?string {
				return $this->terminal ? 'approved' : null;
			}

			public function getCompletedBy(): ?string {
				return $this->terminal ? 'j.jansen' : null;
			}

			public function getCandidateUsers(): ?array {
				return ['lisa'];
			}

			public function getComment(): ?string {
				return $this->terminal ? 'Akkoord' : null;
			}

			public function getMetadata(): ?array {
				return ['flowNode' => $this->node];
			}

			public function getCreated(): ?\DateTime {
				return new \DateTime('2026-12-07T09:00:00+00:00');
			}

			public function getCompletedAt(): ?\DateTime {
				return $this->terminal ? new \DateTime('2026-12-08T09:00:00+00:00') : null;
			}
		};
	}//end task()

	/**
	 * Only open tasks of approval-route runs are read; other runs' and finished tasks are not.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testOpenRouteTasksAreTheOpenTasksOfApprovalRuns(): void {
		$tasks = $this->createMock(\OCA\OpenRegister\Db\TaskMapper::class);
		$tasks->method('findByObjectUuid')->with('item-1')->willReturn([
			self::task(run: 'run-1', node: 'step-1-1'),
			self::task(run: 'run-1', node: 'step-1-2', terminal: true),
			self::task(run: 'run-2', node: 'review'),
			self::task(run: '', node: ''),
		]);

		$runs = $this->createMock(\OCA\OpenRegister\Db\FlowRunMapper::class);
		$runs->method('findByUuid')->willReturnCallback(static function (string $uuid): FlowRun {
			$run = new FlowRun();
			$run->setUuid($uuid);
			$run->setFlowId('flow-of-' . $uuid);
			return $run;
		});

		$flows = $this->createMock(\OCA\OpenRegister\Db\FlowMapper::class);
		$flows->method('findByUuid')->willReturnCallback(
			static fn (string $uuid): object => FlowDoubles::flow(
				name: ($uuid === 'flow-of-run-1') ? 'decidiq-approval-route:route-1:v1' : 'pipelinq-intake',
				uuid: $uuid
			)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			['OCA\\OpenRegister\\Db\\TaskMapper', $tasks],
			['OCA\\OpenRegister\\Db\\FlowRunMapper', $runs],
			['OCA\\OpenRegister\\Db\\FlowMapper', $flows],
		]);

		$open = (new OpenRegisterApprovalFlowGateway($container, $this->createMock(IUserSession::class)))->openRouteTasksOn('item-1');

		$this->assertCount(1, $open);
		$this->assertSame('run-1', $open[0]['run']);
		$this->assertSame('step-1-1', $open[0]['node']);
		$this->assertSame('decidiq-approval-route:route-1:v1', $open[0]['flow']);
		$this->assertSame('j.jansen', $open[0]['assignee']);
		$this->assertSame('2026-12-10T00:00:00+00:00', $open[0]['dueAt']);
	}//end testOpenRouteTasksAreTheOpenTasksOfApprovalRuns()

	/**
	 * A run's flow is read once however many of its tasks there are, and a task without a run reads no flow at all.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testARunsFlowIsReadOnceAndATaskWithoutARunReadsNone(): void {
		$tasks = $this->createMock(\OCA\OpenRegister\Db\TaskMapper::class);
		$tasks->method('findByObjectUuid')->willReturn([
			self::task(run: 'run-1', node: 'step-1-1'),
			self::task(run: 'run-1', node: 'step-1-2', terminal: true),
			self::task(run: '', node: ''),
		]);

		$lookups = [];
		$runs    = $this->createMock(\OCA\OpenRegister\Db\FlowRunMapper::class);
		$runs->method('findByUuid')->willReturnCallback(static function (string $uuid) use (&$lookups): FlowRun {
			$lookups[] = $uuid;
			$run       = new FlowRun();
			$run->setUuid($uuid);
			$run->setFlowId('flow-of-' . $uuid);
			return $run;
		});

		$flows = $this->createMock(\OCA\OpenRegister\Db\FlowMapper::class);
		$flows->method('findByUuid')->willReturn(FlowDoubles::flow(name: 'decidiq-approval-route:route-1:v1', uuid: 'flow-of-run-1'));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			['OCA\\OpenRegister\\Db\\TaskMapper', $tasks],
			['OCA\\OpenRegister\\Db\\FlowRunMapper', $runs],
			['OCA\\OpenRegister\\Db\\FlowMapper', $flows],
		]);

		$rows = (new OpenRegisterApprovalFlowGateway($container, $this->createMock(IUserSession::class)))->routeTasksOn('item-1');

		$this->assertSame(['step-1-1', 'step-1-2'], array_column($rows, 'node'));
		$this->assertSame(['run-1'], $lookups);
	}//end testARunsFlowIsReadOnceAndATaskWithoutARunReadsNone()

	/**
	 * A run waiting at a step with no task (a committee step) reads as an open step with its agenda item.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAStepWaitingWithoutATaskIsAnOpenStep(): void {
		$tasks = $this->createMock(\OCA\OpenRegister\Db\TaskMapper::class);
		$tasks->method('findByObjectUuid')->willReturn([]);

		$run = new class {
			public function getUuid(): string {
				return 'run-1';
			}

			public function getFlowId(): string {
				return 'flow-1';
			}

			public function getMarking(): array {
				return ['step-2-1' => 1, 'order-2' => 0];
			}

			public function getContext(): array {
				return ['resumeState' => ['step-2-1' => ['agendaItem' => 'item-4']]];
			}
		};
		$runs = $this->createMock(\OCA\OpenRegister\Db\FlowRunMapper::class);
		$runs->method('findActive')->willReturn([$run]);

		$flow = FlowDoubles::flow(
			name: 'decidiq-approval-route:route-7:v1',
			uuid: 'flow-1',
			nodes: [['id' => 'step-2-1', 'label' => 'Commissie Ruimte']]
		);
		$flows = $this->createMock(\OCA\OpenRegister\Db\FlowMapper::class);
		$flows->method('findByUuid')->willReturn($flow);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			['OCA\\OpenRegister\\Db\\TaskMapper', $tasks],
			['OCA\\OpenRegister\\Db\\FlowRunMapper', $runs],
			['OCA\\OpenRegister\\Db\\FlowMapper', $flows],
		]);

		$rows = (new OpenRegisterApprovalFlowGateway($container, $this->createMock(IUserSession::class)))->routeTasksOn('dec-1');

		$this->assertCount(1, $rows);
		$this->assertSame(['', 'run-1', 'step-2-1', 'Commissie Ruimte', false, 'committee', 'item-4'], [$rows[0]['uuid'], $rows[0]['run'], $rows[0]['node'], $rows[0]['title'], $rows[0]['terminal'], $rows[0]['waitingOn'], $rows[0]['agendaItem']]);
	}//end testAStepWaitingWithoutATaskIsAnOpenStep()

	/**
	 * A step that already has an open task is listed once, as that task, not again as a committee wait.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAStepWithAnOpenTaskIsNotAlsoACommitteeWait(): void {
		$tasks = $this->createMock(\OCA\OpenRegister\Db\TaskMapper::class);
		$tasks->method('findByObjectUuid')->willReturn([self::task(run: 'run-1', node: 'step-2-1')]);

		$run = new class {
			public function getUuid(): string {
				return 'run-1';
			}

			public function getFlowId(): string {
				return 'flow-1';
			}

			public function getMarking(): array {
				return ['step-2-1' => 1];
			}

			public function getContext(): array {
				return [];
			}
		};
		$runs = $this->createMock(\OCA\OpenRegister\Db\FlowRunMapper::class);
		$runs->method('findActive')->willReturn([$run]);
		$runs->method('findByUuid')->willReturnCallback(static function (string $uuid): FlowRun {
			$found = new FlowRun();
			$found->setUuid($uuid);
			$found->setFlowId('flow-1');
			return $found;
		});

		$flows = $this->createMock(\OCA\OpenRegister\Db\FlowMapper::class);
		$flows->method('findByUuid')->willReturn(
			FlowDoubles::flow(name: 'decidiq-approval-route:route-7:v1', uuid: 'flow-1', nodes: [['id' => 'step-2-1', 'label' => 'Wethouder']])
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			['OCA\\OpenRegister\\Db\\TaskMapper', $tasks],
			['OCA\\OpenRegister\\Db\\FlowRunMapper', $runs],
			['OCA\\OpenRegister\\Db\\FlowMapper', $flows],
		]);

		$rows = (new OpenRegisterApprovalFlowGateway($container, $this->createMock(IUserSession::class)))->routeTasksOn('dec-1');

		$this->assertCount(1, $rows);
		$this->assertSame('', $rows[0]['waitingOn'] ?? '');
		$this->assertSame('j.jansen', $rows[0]['assignee']);
	}//end testAStepWithAnOpenTaskIsNotAlsoACommitteeWait()
}//end class
