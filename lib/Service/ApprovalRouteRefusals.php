<?php

/**
 * Why an approval route cannot run as a flow on the installed OpenRegister.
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
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * The refusals for a route and its steps, one message per missing feature.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved
 */
class ApprovalRouteRefusals {
	/**
	 * Constructor.
	 *
	 * @param ApprovalRouteFlowCapabilities $capabilities What the installed OpenRegister offers.
	 */
	public function __construct(
		private readonly ApprovalRouteFlowCapabilities $capabilities,
	) {
	}//end __construct()

	/**
	 * Refusals that concern the route as a whole.
	 *
	 * @param array<string, mixed> $route The route.
	 *
	 * @return list<string> The refusals.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved
	 */
	public function ofRoute(array $route): array {
		$refusals = [];
		if (trim((string)($route['deadline'] ?? '')) !== '') {
			$refusals[] = $this->missing(feature: ApprovalRouteFlowCapabilities::DEADLINE_SPLIT, where: 'The route');
		}

		$excluded = ($route['excluded'] ?? null);
		if (is_array($excluded) === true && $excluded !== []) {
			$refusals[] = $this->missing(feature: ApprovalRouteFlowCapabilities::EXCLUSION_LIST, where: 'The route');
		}

		return array_values(array_filter($refusals));
	}//end ofRoute()

	/**
	 * Refusals that concern one step.
	 *
	 * @param array<string, mixed> $step   The step.
	 * @param int                  $number The step's order, as the secretary numbered it.
	 *
	 * @return list<string> The refusals.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-009)
	 */
	public function ofStep(array $step, int $number): array {
		$where    = sprintf('Step %d', $number);
		$refusals = [$this->actorRefusal(step: $step, where: $where)];

		foreach ([self::silenceFeature(step: $step), ...self::flaggedFeatures(step: $step)] as $feature) {
			if ($feature !== null) {
				$refusals[] = $this->missing(feature: $feature, where: $where);
			}
		}

		return array_values(array_filter($refusals));
	}//end ofStep()

	/**
	 * The refusal for who acts on a step: a performer rule this OpenRegister
	 * lacks, or nobody named at all.
	 *
	 * @param array<string, mixed> $step  The step.
	 * @param string               $where The step, as the refusal names it.
	 *
	 * @return string|null The refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved
	 */
	private function actorRefusal(array $step, string $where): ?string {
		if (trim((string)($step['actorRule'] ?? '')) !== '') {
			return $this->missing(feature: ApprovalRouteFlowCapabilities::PERFORMER_RULE, where: $where);
		}

		if (trim((string)($step['actor'] ?? '')) === '') {
			return sprintf('%s names nobody who acts on it; a step that runs as a task needs a person, a body or a role.', $where);
		}

		return null;
	}//end actorRefusal()

	/**
	 * The feature what a step does on silence needs: hold, any other lapse outcome, or none.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return string|null The feature.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved
	 */
	private static function silenceFeature(array $step): ?string {
		$onSilence = trim((string)($step['onSilence'] ?? ''));
		if ($onSilence === '') {
			return null;
		}

		if ($onSilence === 'hold') {
			return ApprovalRouteFlowCapabilities::HOLD;
		}

		return ApprovalRouteFlowCapabilities::LAPSE_OUTCOME;
	}//end silenceFeature()

	/**
	 * The features a step's reminder, threshold and nomination settings need.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return list<string> The features, in refusal order.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved
	 */
	private static function flaggedFeatures(array $step): array {
		$flags = [
			ApprovalRouteFlowCapabilities::REMINDER => is_numeric($step['askSubstituteAfter'] ?? null),
			ApprovalRouteFlowCapabilities::PARTIAL_THRESHOLD => in_array((string)($step['thresholdKind'] ?? 'all'), ['count', 'share'], true),
			ApprovalRouteFlowCapabilities::NOMINATION => trim((string)($step[ApprovalNomination::BOUND_FIELD] ?? '')) !== '',
		];

		return array_keys(array_filter($flags));
	}//end flaggedFeatures()

	/**
	 * The refusal for a feature this OpenRegister lacks, or null when it has it.
	 *
	 * @param string $feature The feature.
	 * @param string $where   The route or the step that uses it.
	 *
	 * @return string|null The refusal.
	 */
	private function missing(string $feature, string $where): ?string {
		if ($this->capabilities->offers(feature: $feature) === true) {
			return null;
		}

		return sprintf('%s uses %s, which the installed OpenRegister does not offer, so the route cannot be saved.', $where, $feature);
	}//end missing()
}//end class
