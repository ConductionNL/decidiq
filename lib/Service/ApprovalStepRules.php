<?php

/**
 * Decidiq Approval Step Rules
 *
 * The rules the approval-route seam applies to an action before anything is
 * written: only the person a step names acts on it, the verb is one the step
 * offers, and an advice carries its text.
 *
 * Split out of ApprovalRouteCommandService, which holds and travels the route.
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
 * @spec openspec/specs/approval-route-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use RuntimeException;

/**
 * Rules for who may act on an approval step and with which outcome.
 *
 * @spec openspec/specs/approval-route-events/spec.md
 */
class ApprovalStepRules {
	/**
	 * The seam's rule, as on the old engine: only the person a step names acts
	 * on it (REQ-ARE-004). OpenRegister would also let an administrator
	 * complete somebody else's task, which a producer must not be able to do
	 * in somebody's name. A step for a group or role names no person here;
	 * OpenRegister decides who of them may.
	 *
	 * @param array<string, mixed> $step  The step.
	 * @param string               $actor The acting user.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the step names somebody else.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	public function assertActsOn(array $step, string $actor): void {
		$named = (string)($step['assignedPerson'] ?? '') !== '' || ((array)($step['candidates'] ?? [])) !== [];
		if ($named === true && $this->names(step: $step, actor: $actor) === false) {
			throw new RuntimeException(sprintf('%s is not the person this step waits on.', $actor));
		}
	}//end assertActsOn()

	/**
	 * REQ-PRR-001: the verb is one the step's stage type offers, and an advice
	 * carries its text. OpenRegister records the offered outcomes on the task
	 * for its inbox but does not refuse another one, so the seam refuses it
	 * here, before anything is written.
	 *
	 * @param array<string, mixed> $step   The step.
	 * @param array<string, mixed> $action The action; its `action` is the outcome it completes with.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the outcome is not offered or an advice has no text.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	public function assertOutcome(array $step, array $action): void {
		$verb    = (string)($action['action'] ?? '');
		$offered = (array)($step['outcomes'] ?? []);
		if ($offered !== [] && in_array($verb, $offered, true) === false) {
			throw new RuntimeException(sprintf('This step completes with %s, not with %s.', implode(', ', $offered), $verb));
		}

		if ($verb === ApprovalRouteFlowCompiler::OUTCOME_ADVISED) {
			$this->assertAdviceHasText(action: $action);
		}
	}//end assertOutcome()

	/**
	 * An advice carries its text, as `advice` or as `comment` (REQ-PRR-001).
	 *
	 * @param array<string, mixed> $action The advising action.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the advice has no text.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	private function assertAdviceHasText(array $action): void {
		if (trim((string)($action['advice'] ?? '')) === '' && trim((string)($action['comment'] ?? '')) === '') {
			throw new RuntimeException('An advice needs its text.');
		}
	}//end assertAdviceHasText()

	/**
	 * Whether a step names this person: its assignee or one of its candidate users.
	 *
	 * @param array<string, mixed> $step  The open step.
	 * @param string               $actor The acting user id.
	 *
	 * @return bool True when the step names them.
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	public function names(array $step, string $actor): bool {
		if ($actor === '') {
			return false;
		}

		return (string)($step['assignedPerson'] ?? '') === $actor
			|| in_array($actor, (array)($step['candidates'] ?? []), true);
	}//end names()
}//end class
