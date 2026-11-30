<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalStageTaskProjector;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\OpenRegister\Service\Task\TaskTrigger;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the task-inbox projection of active approval stages.
 *
 * The invariant worth pinning is the DIRECTION of dependence: the stages are
 * the engine and the tasks are a mirror. An instance with no task surface at
 * all must see every route conclude identically, so the projector's absence,
 * refusal or partial failure may cost visibility and nothing else.
 */
class ApprovalStageTaskProjectorTest extends TestCase {

	/**
	 * A recording fake of OR's flow-task service.
	 *
	 * @var object
	 */
	private object $tasks;

	/**
	 * Stage patches written back to the store.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>, 2: string|null}>
	 */
	private array $stagePatches = [];

	/**
	 * Patches that only set who a stage waits on, kept apart from the task linkage.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>, 2: string|null}>
	 */
	private array $waitingPatches = [];

	/**
	 * Build the fake task surface.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->tasks = new class {
			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $imported = [];

			/**
			 * @var array<int, string>
			 */
			public array $consumed = [];

			/**
			 * @var array<int, TaskTrigger>
			 */
			public array $triggers = [];

			/**
			 * Import a task.
			 *
			 * @param array<string, mixed> $data The task data.
			 * @param string|null $actor The actor.
			 *
			 * @return object A task answering getUuid().
			 */
			public function import(array $data, ?string $actor): object {
				$this->imported[] = $data;

				// OpenRegister's Task serves getUuid() through Entity::__call, not as a declared method.
				return new class {
					/**
					 * The uuid.
					 *
					 * @var string
					 */
					protected string $uuid = 'task-1';

					/**
					 * Serve getX() for a declared property, as Entity::__call does.
					 *
					 * @param string            $name      The method.
					 * @param array<int, mixed> $arguments The arguments.
					 *
					 * @return mixed The property value.
					 */
					public function __call(string $name, array $arguments): mixed {
						$property = lcfirst(substr($name, 3));
						if (str_starts_with($name, 'get') === true && property_exists($this, $property) === true) {
							return $this->$property;
						}

						throw new \BadMethodCallException($name);
					}
				};
			}

