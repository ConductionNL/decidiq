<?php

/**
 * Open Approval Guard
 *
 * An approval that is still awaited is a work item, not an absence. On the
 * flow engine every approval is a step task of a route's run: this reads those
 * tasks back as the open approvals a subject waits on (the clearance answer)
 * and as the route's steps (the route tab, the parafering leaf, the decision
 * card), and says which state each recorded verb of a stage-engine action
 * ended in, for the repair step that backfills those rows.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-001)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use RuntimeException;

/**
 * Blocks a subject on its open mandatory approvals, and lists them as work.
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-001)
 */
final class OpenApprovalGuard {
	/**
	 * Step-row text fields, and the task field each is read from.
	 *
	 * @var array<string, string>
	 */
	private const STEP_TEXT = [
		'task'           => 'uuid',
		'run'            => 'run',
		'label'          => 'title',
		'assignedPerson' => 'assignee',
		'dueAt'          => 'dueAt',
		'decidedBy'      => 'decidedBy',
		'decidedAt'      => 'decidedAt',
		'comment'        => 'comment',
		'createdAt'      => 'createdAt',
		'waitingOn'      => 'waitingOn',
		'agendaItem'     => 'agendaItem',
	];

	/**
	 * Step-row list fields, read from the task field of the same name.
	 *
	 * @var list<string>
	 */
	private const STEP_LISTS = ['candidates', 'outcomes'];

	/**
	 * The keys of a step row, in the order the surfaces have always received them.
	 *
	 * @var list<string>
	 */
	private const STEP_KEYS = [
		'task',
		'run',
		'route',
		'sequence',
		'slot',
		'label',
		'assignedPerson',
		'dueAt',
		'status',
		'decidedBy',
		'decidedAt',
		'comment',
		'lapsed',
		'createdAt',
		'candidates',
		'outcomes',
		'waitingOn',
		'agendaItem',
		'order',
	];

	/**
	 * The state an approval is in while it is still awaited.
	 *
	 * @var string
	 */
	public const STATE_OPEN = 'open';

	/**
	 * The state of an action that let its step pass.
	 *
	 * @var string
	 */
	public const STATE_GRANTED = 'granted';

	/**
	 * The state of an action that turned its step down or sent it back.
	 *
	 * @var string
	 */
	public const STATE_REFUSED = 'refused';

	/**
	 * The state each recorded verb ends its action in.
	 *
	 * A skip and a lapse let the step pass without a signature, so they end
	 * granted, the same as StageLapsePolicy::lapseAction() writes for a lapse
	 * that does not reject. A return sends the subject back, so it ends refused.
	 *
	 * @var array<string, string>
	 */
	private const VERB_STATES = [
		'approved' => self::STATE_GRANTED,
		'endorsed' => self::STATE_GRANTED,
		'advised' => self::STATE_GRANTED,
		'skipped' => self::STATE_GRANTED,
		'lapsed' => self::STATE_GRANTED,
		'rejected' => self::STATE_REFUSED,
		'returned' => self::STATE_REFUSED,
		// An admissibility verdict on an intake step (REQ-DWP-004).
		'ontvankelijk' => self::STATE_GRANTED,
		'niet-ontvankelijk' => self::STATE_REFUSED,
	];

	/**
	 * The terminal state a recorded verb leaves its action in.
	 *
	 * @param string $verb The recorded verb (`approved`, `returned`, ...).
	 *
	 * @return string The state, or an empty string for a verb this does not know.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-001)
	 */
	public function stateForVerb(string $verb): string {
		return (self::VERB_STATES[$verb] ?? '');
	}//end stateForVerb()

	/**
	 * The step order of an open task named `step-<order>-<slot>`, or null for any other task.
	 *
	 * @param mixed $task The open task.
	 *
	 * @return int|null The order.
	 */
	private static function stepSequence(mixed $task): ?int {
		if (is_array($task) === false || preg_match('/^step-(\d+)-(\d+)$/', (string)($task['node'] ?? ''), $match) !== 1) {
			return null;
		}

		return (int)$match[1];
	}//end stepSequence()

	/**
	 * A route with its stages in step order.
	 *
	 * @param array<string, mixed> $route The route.
	 *
	 * @return array<string, mixed> The route.
	 */
	private static function withSortedStages(array $route): array {
		usort(
			$route['stages'],
			static fn (array $first, array $second): int => ($first['sequence'] <=> $second['sequence'])
		);
		return $route;
	}//end withSortedStages()

	/**
	 * The routes a subject waits on, read from the open tasks of its approval runs.
	 *
	 * A route sent as a flow has no stage rows: each step is a task the run
	 * raised, named `step-<order>-<slot>` by the compiler. One run is one
	 * route; each of its open step tasks is an open approval, shaped like the
	 * active stage the clearance answer already reads (`sequence`, `label`,
	 * `assignedPerson`, `dueAt`). A task that is not a step (the run's own
	 * bookkeeping) is not an approval and is left out. The route id is the one
	 * the flow's name carries; `required` and `name` are the caller's to add
	 * from the route object.
	 *
	 * @param list<array<string, mixed>> $tasks The open tasks, as ApprovalFlowGateway::openRouteTasksOn() gives them.
	 *
	 * @return list<array{id: string, run: string, stages: list<array<string, mixed>>}> One route per run with open steps.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 */
	public function routesFromOpenTasks(array $tasks): array {
		$routes = [];
		foreach ($tasks as $task) {
			$sequence = self::stepSequence(task: $task);
			if ($sequence === null) {
				continue;
			}

			$run = (string)($task['run'] ?? '');
			if (isset($routes[$run]) === false) {
				$routes[$run] = ['id' => self::routeIdOfFlow(flow: (string)($task['flow'] ?? '')), 'run' => $run, 'stages' => []];
			}

			$routes[$run]['stages'][] = [
				'sequence'       => $sequence,
				'label'          => (string)($task['title'] ?? ''),
				'assignedPerson' => (string)($task['assignee'] ?? ''),
				'dueAt'          => (string)($task['dueAt'] ?? ''),
				'status'         => 'active',
			];
		}//end foreach

		return array_values(array_map(self::withSortedStages(...), $routes));
	}//end routesFromOpenTasks()

