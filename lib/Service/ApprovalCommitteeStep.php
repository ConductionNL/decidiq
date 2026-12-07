<?php

/**
 * Approval Committee Step
 *
 * Shapes a route's committee step into the committee-step flow node: the
 * subject goes on the committee's next meeting and the step waits for the
 * committee's decision there, where any other step waits on a person's task.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Turns a committee step's task node into a committee-step node.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
class ApprovalCommitteeStep {
	/**
	 * The committee-step node type (DecidiqCommitteeStepNode::NODE_ID).
	 *
	 * @var string
	 */
	public const NODE_TYPE = 'decidiq.committee-step';

	/**
	 * A step's node, shaped as a committee step when the step is one.
	 *
	 * A committee step names its body in `committeeBody`; one that names none
	 * stays a task for whoever the step's actor is. The node keeps its id, its
	 * label and its exits: it writes its outcome (`approved` for an adopted
	 * proposal, `rejected` for a rejected one) under the same `outcomeKey` a
	 * task would, so the exits route it the same way.
	 *
	 * @param array<string, mixed> $node The compiled task node.
	 * @param array<string, mixed> $step The route step.
	 *
	 * @return array<string, mixed> The node.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function shaped(array $node, array $step): array {
		$body = CommitteeMeetingAgenda::refOf(value: ($step['committeeBody'] ?? null));
		if ((string)($step['stepKind'] ?? '') !== CommitteeStepGuard::STEP_KIND_COMMITTEE || $body === '') {
			return $node;
		}

		$node['type']   = self::NODE_TYPE;
		$node['config'] = [
			'committeeBody' => $body,
			'title'         => (string)($node['config']['title'] ?? ''),
			'outcomeKey'    => (string)($node['config']['outcomeKey'] ?? ''),
		];

		return $node;
	}//end shaped()
}//end class
