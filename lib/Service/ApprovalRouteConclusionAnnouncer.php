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
 *
 * @psalm-api Reached through ApprovalConclusionAnnouncerInterface, so psalm sees no caller of its public methods.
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

		[$actions, $routeId] = self::actionsOf(steps: $this->runSteps(subject: $ran['subject'], run: $run));
		if ($actions === []) {
			return;
		}

		[$sourceApp, $externalReference] = $this->provenanceOf(routeId: $routeId);
		if ($sourceApp === '') {
			// Internal route: no producer is waiting on an event.
			return;
		}

		$last    = $actions[(count($actions) - 1)];
		$outcome = self::outcomeOf(action: $last['action']);
		if ($this->claimAnnouncement(run: $run, outcome: $outcome) === false) {
			return;
		}

		$this->dispatchConclusion(
			ran: $ran,
			conclusion: ['sourceApp' => $sourceApp, 'reference' => $externalReference, 'outcome' => $outcome, 'actor' => $last['actor'], 'actions' => $actions]
		);
	}//end announceRun()

	/**
	 * The engine's steps of one run on a subject.
	 *
	 * @param string $subject The subject uuid.
	 * @param string $run     The run's uuid.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function runSteps(string $subject, string $run): array {
		return array_values(
			array_filter(
				$this->engine->runStepsFor(subject: $subject),
				static fn (array $step): bool => ($step['run'] ?? '') === $run
			)
		);
	}//end runSteps()

	/**
	 * The decided steps as actions in the order they were recorded, and the route the steps belong to.
	 *
	 * @param list<array<string, mixed>> $steps The run's steps.
	 *
	 * @return array{0: list<array{step:int,action:string,actor:string,comment:string,recordedAt:string}>, 1: string}
	 */
	private static function actionsOf(array $steps): array {
		$actions = [];
		$routeId = '';
		foreach ($steps as $step) {
			$routeId = (string)($step['route'] ?? $routeId);
			if (in_array((string)($step['status'] ?? ''), ['active', 'pending', 'cancelled'], true) === false) {
				$actions[] = self::actionOf(step: $step);
			}
		}

		usort($actions, static fn (array $a, array $b): int => strcmp($a['recordedAt'], $b['recordedAt']));

		return [$actions, $routeId];
	}//end actionsOf()

	/**
	 * One decided step as an action on the conclusion.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return array{step:int,action:string,actor:string,comment:string,recordedAt:string}
	 */
	private static function actionOf(array $step): array {
		return [
			'step'       => (int)($step['sequence'] ?? 0),
			'action'     => (string)($step['status'] ?? ''),
			'actor'      => (string)($step['decidedBy'] ?? ''),
			'comment'    => (string)($step['comment'] ?? ''),
			'recordedAt' => (string)($step['decidedAt'] ?? ''),
		];
	}//end actionOf()

	/**
	 * The run's outcome: the last action, with a refusal at intake named as such.
	 *
	 * @param string $action The last recorded action.
	 *
	 * @return string The outcome
	 */
	private static function outcomeOf(string $action): string {
		if ($action === 'niet-ontvankelijk') {
			return 'ended-at-intake';
		}

		return $action;
	}//end outcomeOf()

	/**
	 * Mark the run as announced; false when it already was.
	 *
	 * OpenRegister may dispatch a run's terminal event more than once (its
	 * listeners are idempotent by contract); the producer hears of the
	 * conclusion once. Marked before dispatch, so a failing consumer does
	 * not turn into a second announcement.
	 *
	 * @param string $run     The run's uuid.
	 * @param string $outcome The outcome to record.
	 *
	 * @return bool True when this call may announce
	 */
	private function claimAnnouncement(string $run, string $outcome): bool {
		if ($this->appConfig === null) {
			return true;
		}

		$key = 'approval_run_announced_'.$run;
		if ($this->appConfig->getValueString(AppIdentity::APP_ID, $key, '') !== '') {
			return false;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $outcome);

		return true;
	}//end claimAnnouncement()

	/**
	 * Dispatch the conclusion to the producing app.
	 *
	 * @param array{subject:string,schema:string,flow:string}                                      $ran        The run's subject.
	 * @param array{sourceApp:string,reference:string,outcome:string,actor:string,actions:list<array<string, mixed>>} $conclusion What the run concluded.
	 *
	 * @return void
	 */
	private function dispatchConclusion(array $ran, array $conclusion): void {
		$this->dispatcher->dispatchTyped(
			new ApprovalRouteConcludedEvent(
				subject: $ran['subject'],
				sourceApp: $conclusion['sourceApp'],
				outcome: $conclusion['outcome'],
				actor: $conclusion['actor'],
				correlationId: $conclusion['reference'],
				subjectSchema: $ran['schema'],
				externalReference: $conclusion['reference'],
				actions: $conclusion['actions'],
				clearance: $this->clearanceOf(subject: $ran['subject']),
			)
		);
	}//end dispatchConclusion()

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
