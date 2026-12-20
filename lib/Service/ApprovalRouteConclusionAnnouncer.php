<?php

/**
 * Decidiq approval-route conclusion announcer.
 *
 * The ONE place a finished route becomes an `ApprovalRouteConcludedEvent`.
 * Three paths can decide a route's final stage — the cross-app action command,
 * this app's own REST surface, and a projected task answered from the inbox —
 * and before this class existed only the first announced. A producer that
 * delegated its runtime here would then have waited forever on a conclusion
 * that fired only when the final signature happened to arrive over the seam.
 *
 * It asks the ENGINE for the stages rather than querying them itself
 * (REQ-ARE-004: no second reader of route state), resolves the provenance pair
 * from the route the stages back-reference, and carries the full sign-off
 * record on the event so the producer can keep who-signed-what-when as case
 * data without reading this register back (ADR-022).
 *
 * A route with NO source app announces nothing: an internally instantiated
 * route has no producer waiting, and decisions set this precedent — an
 * internal decision emits no DecisionConcludedEvent either.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Event\ApprovalRouteConcludedEvent;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\ApprovalConclusionAnnouncerInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Announces a concluded route, from whichever path concluded it.
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */
class ApprovalRouteConclusionAnnouncer implements ApprovalConclusionAnnouncerInterface {

