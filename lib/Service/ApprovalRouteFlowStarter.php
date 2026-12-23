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
	 * @param ApprovalFlowRoute         $prepare  Prepares a route for the compiler: ad-hoc steps, nominees and
	 *        the substitutes of people who are away; without groups or absences, nominations are refused and
	 *        nobody is treated as away.
	 */
	public function __construct(
		private readonly ApprovalRouteFlowCompiler $compiler,
		private readonly ApprovalFlowGateway $gateway,
		private readonly RegisterObjectStore $store,
		private readonly ApprovalFlowRoute $prepare=new ApprovalFlowRoute(),
	) {
	}//end __construct()

	/**
	 * Send a decision along a route: one run, the decision as its subject.
	 *
	 * @param array<string, mixed>   $route    The route.
	 * @param string                 $decision The decision's uuid.
	 * @param DateTimeImmutable|null $now      The send moment, for the absences in force; the real clock when null.
	 *
	 * @return array{run: string, flow: string} The run and the flow it runs.
	 *
	 * @throws RuntimeException When the decision is missing, is already on its route, or the route cannot run.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
	 */
	public function start(array $route, string $decision, ?DateTimeImmutable $now=null): array {
		$route = $this->prepare->withSubstitutes(route: $route, now: ($now ?? new DateTimeImmutable()));

		return $this->run(route: $route, subject: $decision, home: new ApprovalFlowSubject());
	}//end start()

	/**
	 * Send any route on any subject as a flow: a template or an ad-hoc route, on
	 * a decision, an agenda item, a motion or another app's object.
	 *
	 * The route is prepared first (an ad-hoc route as one task per named person,
	 * a template with its nominees), a subject with a step still open on the old
	 * engine is refused, and the run writes and records only the route fields
	 * the subject's schema declares.
	 *
	 * @param array<string, mixed> $route   The route as the caller sent it.
	 * @param array<string, mixed> $request The send: `subject`, `subjectSchema`, `subjectRegister`, `nominations`,
	 *        `requester`, `deadline`, `stages` (the subject's stages on the old engine) and `now` (the send
	 *        moment; the real clock when absent).
	 *
	 * @return array{run: string, flow: string} The run and the flow it runs.
	 *
	 * @throws RuntimeException When the send is refused; the message says why.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function send(array $route, array $request): array {
		$home = $this->subjectFor(
			schema: (string)($request['subjectSchema'] ?? ApprovalFlowSubject::DECISION_SCHEMA),
			register: (string)($request['subjectRegister'] ?? '')
		);

		$route = $this->prepare->forFlow(route: $route, request: $request);
		$route = $this->prepare->withSubstitutes(route: $route, now: $this->prepare->nowOf(request: $request));

		return $this->run(route: $route, subject: (string)($request['subject'] ?? ''), home: $home);
	}//end send()

	/**
	 * Start one run of a route with its subject, and record the run where the subject's schema lets it.
	 *
	 * @param array<string, mixed> $route   The route, ready to compile, its substitutes added.
	 * @param string               $subject The subject's uuid.
	 * @param ApprovalFlowSubject  $home    Where the subject lives and what it declares.
	 *
	 * @return array{run: string, flow: string} The run and the flow it runs.
	 *
	 * @throws RuntimeException When the subject is missing, is already on its route, or the route cannot run.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private function run(array $route, string $subject, ApprovalFlowSubject $home): array {
		$register = '';
		if ($home->register !== ApprovalFlowSubject::DECISION_REGISTER) {
			$register = $home->register;
		}

		$current = $this->store->findSubject(uuid: $subject, schema: $home->schema, register: $register);
		if ($current === null) {
			throw new RuntimeException('The subject to send for approval was not found.');
		}

		$this->refuseWhileOpen(decision: $current, route: $route);

		// Compiled BEFORE anything is stored, so a route that cannot run is
		// refused without leaving a flow or a half-written subject behind.
		$document = $this->compiler->compile(route: $route, subject: $home);
		$flowId   = $this->gateway->publishedFlowFor(document: $document);
		$runId    = $this->gateway->startRun(flowId: $flowId, subject: $subject, home: $home);

		$recorded = $home->writable(
			values: [
				'approvalRun'          => $runId,
				'approvalRoute'        => (string)($route['id'] ?? ($route['@self']['id'] ?? '')),
				'approvalEngine'       => self::ENGINE_FLOW,
				'approvalRouteStatus'  => ApprovalRouteFlowCompiler::STATUS_RUNNING,
				'approvalCurrentOrder' => $this->firstOrder(route: $route),
			]
		);
		if ($recorded !== [] && $register === '') {
			$this->store->patch(schema: $home->schema, data: $recorded, uuid: $subject);
		}

		return ['run' => $runId, 'flow' => $flowId];
	}//end run()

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
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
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

		$labels = self::labelsAt(route: $route, order: $order);
		if ($labels === []) {
			return sprintf('step %d', $order);
		}

		return sprintf('step %d (%s)', $order, implode(', ', $labels));
	}//end stepName()

	/**
	 * The trimmed, non-empty labels of the route's steps at this order.
	 *
	 * @param array<string, mixed> $route The approval route.
	 * @param int                  $order The step order.
	 *
	 * @return list<string> The labels.
	 */
	private static function labelsAt(array $route, int $order): array {
		$labels = [];
		foreach ((array)($route['steps'] ?? []) as $step) {
			if (is_array($step) === true && (int)($step['order'] ?? 0) === $order && trim((string)($step['label'] ?? '')) !== '') {
				$labels[] = trim((string)$step['label']);
			}
		}

		return $labels;
	}//end labelsAt()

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
