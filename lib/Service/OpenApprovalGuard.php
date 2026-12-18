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
			if (is_array($task) === false
				|| preg_match('/^step-(\d+)-(\d+)$/', (string)($task['node'] ?? ''), $match) !== 1
			) {
				continue;
			}

			$run = (string)($task['run'] ?? '');
			if (isset($routes[$run]) === false) {
				$routes[$run] = ['id' => self::routeIdOfFlow(flow: (string)($task['flow'] ?? '')), 'run' => $run, 'stages' => []];
			}

			$routes[$run]['stages'][] = [
				'sequence'       => (int)$match[1],
				'label'          => (string)($task['title'] ?? ''),
				'assignedPerson' => (string)($task['assignee'] ?? ''),
				'dueAt'          => (string)($task['dueAt'] ?? ''),
				'status'         => 'active',
			];
		}//end foreach

		foreach ($routes as $run => $route) {
			usort(
				$route['stages'],
				static fn (array $first, array $second): int => ($first['sequence'] <=> $second['sequence'])
			);
			$routes[$run] = $route;
		}

		return array_values($routes);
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
			if (is_array($task) === false
				|| preg_match('/^step-(\d+)-(\d+)$/', (string)($task['node'] ?? ''), $match) !== 1
			) {
				continue;
			}

			$status = 'active';
			if (($task['terminal'] ?? false) === true) {
				$status = trim((string)($task['outcome'] ?? ''));
				if ($status === '') {
					$status = 'cancelled';
				}
			}

			$steps[] = [
				'task'           => (string)($task['uuid'] ?? ''),
				'run'            => (string)($task['run'] ?? ''),
				'route'          => self::routeIdOfFlow(flow: (string)($task['flow'] ?? '')),
				'sequence'       => (int)$match[1],
				'slot'           => (int)$match[2],
				'label'          => (string)($task['title'] ?? ''),
				'assignedPerson' => (string)($task['assignee'] ?? ''),
				'dueAt'          => (string)($task['dueAt'] ?? ''),
				'status'         => $status,
				'decidedBy'      => (string)($task['decidedBy'] ?? ''),
				'decidedAt'      => (string)($task['decidedAt'] ?? ''),
				'comment'        => (string)($task['comment'] ?? ''),
				'lapsed'         => (($task['lapsed'] ?? false) === true),
				'createdAt'      => (string)($task['createdAt'] ?? ''),
				'candidates'     => array_values((array)($task['candidates'] ?? [])),
				'outcomes'       => array_values((array)($task['outcomes'] ?? [])),
				'waitingOn'      => (string)($task['waitingOn'] ?? ''),
				'agendaItem'     => (string)($task['agendaItem'] ?? ''),
				'order'          => $index,
			];
		}//end foreach

		// Runs in the order their first task appeared, steps in route order
		// inside a run, and a re-opened step after its earlier attempt.
		$firstSeen = [];
		foreach ($steps as $step) {
			$firstSeen[$step['run']] = ($firstSeen[$step['run']] ?? $step['order']);
		}

		usort(
			$steps,
			static fn (array $first, array $second): int => [$firstSeen[$first['run']], $first['sequence'], $first['slot'], $first['order']]
				<=> [$firstSeen[$second['run']], $second['sequence'], $second['slot'], $second['order']]
		);

		return array_map(
			static function (array $step): array {
				unset($step['order']);
				return $step;
			},
			$steps
		);
	}//end stepsFromRunTasks()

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
