<?php

/**
 * Sends a proposal along an approval route by starting one OpenRegister flow run.
 *
 * Pressing Send for approval used to write decidiq stage rows and project them
 * into tasks. A route sent now is compiled to a flow, stored once per route
 * version, and run with the decision as its subject: every step is an
 * OpenRegister task, and the flow writes the decision's route fields. No
 * decidiq stage row and no decidiq task is created for the run.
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
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use RuntimeException;

/**
 * Starts the flow run of a route for one subject.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */
class ApprovalRouteFlowStarter {
	/**
	 * The engine value of a decision whose route runs as a flow.
	 */
	public const ENGINE_FLOW = 'flow';

	/**
	 * The engine value of a decision whose route finishes on the old engine.
	 */
	public const ENGINE_LEGACY = 'legacy';

	/**
	 * Constructor.
	 *
	 * @param ApprovalRouteFlowCompiler $compiler Turns the route into a flow.
	 * @param ApprovalFlowGateway       $gateway  Stores the flow and queues the run.
	 * @param RegisterObjectStore       $store    Reads and writes the decision.
	 * @param ApprovalStageActivator|null $absences Answers who stands in for a person who
	 *        recorded an absence; without it nobody is treated as away.
	 */
	public function __construct(
		private readonly ApprovalRouteFlowCompiler $compiler,
		private readonly ApprovalFlowGateway $gateway,
		private readonly RegisterObjectStore $store,
		private readonly ?ApprovalStageActivator $absences = null,
	) {
	}//end __construct()

	/**
	 * Send a subject along a route: one run, the subject as its subject.
	 *
	 * A decision, an agenda item, a motion or another app's object: every send
	 * compiles. The run writes the route fields only where the subject's schema
	 * declares them, and the send records the run, the route and the engine the
	 * same way, so a subject without them carries nothing of the route.
	 *
	 * @param array<string, mixed>   $route           The route.
	 * @param string                 $subject         The subject's uuid.
	 * @param DateTimeImmutable|null $now             The send moment, for the absences in force; the real clock when null.
	 * @param string                 $subjectSchema   The subject's schema slug.
	 * @param string                 $subjectRegister The subject's register slug; decidiq's when empty.
	 *
	 * @return array{run: string, flow: string} The run and the flow it runs.
	 *
	 * @throws RuntimeException When the subject is missing, is already on its route, or the route cannot run.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function start(
		array $route,
		string $subject,
		?DateTimeImmutable $now=null,
		string $subjectSchema=ApprovalFlowSubject::DECISION_SCHEMA,
		string $subjectRegister=''
	): array {
		$on      = $this->subjectFor(schema: $subjectSchema, register: $subjectRegister);
		$current = $this->store->findSubject(uuid: $subject, schema: $on->schema, register: $subjectRegister);
		if ($current === null) {
			throw new RuntimeException('The subject to send for approval was not found.');
		}

		$this->refuseWhileOpen(decision: $current, route: $route);

		// Compiled BEFORE anything is stored, so a route that cannot run is
		// refused without leaving a flow or a half-written subject behind.
		$document = $this->compiler->compile(route: $this->withSubstitutes(route: $route, now: ($now ?? new DateTimeImmutable())), subject: $on);
		$flowId   = $this->gateway->publishedFlowFor(document: $document);
		$runId    = $this->gateway->startRun(flowId: $flowId, subject: $subject, on: $on);

		$recorded = $on->writable(
			values: [
				'approvalRun'          => $runId,
				'approvalRoute'        => (string)($route['id'] ?? ($route['@self']['id'] ?? '')),
				'approvalEngine'       => self::ENGINE_FLOW,
				'approvalRouteStatus'  => ApprovalRouteFlowCompiler::STATUS_RUNNING,
				'approvalCurrentOrder' => $this->firstOrder(route: $route),
			]
		);
		if ($recorded !== [] && $on->register === ApprovalFlowSubject::DECISION_REGISTER) {
			$this->store->patch(schema: $on->schema, data: $recorded, uuid: $subject);
		}

		return ['run' => $runId, 'flow' => $flowId];
	}//end start()

	/**
	 * Where a subject lives and which route fields it declares.
	 *
	 * A decision declares every route field (register fragment 134), so its
	 * schema is not read; any other subject's schema is.
	 *
	 * @param string $schema   The subject's schema slug.
	 * @param string $register The subject's register slug; decidiq's when empty.
	 *
	 * @return ApprovalFlowSubject The subject.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	private function subjectFor(string $schema, string $register): ApprovalFlowSubject {
		$register = trim($register);
		if ($register === '') {
			$register = ApprovalFlowSubject::DECISION_REGISTER;
		}

		if ($schema === ApprovalFlowSubject::DECISION_SCHEMA && $register === ApprovalFlowSubject::DECISION_REGISTER) {
			return new ApprovalFlowSubject();
		}

		return $this->gateway->subjectOf(register: $register, schema: $schema);
	}//end subjectFor()

	/**
	 * The route with the substitute of every person step whose person is away.
	 *
	 * A person who recorded an absence that covers the send names a delegate
	 * in My settings; that delegate becomes a candidate on the step's task
	 * next to the person, so whoever completes it first closes the step. The
	 * substitute is part of the steps, so a route sent during an absence
	 * compiles to its own flow version and a later send without it does not
	 * inherit the substitute.
	 *
	 * @param array<string, mixed> $route The route.
	 * @param DateTimeImmutable    $now   The send moment.
	 *
	 * @return array<string, mixed> The route, with `substitute` on the steps it applies to.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-006-a-substitute-can-act-while-the-approver-is-away
	 */
	private function withSubstitutes(array $route, DateTimeImmutable $now): array {
		if ($this->absences === null || is_array($route['steps'] ?? null) === false) {
			return $route;
		}

		foreach ($route['steps'] as $index => $step) {
			if (is_array($step) === false || (string)($step['actorType'] ?? '') !== 'person') {
				continue;
			}

			$delegate = $this->absences->absenceDelegateOf(person: (string)($step['actor'] ?? ''), now: $now);
			if ($delegate !== null) {
				$route['steps'][$index][ApprovalRouteFlowCompiler::SUBSTITUTE_KEY] = $delegate;
			}
		}

		return $route;
	}//end withSubstitutes()

