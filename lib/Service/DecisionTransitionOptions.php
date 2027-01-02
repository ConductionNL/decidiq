<?php

/**
 * The transitions a decision can take next, as the detail view lists them.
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
 * @spec openspec/specs/decision-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\DecisionTransitionGuardInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Lists a loaded decision's lifecycle state and allowed next transitions, and
 * reads the process-template policy of its governance body.
 *
 * @spec openspec/specs/decision-management/spec.md
 */
final class DecisionTransitionOptions {
	/**
	 * Constructor.
	 *
	 * @param DecisionTransitionGuardInterface $transitionGuard Pure transition map + per-domain policy guard
	 * @param DecisionContextResolver          $contextResolver Resolves the decision's linked meeting, domain and body
	 * @param ObjectServiceInterface           $objectService   OpenRegister ObjectService contract (ADR-022/ADR-083)
	 * @param ProcessTemplateService           $templateService Resolves a body's process-template policy override
	 */
	public function __construct(
		private readonly DecisionTransitionGuardInterface $transitionGuard,
		private readonly DecisionContextResolver $contextResolver,
		private readonly ObjectServiceInterface $objectService,
		private readonly ProcessTemplateService $templateService,
	) {
	}//end __construct()

	/**
	 * The lifecycle state of a loaded decision and its allowed next transitions.
	 *
	 * @param array<string, mixed> $decision The decision
	 *
	 * @return array{success: bool, lifecycle: ?string, domain: ?string, actions: array<int, array<string, mixed>>,
	 *     withdrawable: bool, states: string[], message: string}
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 */
	public function forDecision(array $decision): array {
		$context = $this->transitionContext(decision: $decision);

		return [
			'success' => true,
			'lifecycle' => $context['lifecycle'],
			'domain' => $context['domain'],
			'actions' => $this->actionsFor(context: $context),
			'withdrawable' => $this->transitionGuard->isWithdrawable(lifecycle: $context['lifecycle']),
			'states' => DecisionTransitionGuardInterface::STATES,
			'message' => 'OK',
		];

	}//end forDecision()

	/**
	 * What the guard needs to judge a decision's transitions: its lifecycle,
	 * its domain, and the policy of its body's process template.
	 *
	 * Process-configuration: when the decision's body has an assigned process
	 * template, its policy drives the guard; null otherwise so the built-in
	 * hardcoded domain policy applies unchanged.
	 *
	 * @param array<string, mixed> $decision The decision
	 *
	 * @return array{lifecycle: string, domain: string, policyOverride: mixed}
	 */
	private function transitionContext(array $decision): array {
		$meeting = $this->contextResolver->resolveLinkedMeeting(objectService: $this->objectService, decision: $decision);

		return [
			'lifecycle' => (string)($decision['lifecycle'] ?? 'draft'),
			'domain' => $this->contextResolver->resolveDomain(objectService: $this->objectService, decision: $decision, meeting: $meeting),
			'policyOverride' => $this->policyOverride(decision: $decision, meeting: $meeting),
		];

	}//end transitionContext()

	/**
	 * The actions available from the decision's lifecycle state.
	 *
	 * @param array{lifecycle: string, domain: string, policyOverride: mixed} $context The transition context
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function actionsFor(array $context): array {
		$availableActions = $this->transitionGuard->getAvailableActions(
			currentLifecycle: $context['lifecycle'],
			domain: $context['domain'],
			policyOverride: $context['policyOverride']
		);

		$actions = [];
		foreach ($availableActions as $action) {
			$actions[] = $this->describeAction(action: $action, context: $context);
		}

		return $actions;

	}//end actionsFor()

	/**
	 * One available action: its target state and whether only the chair may take it.
	 *
	 * @param string                                                          $action  The action
	 * @param array{lifecycle: string, domain: string, policyOverride: mixed} $context The transition context
	 *
	 * @return array<string, mixed>
	 */
	private function describeAction(string $action, array $context): array {
		$to = ($this->transitionGuard->resolveTransition(action: $action)['to'] ?? '');

		return [
			'action' => $action,
			'to' => $to,
			'chairOnly' => $this->transitionGuard->requiresChairAuthorization(
				domain: $context['domain'],
				from: $context['lifecycle'],
				to: $to,
				policyOverride: $context['policyOverride']
			),
		];

	}//end describeAction()

	/**
	 * The answer when a decision's transitions cannot be listed.
	 *
	 * @param string $message Why not
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return array{success: bool, lifecycle: null, domain: null, actions: array<int, array<string, mixed>>,
	 *     withdrawable: bool, states: string[], message: string}
	 */
	public function none(string $message): array {
		return [
			'success' => false,
			'lifecycle' => null,
			'domain' => null,
			'actions' => [],
			'withdrawable' => false,
			'states' => DecisionTransitionGuardInterface::STATES,
			'message' => $message,
		];
	}//end none()

	/**
	 * Resolve the process-template policy override for a decision (process-configuration).
	 *
	 * Reads the governance body from the decision (or its linked meeting), looks
	 * up that body's assigned process template, and translates it to the guard
	 * policy shape. Returns null when no body is resolvable, no template is
	 * assigned, or the template is malformed — in every such case the caller
	 * falls back to the built-in hardcoded domain policy (fail-safe).
	 *
	 * @param array<string, mixed> $decision Decision object array
	 * @param array<string, mixed>|null $meeting Linked meeting object array, when any
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed>|null The guard policy override, or null to fall back
	 */
	public function policyOverride(array $decision, ?array $meeting): ?array {
		$bodyId = $this->contextResolver->resolveGovernanceBodyId(decision: $decision, meeting: $meeting);
		if ($bodyId === null) {
			return null;
		}

		return $this->templateService->resolvePolicyForBody(governanceBodyId: $bodyId);
	}//end policyOverride()
}//end class
