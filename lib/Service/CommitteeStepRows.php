<?php

/**
 * Decidiq Committee Step Rows
 *
 * The steps an approval-route run waits on without a task (a committee step
 * waits on a meeting, not a person), in the shape of a task row.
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
 * @spec openspec/specs/decision-as-a-walked-process/spec.md#requirement-req-dwp-010-a-case-reaches-a-committee-and-the-decision-returns
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Committee steps of an approval run, as task rows.
 *
 * @spec openspec/specs/decision-as-a-walked-process/spec.md#requirement-req-dwp-010-a-case-reaches-a-committee-and-the-decision-returns
 */
final class CommitteeStepRows {
	/**
	 * The task-row shape of a step that waits on a committee, not a person.
	 *
	 * @var array<string, mixed>
	 */
	private const UNTASKED_ROW = [
		'uuid'       => '',
		'run'        => '',
		'flow'       => '',
		'node'       => '',
		'title'      => '',
		'assignee'   => '',
		'dueAt'      => '',
		'terminal'   => false,
		'outcome'    => '',
		'decidedBy'  => '',
		'decidedAt'  => '',
		'comment'    => '',
		'lapsed'     => false,
		'createdAt'  => '',
		'candidates' => [],
		'outcomes'   => [],
		'waitingOn'  => 'committee',
		'agendaItem' => '',
	];

	/**
	 * The approval steps a run holds a token on that have no open task.
	 *
	 * @param object             $run       The flow run.
	 * @param array<string,bool> $openNodes The `run|node` keys that have an open task.
	 *
	 * @return list<string> The step node ids.
	 *
	 * @spec openspec/specs/decision-as-a-walked-process/spec.md#requirement-req-dwp-010-a-case-reaches-a-committee-and-the-decision-returns
	 */
	public function untaskedSteps(object $run, array $openNodes): array {
		$runId = (string)$run->getUuid();
		$steps = [];
		foreach (array_keys((array)($run->getMarking() ?? [])) as $node) {
			if (self::isUntaskedStep(node: (string)$node, hasTask: isset($openNodes[$runId.'|'.$node])) === true) {
				$steps[] = (string)$node;
			}
		}

		return $steps;
	}//end untaskedSteps()

	/**
	 * Whether a marked node is an approval step that waits without a task.
	 *
	 * @param string $node    The node id.
	 * @param bool   $hasTask Whether the run has an open task on it.
	 *
	 * @return bool True for a `step-<n>-<m>` node with no open task.
	 */
	private static function isUntaskedStep(string $node, bool $hasTask): bool {
		return $hasTask === false && preg_match('/^step-\d+-\d+$/', $node) === 1;
	}//end isUntaskedStep()

	/**
	 * One waiting committee step, in the shape of a task row.
	 *
	 * @param array<string, mixed> $at   The run, its flow name, node labels and resume state.
	 * @param string               $node The step's node id.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/decision-as-a-walked-process/spec.md#requirement-req-dwp-010-a-case-reaches-a-committee-and-the-decision-returns
	 */
	public function row(array $at, string $node): array {
		$resume = (array)($at['resume'][$node] ?? []);
		return array_replace(
			self::UNTASKED_ROW,
			[
				'run'        => $at['run'],
				'flow'       => $at['flow'],
				'node'       => $node,
				'title'      => (string)($at['labels'][$node] ?? ''),
				'agendaItem' => (string)($resume['agendaItem'] ?? ''),
			]
		);
	}//end row()
}//end class
