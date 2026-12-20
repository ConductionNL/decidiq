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
			$open = self::openStageOf(task: $task);
			if ($open !== null) {
				$routes = self::withStage(routes: $routes, open: $open);
			}
		}

		return self::stagesInOrder(routes: $routes);
	}//end routesFromOpenTasks()

	/**
	 * The open stage a step task stands for, with the run and flow it belongs to.
	 *
	 * @param mixed $task An open task.
	 *
	 * @return array{run: string, flow: string, stage: array<string, mixed>}|null Null when the task is not a step.
	 */
	private static function openStageOf(mixed $task): ?array {
		if (is_array($task) === false
			|| preg_match('/^step-(\d+)-(\d+)$/', (string)($task['node'] ?? ''), $match) !== 1
		) {
			return null;
		}

		return [
			'run'   => (string)($task['run'] ?? ''),
			'flow'  => (string)($task['flow'] ?? ''),
			'stage' => self::activeStageOf(task: $task, sequence: (int)$match[1]),
		];
	}//end openStageOf()

	/**
	 * The active stage row of an open step task.
	 *
	 * @param array<string, mixed> $task     The task.
	 * @param int                  $sequence The step's order in its route.
	 *
	 * @return array<string, mixed> The stage.
	 */
	private static function activeStageOf(array $task, int $sequence): array {
		return [
			'sequence'       => $sequence,
			'label'          => (string)($task['title'] ?? ''),
			'assignedPerson' => (string)($task['assignee'] ?? ''),
			'dueAt'          => (string)($task['dueAt'] ?? ''),
			'status'         => 'active',
		];
	}//end activeStageOf()

	/**
	 * The routes with one more open stage on the route of its run.
	 *
	 * @param array<string, array<string, mixed>>                        $routes The routes so far, by run.
	 * @param array{run: string, flow: string, stage: array<string, mixed>} $open   The stage to add.
	 *
	 * @return array<string, array<string, mixed>> The routes.
	 */
	private static function withStage(array $routes, array $open): array {
		$run = $open['run'];
		if (isset($routes[$run]) === false) {
			$routes[$run] = ['id' => self::routeIdOfFlow(flow: $open['flow']), 'run' => $run, 'stages' => []];
		}

		$routes[$run]['stages'][] = $open['stage'];

		return $routes;
	}//end withStage()

	/**
	 * The routes as a list, each route's stages in sequence order.
	 *
	 * @param array<string, array<string, mixed>> $routes The routes, by run.
	 *
	 * @return list<array<string, mixed>> The routes.
	 */
	private static function stagesInOrder(array $routes): array {
		foreach ($routes as $run => $route) {
			usort(
				$route['stages'],
				static fn (array $first, array $second): int => ($first['sequence'] <=> $second['sequence'])
			);
			$routes[$run] = $route;
		}

		return array_values($routes);
	}//end stagesInOrder()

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
			$step = self::stepOf(task: $task, index: $index);
			if ($step !== null) {
				$steps[] = $step;
			}
		}

		return self::inRouteOrder(steps: $steps);
	}//end stepsFromRunTasks()

	/**
	 * One step row for a task, or null when the task is not a step.
	 *
	 * @param mixed $task  A task as ApprovalFlowGateway::routeTasksOn() gives it.
	 * @param int   $index The task's position in the list (kept to order a re-opened step).
	 *
	 * @return array<string, mixed>|null The step, with its `order`.
	 */
	private static function stepOf(mixed $task, int $index): ?array {
		if (is_array($task) === false
			|| preg_match('/^step-(\d+)-(\d+)$/', (string)($task['node'] ?? ''), $match) !== 1
		) {
			return null;
		}

		return self::headOf(task: $task, match: $match)
			+ ['status' => self::statusOf(task: $task)]
			+ self::decisionOf(task: $task)
			+ self::extrasOf(task: $task)
			+ ['order' => $index];
	}//end stepOf()

	/**
	 * Which task and which step of which route a row is.
	 *
	 * @param array<string, mixed> $task  The task.
	 * @param array<int, string>   $match The `step-<order>-<slot>` match of its node name.
	 *
	 * @return array<string, mixed> The identifying fields, with who it is assigned to and when it is due.
	 */
	private static function headOf(array $task, array $match): array {
		return [
			'task'           => (string)($task['uuid'] ?? ''),
			'run'            => (string)($task['run'] ?? ''),
			'route'          => self::routeIdOfFlow(flow: (string)($task['flow'] ?? '')),
			'sequence'       => (int)$match[1],
			'slot'           => (int)$match[2],
			'label'          => (string)($task['title'] ?? ''),
			'assignedPerson' => (string)($task['assignee'] ?? ''),
			'dueAt'          => (string)($task['dueAt'] ?? ''),
		];
	}//end headOf()

	/**
	 * `active` while the task is open, its outcome once it concluded with one, else `cancelled`.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return string The step status.
	 */
	private static function statusOf(array $task): string {
		if (($task['terminal'] ?? false) !== true) {
			return 'active';
		}

		$outcome = trim((string)($task['outcome'] ?? ''));
		if ($outcome === '') {
			return 'cancelled';
		}

		return $outcome;
	}//end statusOf()

	/**
	 * Who decided the step, when, and with what comment.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return array<string, mixed> The decision fields.
	 */
	private static function decisionOf(array $task): array {
		return [
			'decidedBy' => (string)($task['decidedBy'] ?? ''),
			'decidedAt' => (string)($task['decidedAt'] ?? ''),
			'comment'   => (string)($task['comment'] ?? ''),
			'lapsed'    => (($task['lapsed'] ?? false) === true),
			'createdAt' => (string)($task['createdAt'] ?? ''),
		];
	}//end decisionOf()

	/**
	 * The candidates, outcomes and waiting-on fields of a step.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return array<string, mixed> The remaining fields.
	 */
	private static function extrasOf(array $task): array {
		return [
			'candidates' => array_values((array)($task['candidates'] ?? [])),
			'outcomes'   => array_values((array)($task['outcomes'] ?? [])),
			'waitingOn'  => (string)($task['waitingOn'] ?? ''),
			'agendaItem' => (string)($task['agendaItem'] ?? ''),
		];
	}//end extrasOf()

	/**
	 * Runs in the order their first task appeared, steps in route order inside
	 * a run, and a re-opened step after its earlier attempt; `order` is dropped.
	 *
	 * @param list<array<string, mixed>> $steps The steps, each with its `order`.
	 *
	 * @return list<array<string, mixed>> The steps in display order.
	 */
	private static function inRouteOrder(array $steps): array {
		$firstSeen = [];
		foreach ($steps as $step) {
			$firstSeen[$step['run']] = ($firstSeen[$step['run']] ?? $step['order']);
		}

		usort(
			$steps,
			static fn (array $first, array $second): int => [$firstSeen[$first['run']], $first['sequence'], $first['slot'], $first['order']]
				<=> [$firstSeen[$second['run']], $second['sequence'], $second['slot'], $second['order']]
		);

		return array_map(static fn (array $step): array => array_diff_key($step, ['order' => true]), $steps);
	}//end inRouteOrder()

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