	/**
	 * Constructor.
	 *
	 * @param ApprovalRouteService $engine The route engine every rule lives in.
	 * @param RegisterObjectStore $store Resolves the route row and the action trail.
	 * @param IEventDispatcher $dispatcher Dispatches the conclusion.
	 * @param LoggerInterface $logger The logger.
	 * @param SubjectClearanceService|null $clearanceService Works out whether the
	 *        subject's OTHER required routes have finished too. Nullable and
	 *        last; a missing one carries NO clearance answer, which a consumer
	 *        reads as not cleared, never as cleared.
	 * @param ApprovalFlowGateway|null $flows Reads which subject an approval run ran on; null announces no run.
	 * @param IAppConfig|null $appConfig Remembers which runs were announced; null announces every time it is asked.
	 */
	public function __construct(
		private readonly ApprovalRouteService $engine,
		private readonly RegisterObjectStore $store,
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
		private readonly ?SubjectClearanceService $clearanceService = null,
		private readonly ?ApprovalFlowGateway $flows = null,
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * Announce the conclusion of an approval route that ran as a flow, when its run ended.
	 *
	 * The run's end is the one moment a flow route concludes, whether the last
	 * task was completed over the cross-app seam, in the leaf or in
	 * OpenRegister's own inbox, so the event is raised here and only here for
	 * a route on a flow (REQ-ARE-006, REQ-PRR-005). The outcome is the last
	 * step's outcome; an intake verdict of `niet-ontvankelijk` ends the run
	 * `ended-at-intake`. A run that ended without any step outcome (failed,
	 * cancelled) concluded nothing and announces nothing.
	 *
	 * @param string $run The run's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function announceRunEnded(string $run): void {
		try {
			$this->announceRun(run: $run);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: could not announce a concluded approval run',
				['run' => $run, 'error' => $e->getMessage()]
			);
		}
	}//end announceRunEnded()

	/**
	 * Work out and dispatch one run's conclusion.
	 *
	 * @param string $run The run's uuid.
	 *
	 * @return void
	 */
	private function announceRun(string $run): void {
		$ran = $this->flows?->approvalRunSubject(run: $run);
		if ($ran === null) {
			return;
		}

		$conclusion = $this->conclusionOf(ran: $ran, run: $run);
		if ($conclusion === null || $this->alreadyAnnounced(run: $run, outcome: $conclusion['outcome']) === true) {
			return;
		}

		$this->dispatcher->dispatchTyped($this->eventFor(ran: $ran, conclusion: $conclusion));
	}//end announceRun()

	/**
	 * What a run concluded with, or null when there is nothing to announce.
	 *
	 * Nothing to announce: no step was decided yet, or the route is internal
	 * and no producer is waiting on an event.
	 *
	 * @param array<string, mixed> $ran The run's subject, as the flow gateway gives it.
	 * @param string               $run The run's uuid.
	 *
	 * @return array{actions: list<array<string, mixed>>, outcome: string, actor: string, sourceApp: string, externalReference: string}|null
	 */
	private function conclusionOf(array $ran, string $run): ?array {
		$steps   = $this->stepsOfRun(subject: $ran['subject'], run: $run);
		$actions = $this->actionsOf(steps: $steps);
		if ($actions === []) {
			return null;
		}

		$last = $actions[(count($actions) - 1)];
		[$sourceApp, $externalReference] = $this->provenanceOf(routeId: $this->routeIdOf(steps: $steps));
		if ($sourceApp === '') {
			return null;
		}

		return [
			'actions'           => $actions,
			'outcome'           => $this->outcomeOf(action: $last['action']),
			'actor'             => $last['actor'],
			'sourceApp'         => $sourceApp,
			'externalReference' => $externalReference,
		];
	}//end conclusionOf()

	/**
	 * The steps of one run of a subject.
	 *
	 * @param string $subject The subject uuid.
	 * @param string $run     The run's uuid.
	 *
	 * @return list<array<string, mixed>> The run's steps.
	 */
	private function stepsOfRun(string $subject, string $run): array {
		return array_values(
			array_filter(
				$this->engine->runStepsFor(subject: $subject),
				static fn (array $step): bool => ($step['run'] ?? '') === $run
			)
		);
	}//end stepsOfRun()

	/**
	 * The outcome the producer hears: a refusal at intake reads as `ended-at-intake`.
	 *
	 * @param string $action The last action's verb.
	 *
	 * @return string The outcome.
	 */
	private function outcomeOf(string $action): string {
		if ($action === 'niet-ontvankelijk') {
			return 'ended-at-intake';
		}

		return $action;
	}//end outcomeOf()

	/**
	 * The route a run's steps belong to: the last route any of them names.
	 *
	 * @param list<array<string, mixed>> $steps The run's steps.
	 *
	 * @return string The route id, or '' when no step names one.
	 */
	private function routeIdOf(array $steps): string {
		$routeId = '';
		foreach ($steps as $step) {
			$routeId = (string)($step['route'] ?? $routeId);
		}

		return $routeId;
	}//end routeIdOf()

	/**
	 * The decided steps as actions, oldest first; open and cancelled steps are not actions.
	 *
	 * @param list<array<string, mixed>> $steps The run's steps.
	 *
	 * @return list<array<string, mixed>> The actions.
	 */
	private function actionsOf(array $steps): array {
		$actions = [];
		foreach ($steps as $step) {
			$status = (string)($step['status'] ?? '');
			if (in_array($status, ['active', 'pending', 'cancelled'], true) === true) {
				continue;
			}

			$actions[] = $this->actionOf(step: $step, status: $status);
		}

		usort($actions, static fn (array $a, array $b): int => strcmp($a['recordedAt'], $b['recordedAt']));

		return $actions;
	}//end actionsOf()

	/**
	 * One decided step as an action.
	 *
	 * @param array<string, mixed> $step   The step.
	 * @param string               $status The step's status, which is the action taken.
	 *
	 * @return array<string, mixed> The action.
	 */
	private function actionOf(array $step, string $status): array {
		return [
			'step'       => (int)($step['sequence'] ?? 0),
			'action'     => $status,
			'actor'      => (string)($step['decidedBy'] ?? ''),
			'comment'    => (string)($step['comment'] ?? ''),
			'recordedAt' => (string)($step['decidedAt'] ?? ''),
		];
	}//end actionOf()

	/**
	 * Whether the producer already heard of this run's conclusion; marks it as heard if not.
	 *
	 * OpenRegister may dispatch a run's terminal event more than once (its
	 * listeners are idempotent by contract); the producer hears of the
	 * conclusion once. Marked before dispatch, so a failing consumer does
	 * not turn into a second announcement.
	 *
	 * @param string $run     The run's uuid.
	 * @param string $outcome The outcome to record.
	 *
	 * @return bool True when it was announced before.
	 */
	private function alreadyAnnounced(string $run, string $outcome): bool {
		if ($this->appConfig === null) {
			return false;
		}

		$key = 'approval_run_announced_'.$run;
		if ($this->appConfig->getValueString(AppIdentity::APP_ID, $key, '') !== '') {
			return true;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $outcome);

		return false;
	}//end alreadyAnnounced()

	/**
	 * The event that tells the producer its route concluded.
	 *
	 * @param array<string, mixed> $ran        The run's subject, as the flow gateway gives it.
	 * @param array<string, mixed> $conclusion What the run concluded with.
	 *
	 * @return ApprovalRouteConcludedEvent The event.
	 */
	private function eventFor(array $ran, array $conclusion): ApprovalRouteConcludedEvent {
		return new ApprovalRouteConcludedEvent(
			subject: $ran['subject'],
			sourceApp: $conclusion['sourceApp'],
			outcome: $conclusion['outcome'],
			actor: $conclusion['actor'],
			correlationId: $conclusion['externalReference'],
			subjectSchema: $ran['schema'],
			externalReference: $conclusion['externalReference'],
			actions: $conclusion['actions'],
			clearance: $this->clearanceOf(subject: $ran['subject']),
		);
	}//end eventFor()

	/**
	 * The clearance answer to carry on the conclusion.
	 *
	 * @param string $subject The subject uuid.
	 *
	 * @return array<string, mixed> The answer, or an empty array when nothing can
	 *         work one out.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 */
	private function clearanceOf(string $subject): array {
		if ($this->clearanceService === null) {
			return [];
		}

		try {
			$clearance = $this->clearanceService->clearanceFor(
				routes: $this->engine->routesWithStagesFor(subject: $subject)
			);
		} catch (Throwable $e) {
			// An empty answer, not a cleared one. The consumer's fail-closed
			// reading is what makes that safe.
			$this->logger->warning(
				'Decidiq: could not work out the clearance for a concluded route',
				['subject' => $subject, 'error' => $e->getMessage()]
			);
			return [];
		}

		$clearance['reason'] = $this->clearanceService->describe(clearance: $clearance);

		return $clearance;
	}//end clearanceOf()

	/**
	 * The provenance pair of the route these stages came from.
	 *
	 * Resolved with find(), NOT findAll() with a top-level 'id' filter: that
	 * filter runs against the object's own JSON properties, where no `id`
	 * lives, so it matched NOTHING — every route's provenance resolved to
	 * empty, read as "internal route, no producer waiting", and the
	 * conclusion was silently skipped. dossiq never heard a single one.
	 *
	 * @param string $routeId The route id the stages back-reference.
	 *
	 * @return array{0: string, 1: string} [sourceApp, externalReference].
	 */
	private function provenanceOf(string $routeId): array {
		if ($routeId === '') {
			return ['', ''];
		}

		$row = $this->store->find(schema: 'approval-route', uuid: $routeId);
		if ($row === null) {
			return ['', ''];
		}

		return [
			(string)($row['sourceApp'] ?? ''),
			(string)($row['externalReference'] ?? ''),
		];
	}//end provenanceOf()

}//end class