			/**
			 * Consume a task.
			 *
			 * @param string      $uuid    The task uuid.
			 * @param TaskTrigger $trigger The consuming source and reason.
			 *
			 * @return void
			 */
			public function consume(string $uuid, TaskTrigger $trigger): void {
				$this->consumed[] = $uuid;
				$this->triggers[] = $trigger;
			}
		};
	}

	/**
	 * The projector under test.
	 *
	 * @param bool $withTaskService Whether the container resolves the surface.
	 *
	 * @return ApprovalStageTaskProjector The projector.
	 */
	private function projector(bool $withTaskService = true): ApprovalStageTaskProjector {
		$container = $this->createMock(ContainerInterface::class);
		if ($withTaskService === true) {
			$container->method('get')->willReturn($this->tasks);
		} else {
			$container->method('get')->willThrowException(new RuntimeException('no task surface on this release'));
		}

		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('patch')->willReturnCallback(
			function (string $schema, array $data, string $uuid) : array {
				if (array_keys($data) === ['waitingOn']) {
					$this->waitingPatches[] = [$schema, $data, $uuid];

					return ($data + ['id' => $uuid]);
				}

				$this->stagePatches[] = [$schema, $data, $uuid];

				return ($data + ['id' => $uuid]);
			}
		);

		return new ApprovalStageTaskProjector($store, $container, $this->createMock(LoggerInterface::class));
	}

	/**
	 * An active person-assigned stage opens a task and records the linkage.
	 *
	 * @return void
	 */
	public function testAnActiveAssignedStageOpensATask(): void {
		$this->projector()->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'sequence' => 1, 'status' => 'active', 'stageType' => 'endorsement', 'assignedPerson' => 'alice', 'label' => 'Paraaf', 'taskUuid' => ''],
			],
		);

		$this->assertCount(1, $this->tasks->imported);
		$imported = $this->tasks->imported[0];
		$this->assertSame('alice', $imported['assignee']);
		$this->assertSame('v-1', $imported['objectUuid']);
		$this->assertSame(ApprovalStageTaskProjector::TEMPLATE_ID, $imported['templateId']);
		$this->assertSame('s-1', $imported['nodeId']);

		$this->assertSame([['decision-stage', ['taskUuid' => 'task-1'], 's-1']], $this->stagePatches);
	}

	/**
	 * A stage that stopped waiting has its task consumed and the linkage cleared.
	 *
	 * @return void
	 */
	public function testADecidedStageClosesItsTask(): void {
		$this->projector()->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'sequence' => 1, 'status' => 'decided', 'assignedPerson' => 'alice', 'taskUuid' => 'task-1'],
			],
		);

		$this->assertSame(['task-1'], $this->tasks->consumed);
		$this->assertSame('decidiq:approval-stage', $this->tasks->triggers[0]->source);
		$this->assertSame('The approval stage this task asked about is no longer awaiting an answer.', $this->tasks->triggers[0]->reason);
		$this->assertSame([['decision-stage', ['taskUuid' => ''], 's-1']], $this->stagePatches);
	}

	/**
	 * A stage whose task already matches its state is left alone.
	 *
	 * @return void
	 */
	public function testAMatchingStageIsLeftAlone(): void {
		$this->projector()->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'sequence' => 1, 'status' => 'active', 'assignedPerson' => 'alice', 'taskUuid' => 'task-1'],
				['id' => 's-2', 'sequence' => 2, 'status' => 'pending', 'assignedPerson' => 'bob', 'taskUuid' => ''],
			],
		);

		$this->assertSame([], $this->tasks->imported);
		$this->assertSame([], $this->tasks->consumed);
		$this->assertSame([], $this->stagePatches);
	}

	/**
	 * A stage naming no person gets no task.
	 *
	 * @return void
	 */
	public function testAnUnassignedStageGetsNoTask(): void {
		$this->projector()->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'sequence' => 1, 'status' => 'active', 'assignedPerson' => '', 'taskUuid' => ''],
			],
		);

		$this->assertSame([], $this->tasks->imported);
	}

	/**
	 * No task surface means a silent no-op, never a failure.
	 *
	 * @return void
	 */
	public function testNoTaskSurfaceIsASilentNoOp(): void {
		$this->projector(withTaskService: false)->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'sequence' => 1, 'status' => 'active', 'assignedPerson' => 'alice', 'taskUuid' => ''],
			],
		);

		$this->assertSame([], $this->stagePatches);
	}

	/**
	 * An active stage names the person it waits on, so a "waiting for you"
	 * list can filter on the reader; a stage that stops waiting clears it.
	 *
	 * @return void
	 */
	public function testAStageNamesWhoItWaitsOnWhileActive(): void {
		$this->projector()->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'status' => 'active', 'assignedPerson' => 'alice', 'taskUuid' => 'task-1'],
				['id' => 's-2', 'status' => 'decided', 'assignedPerson' => 'bob', 'waitingOn' => 'bob', 'taskUuid' => ''],
				['id' => 's-3', 'status' => 'active', 'assignedPerson' => 'carol', 'waitingOn' => 'carol', 'taskUuid' => 'task-3'],
				['id' => 's-4', 'status' => 'pending', 'assignedPerson' => 'dave', 'taskUuid' => ''],
			],
		);

		$this->assertSame(
			expected: [
				['decision-stage', ['waitingOn' => 'alice'], 's-1'],
				['decision-stage', ['waitingOn' => null], 's-2'],
			],
			actual: $this->waitingPatches
		);
	}

	/**
	 * Who a stage waits on does not depend on the task surface.
	 *
	 * @return void
	 */
	public function testWaitingOnIsWrittenWithoutATaskSurface(): void {
		$this->projector(withTaskService: false)->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'status' => 'active', 'assignedPerson' => 'alice', 'taskUuid' => ''],
			],
		);

		$this->assertSame(expected: [['decision-stage', ['waitingOn' => 'alice'], 's-1']], actual: $this->waitingPatches);
	}

	/**
	 * The task carries the subject, the step and the stage's due date, so the
	 * assignee's inbox can show and sort the approval as a work item.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md#requirement-req-dwp-001-an-open-approval-is-a-work-item
	 *
	 * @return void
	 */
	public function testTheTaskCarriesSubjectStepAndDueDate(): void {
		$this->projector()->sync(
			subject: 'v-1',
			stages: [
				[
					'id' => 's-2',
					'sequence' => 2,
					'status' => 'active',
					'stageType' => 'approval',
					'assignedPerson' => 'alice',
					'label' => 'Akkoord',
					'dueAt' => '2026-09-25T17:00:00Z',
					'taskUuid' => '',
				],
			],
		);

		$this->assertCount(expectedCount: 1, haystack: $this->tasks->imported);
		$imported = $this->tasks->imported[0];
		$this->assertSame(expected: 'v-1', actual: $imported['objectUuid']);
		$this->assertSame(expected: 'Sign-off: Akkoord', actual: $imported['title']);
		$this->assertSame(expected: 'Approval stage 2 (approval) for subject v-1.', actual: $imported['description']);
		$this->assertSame(expected: '2026-09-25T17:00:00+00:00', actual: $imported['dueAt']);
	}

	/**
	 * A stage with no due date opens a task without one.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md#requirement-req-dwp-001-an-open-approval-is-a-work-item
	 *
	 * @return void
	 */
	public function testAStageWithoutADueDateOpensATaskWithoutOne(): void {
		$this->projector()->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'sequence' => 1, 'status' => 'active', 'assignedPerson' => 'alice', 'dueAt' => '  ', 'taskUuid' => ''],
			],
		);

		$this->assertCount(expectedCount: 1, haystack: $this->tasks->imported);
		$this->assertArrayNotHasKey(key: 'dueAt', array: $this->tasks->imported[0]);
	}

	/**
	 * A due date that does not parse is left off, and the task still opens:
	 * losing the date is better than losing the task.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md#requirement-req-dwp-001-an-open-approval-is-a-work-item
	 *
	 * @return void
	 */
	public function testAnUnparseableDueDateIsLeftOffAndTheTaskStillOpens(): void {
		$this->projector()->sync(
			subject: 'v-1',
			stages: [
				['id' => 's-1', 'sequence' => 1, 'status' => 'active', 'assignedPerson' => 'alice', 'dueAt' => 'next tuesday-ish', 'taskUuid' => ''],
			],
		);

		$this->assertCount(expectedCount: 1, haystack: $this->tasks->imported);
		$this->assertArrayNotHasKey(key: 'dueAt', array: $this->tasks->imported[0]);
		$this->assertSame(expected: [['decision-stage', ['taskUuid' => 'task-1'], 's-1']], actual: $this->stagePatches);
	}
}