	/**
	 * A subject's route steps, read from its approval runs' tasks, oldest run first.
	 *
	 * One row per step task (`step-<order>-<slot>`), in the shape the route
	 * surfaces render: `sequence`, `label`, `assignedPerson`, `dueAt`, and a
	 * `status` that is `active` while the task is open, the task's outcome
	 * once it concluded with one (`approved`, `rejected`, `returned`,
	 * `advised`, an intake verdict), and `cancelled` when the run ended it
	 * without one. `task` is the task to complete; `run` and `route` say which
	 * send the row belongs to, so a re-sent subject keeps its earlier rows.
	 *
	 * @param list<array<string, mixed>> $tasks The tasks, as ApprovalFlowGateway::routeTasksOn() gives them.
	 *
	 * @return list<array<string, mixed>> The steps.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function stepsFromRunTasks(array $tasks): array {
		$steps = [];
		foreach ($tasks as $index => $task) {
			$position = self::stepPosition(task: $task);
			if ($position !== null) {
				$steps[] = self::stepRow(task: $task, position: $position + ['order' => $index]);
			}
		}

		return self::inRunOrder(steps: $steps);
	}//end stepsFromRunTasks()

	/**
	 * Where a step task sits in its route, or null for a task that is not a step.
	 *
	 * @param mixed $task One task as the gateway gives it.
	 *
	 * @return array{sequence: int, slot: int}|null The step's sequence and slot.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function stepPosition(mixed $task): ?array {
		if (is_array($task) === false
			|| preg_match('/^step-(\d+)-(\d+)$/', (string)($task['node'] ?? ''), $match) !== 1
		) {
			return null;
		}

		return ['sequence' => (int)$match[1], 'slot' => (int)$match[2]];
	}//end stepPosition()

	/**
	 * One step task as the row the route surfaces render.
	 *
	 * @param array<string, mixed> $task     The step task.
	 * @param array<string, mixed> $position Its sequence, slot and order of appearance.
	 *
	 * @return array<string, mixed> The row, keys in STEP_KEYS order.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function stepRow(array $task, array $position): array {
		$row = $position + [
			'route'  => self::routeIdOfFlow(flow: (string)($task['flow'] ?? '')),
			'status' => self::stepStatus(task: $task),
			'lapsed' => (($task['lapsed'] ?? false) === true),
		];
		foreach (self::STEP_TEXT as $key => $source) {
			$row[$key] = (string)($task[$source] ?? '');
		}

		foreach (self::STEP_LISTS as $key) {
			$row[$key] = array_values((array)($task[$key] ?? []));
		}

		return array_replace(array_fill_keys(self::STEP_KEYS, null), $row);
	}//end stepRow()

	/**
	 * A step's status: `active` while open, its outcome once concluded, else `cancelled`.
	 *
	 * @param array<string, mixed> $task The step task.
	 *
	 * @return string The status.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function stepStatus(array $task): string {
		if (($task['terminal'] ?? false) !== true) {
			return 'active';
		}

		$status = trim((string)($task['outcome'] ?? ''));
		if ($status === '') {
			return 'cancelled';
		}

		return $status;
	}//end stepStatus()

	/**
	 * The steps with runs in the order their first task appeared, steps in
	 * route order inside a run, and a re-opened step after its earlier attempt.
	 *
	 * @param list<array<string, mixed>> $steps The rows, each with its `order`.
	 *
	 * @return list<array<string, mixed>> The sorted rows, without `order`.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function inRunOrder(array $steps): array {
		$firstSeen = [];
		foreach ($steps as $step) {
			$firstSeen[$step['run']] = ($firstSeen[$step['run']] ?? $step['order']);
		}

		usort(
			$steps,
			static fn (array $first, array $second): int => self::sortKey(step: $first, firstSeen: $firstSeen)
				<=> self::sortKey(step: $second, firstSeen: $firstSeen)
		);

		return array_map(static fn (array $step): array => array_diff_key($step, ['order' => true]), $steps);
	}//end inRunOrder()

	/**
	 * What a step row sorts on: its run's first appearance, sequence, slot, order.
	 *
	 * @param array<string, mixed> $step      The row.
	 * @param array<string, int>   $firstSeen Per run, the order its first task appeared in.
	 *
	 * @return list<int> The sort key.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function sortKey(array $step, array $firstSeen): array {
		return [$firstSeen[$step['run']], $step['sequence'], $step['slot'], $step['order']];
	}//end sortKey()


	/**
	 * The route id a compiled flow's name carries, or '' for any other name.
	 *
	 * @param string $flow The flow's name: `decidiq-approval-route:<route>:<version>[...]`.
	 *
	 * @return string The route id.
	 */
	private static function routeIdOfFlow(string $flow): string {
		if (str_starts_with($flow, ApprovalRouteFlowCompiler::FLOW_NAME_PREFIX) === false) {
			return '';
		}

		$rest = substr($flow, strlen(ApprovalRouteFlowCompiler::FLOW_NAME_PREFIX));

		return explode(':', $rest, 2)[0];
	}//end routeIdOfFlow()

}//end class