	/**
	 * Refuse a second send while the decision's route is still open.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param array<string, mixed> $route    The route asked for, to name the open step.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a step is open; the message names it.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
	 */
	public function refuseWhileOpen(array $decision, array $route): void {
		if ((string)($decision['approvalRouteStatus'] ?? '') !== ApprovalRouteFlowCompiler::STATUS_RUNNING) {
			return;
		}

		$order = (int)($decision['approvalCurrentOrder'] ?? 0);
		throw new RuntimeException(
			sprintf(
				'This proposal is already on its route: %s is still open. It can be sent again once the route has concluded.',
				$this->stepName(route: $route, order: $order)
			)
		);
	}//end refuseWhileOpen()

	/**
	 * How the refusal names an open step: its order and label.
	 *
	 * @param array<string, mixed> $route The route.
	 * @param int                  $order The open order; 0 when the decision does not say.
	 *
	 * @return string The name.
	 */
	private function stepName(array $route, int $order): string {
		if ($order < 1) {
			return 'a step';
		}

		$labels = [];
		foreach ((array)($route['steps'] ?? []) as $step) {
			if (is_array($step) === true && (int)($step['order'] ?? 0) === $order && trim((string)($step['label'] ?? '')) !== '') {
				$labels[] = trim((string)$step['label']);
			}
		}

		if ($labels === []) {
			return sprintf('step %d', $order);
		}

		return sprintf('step %d (%s)', $order, implode(', ', $labels));
	}//end stepName()

	/**
	 * The route's first order.
	 *
	 * @param array<string, mixed> $route The route.
	 *
	 * @return int The order.
	 */
	private function firstOrder(array $route): int {
		$orders = [];
		foreach (array_values((array)($route['steps'] ?? [])) as $index => $step) {
			if (is_array($step) === true) {
				$order = (int)($step['order'] ?? 0);
				if ($order < 1) {
					$order = ($index + 1);
				}

				$orders[] = $order;
			}
		}

		return min($orders);
	}//end firstOrder()
}//end class
