<?php

/**
 * Decidiq approval task row
 *
 * Reads one OpenRegister flow task of an approval run into the row the task
 * inbox and the step list read.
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
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeInterface;

/**
 * One approval-run task as a row.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
final class ApprovalTaskRow {

	/**
	 * One task of an approval run, as the row the inbox and the step list read.
	 *
	 * @param mixed  $task The OpenRegister flow task.
	 * @param string $run  The run's uuid.
	 * @param string $flow The run's flow name.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function read(mixed $task, string $run, string $flow): array {
		return [
			'uuid'      => (string)$task->getUuid(),
			'run'       => $run,
			'flow'      => $flow,
			'node'      => (string)$task->getNodeId(),
			'title'     => (string)$task->getTitle(),
			'assignee'  => (string)$task->getAssignee(),
			'dueAt'     => $this->moment(value: $task->getDueAt()),
			'terminal'  => ($task->getIsTerminal() === true),
			'outcome'   => (string)$task->getOutcome(),
			'decidedBy' => (string)$task->getCompletedBy(),
			'decidedAt' => $this->moment(value: $task->getCompletedAt()),
			'comment'   => (string)$task->getComment(),
			'lapsed'    => ((array)($task->getMetadata() ?? []))['timedOut'] ?? false,
			'createdAt' => $this->moment(value: $task->getCreated()),
			'candidates' => array_values(array_map('strval', (array)($task->getCandidateUsers() ?? []))),
			'outcomes'  => array_values(array_map('strval', (array)(((array)($task->getMetadata() ?? []))['outcomes'] ?? []))),
		];
	}//end read()

	/**
	 * A task's moment as ISO 8601, or '' when it has none.
	 *
	 * @param mixed $value The getter's value.
	 *
	 * @return string The moment.
	 */
	private function moment(mixed $value): string {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		return '';
	}//end moment()
}//end class
