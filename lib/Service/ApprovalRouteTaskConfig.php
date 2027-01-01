<?php

/**
 * The user-task configuration of one approval route step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Builds the config of a step's user-task node: what it asks, its outcomes, who it is for, its deadline and its return form.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md
 */
final class ApprovalRouteTaskConfig {
	/**
	 * The config of one step's user-task node, without the outcome key the compiler assigns.
	 *
	 * @param array<string, mixed> $step  The route step.
	 * @param ApprovalFlowOrder    $order The order it belongs to.
	 *
	 * @return array<string, mixed> The node config.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-003-each-step-is-a-task-and-its-outcome-moves-the-route
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-005-a-steps-silence-has-the-outcome-the-route-declared-applied-once
	 */
	public function forStep(array $step, ApprovalFlowOrder $order): array {
		return array_merge(
			[
				'title'    => $this->titleOf(step: $step, order: $order->number),
				'outcomes' => self::outcomesOf(step: $step),
				'advance'  => ApprovalRouteFlowCompiler::ADVANCE_IN_REQUEST,
			],
			self::performerOf(step: $step),
			self::deadlineOf(step: $step),
			self::returnFormOf(earlier: $order->earlier)
		);
	}//end forStep()

	/**
	 * A step's deadline and, when the route declared one, the outcome its silence has once the deadline passes.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return array<string, string> The deadline keys of the task node; empty without a deadline.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-005-a-steps-silence-has-the-outcome-the-route-declared-applied-once
	 */
	private static function deadlineOf(array $step): array {
		$dueAt = trim((string)($step['dueAt'] ?? ''));
		if ($dueAt === '') {
			return [];
		}

		$onSilence = trim((string)($step['onSilence'] ?? ''));
		if ($onSilence === '') {
			return ['dueAt' => $dueAt];
		}

		return ['dueAt' => $dueAt, 'expiresAt' => $dueAt, 'onTimeout' => $onSilence];
	}//end deadlineOf()

	/**
	 * What a step's task asks.
	 *
	 * @param array<string, mixed> $step  The step.
	 * @param int                  $order Its order.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-003-each-step-is-a-task-and-its-outcome-moves-the-route
	 */
	public function titleOf(array $step, int $order): string {
		$label = trim((string)($step['label'] ?? ''));
		if ($label !== '') {
			return $label;
		}

		return sprintf('Step %d', $order);
	}//end titleOf()

	/**
	 * The outcomes a step allows: its stage type's granting verb, a rejection and a return.
	 *
	 * An advisory step completes with `advised`, an endorsement with
	 * `endorsed`, any other step with `approved` (REQ-PRR-001); OpenRegister
	 * refuses an outcome the task does not offer, so a verb the stage type did
	 * not ask for is refused before anything is written, and it requires a
	 * comment on a rejection or a return.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return list<string> The outcomes.
	 *
	 * @spec openspec/specs/parafering-route-runtime/spec.md (REQ-PRR-001)
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function outcomesOf(array $step): array {
		return [
			self::grantingOutcomeOf(step: $step),
			ApprovalRouteFlowCompiler::OUTCOME_REJECTED,
			ApprovalRouteFlowCompiler::OUTCOME_RETURNED,
		];
	}//end outcomesOf()

	/**
	 * Who a step's task is for.
	 *
	 * A person is the assignee. A body or a role is a candidate role, which
	 * OpenRegister's performer resolver expands to the people who hold it.
	 * A person who is away with a substitute is a pool of the two of them.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return array<string, string|list<string>> The performer keys of the task node.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-006-a-substitute-can-act-while-the-approver-is-away
	 */
	private static function performerOf(array $step): array {
		$actor = trim((string)($step['actor'] ?? ''));
		if ((string)($step['actorType'] ?? 'role') === 'person') {
			$substitute = trim((string)($step[ApprovalRouteFlowCompiler::SUBSTITUTE_KEY] ?? ''));
			if ($substitute !== '' && $substitute !== $actor) {
				// Both may act; whoever claims and completes the task first closes the step.
				return ['candidateUsers' => [$actor, $substitute]];
			}

			return ['assignee' => $actor];
		}

		return ['candidateRole' => $actor];
	}//end performerOf()

	/**
	 * The form a step's task offers to name the step a return goes to.
	 *
	 * Only a step with earlier steps gets one: the first step's only return is
	 * to the sender. The field is the decision's own `returnToStep` property,
	 * because OpenRegister validates a task form against its subject schema,
	 * marked as an answer: OpenRegister keeps it on the task, where the step's
	 * exits read it as `answers.returnToStep`, and never writes it onto the
	 * decision, so an approver needs no update right on the decision to return
	 * it (FINISH-ORDER DECISIONS 2026-12-06T22:35:38Z, option (a)). Because the
	 * answer is never written, the decision schema describes the field for a run
	 * on any subject.
	 *
	 * @param list<int> $earlier The orders before the step.
	 *
	 * @return array<string, mixed> The form keys of the task node; empty for the first step.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-004-a-return-re-opens-an-earlier-step-and-keeps-the-earlier-outcome
	 */
	private static function returnFormOf(array $earlier): array {
		if ($earlier === []) {
			return [];
		}

		return [
			'formKind'   => 'fields',
			'formSchema' => ApprovalFlowSubject::DECISION_SCHEMA,
			'formFields' => [['field' => ApprovalRouteFlowCompiler::RETURN_TO_ANSWER, 'required' => false, 'answer' => true]],
		];
	}//end returnFormOf()

	/**
	 * The verb that grants a step of this stage type.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return string `advised`, `endorsed` or `approved`.
	 *
	 * @spec openspec/specs/parafering-route-runtime/spec.md (REQ-PRR-001)
	 */
	public static function grantingOutcomeOf(array $step): string {
		return match ((string)($step['stageType'] ?? '')) {
			'advisory' => ApprovalRouteFlowCompiler::OUTCOME_ADVISED,
			'endorsement' => ApprovalRouteFlowCompiler::OUTCOME_ENDORSED,
			default => ApprovalRouteFlowCompiler::OUTCOME_APPROVED,
		};
	}//end grantingOutcomeOf()
}//end class
