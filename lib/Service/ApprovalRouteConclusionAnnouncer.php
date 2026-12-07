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
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteConclusionAnnouncerInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Announces a concluded route, from whichever path concluded it.
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */
class ApprovalRouteConclusionAnnouncer implements ApprovalRouteConclusionAnnouncerInterface {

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
	 * Announce the subject's conclusion, when it has one.
	 *
	 * Safe to call after every recorded action: a route that still holds an
	 * active stage is not concluded and announces nothing, and a subject with
	 * no stages at all never travelled a route.
	 *
	 * Never throws: the action that concluded the route is already recorded,
	 * and an announcement failure must not read as a refusal of the signature.
	 *
	 * @param string $subject The subject uuid.
	 * @param string $correlationId Correlation id to echo when the caller holds
	 *        one (the cross-app command path does); resolved from the route's
	 *        external reference otherwise.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parafering-route-runtime/spec.md
	 */
	public function announceIfConcluded(string $subject, string $correlationId = ''): void {
		try {
			$this->announce(subject: $subject, correlationId: $correlationId);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: could not announce a concluded approval route',
				['subject' => $subject, 'error' => $e->getMessage()]
			);
		}
	}//end announceIfConcluded()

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
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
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

		$subject = $ran['subject'];
		$steps   = array_values(
			array_filter(
				$this->engine->runStepsFor(subject: $subject),
				static fn (array $step): bool => ($step['run'] ?? '') === $run
			)
		);

		$actions = [];
		$routeId = '';
		foreach ($steps as $step) {
			$routeId = (string)($step['route'] ?? $routeId);
			$status  = (string)($step['status'] ?? '');
			if (in_array($status, ['active', 'pending', 'cancelled'], true) === true) {
				continue;
			}

			$actions[] = [
				'step'       => (int)($step['sequence'] ?? 0),
				'action'     => $status,
				'actor'      => (string)($step['decidedBy'] ?? ''),
				'comment'    => (string)($step['comment'] ?? ''),
				'recordedAt' => (string)($step['decidedAt'] ?? ''),
			];
		}//end foreach

		if ($actions === []) {
			return;
		}

		usort($actions, static fn (array $a, array $b): int => strcmp($a['recordedAt'], $b['recordedAt']));
		$last    = $actions[(count($actions) - 1)];
		$outcome = $last['action'];
		if ($outcome === 'niet-ontvankelijk') {
			$outcome = 'ended-at-intake';
		}

		[$sourceApp, $externalReference] = $this->provenanceOf(routeId: $routeId);
		if ($sourceApp === '') {
			// Internal route: no producer is waiting on an event.
			return;
		}

		// OpenRegister may dispatch a run's terminal event more than once (its
		// listeners are idempotent by contract); the producer hears of the
		// conclusion once. Marked before dispatch, so a failing consumer does
		// not turn into a second announcement.
		$key = 'approval_run_announced_'.$run;
		if ($this->appConfig !== null) {
			if ($this->appConfig->getValueString(AppIdentity::APP_ID, $key, '') !== '') {
				return;
			}

			$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $outcome);
		}

		$this->dispatcher->dispatchTyped(
			new ApprovalRouteConcludedEvent(
				subject: $subject,
				sourceApp: $sourceApp,
				outcome: $outcome,
				actor: $last['actor'],
				correlationId: $externalReference,
				subjectSchema: $ran['schema'],
				externalReference: $externalReference,
				actions: $actions,
				clearance: $this->clearanceOf(subject: $subject),
			)
		);
	}//end announceRun()

	/**
	 * The unguarded announcement.
	 *
	 * @param string $subject The subject uuid.
	 * @param string $correlationId Correlation override from the caller.
	 *
	 * @return void
	 */
	private function announce(string $subject, string $correlationId): void {
		$conclusion = $this->conclusionOf(stages: $this->engine->stagesFor(subject: $subject));
		if ($conclusion === null) {
			return;
		}

		[$subjectSchema, $routeId, $outcome] = $conclusion;

		[$sourceApp, $externalReference] = $this->provenanceOf(routeId: $routeId);
		if ($sourceApp === '') {
			// Internal route: no producer is waiting on an event.
			return;
		}

		$actions = $this->actionTrail(subject: $subject);
		$actor = '';
		if ($actions !== []) {
			$actor = (string)($actions[(count($actions) - 1)]['actor'] ?? '');
		}

		if ($correlationId === '') {
			$correlationId = $externalReference;
		}

		$this->dispatcher->dispatchTyped(
			new ApprovalRouteConcludedEvent(
				subject: $subject,
				sourceApp: $sourceApp,
				outcome: $outcome,
				actor: $actor,
				correlationId: $correlationId,
				subjectSchema: $subjectSchema,
				externalReference: $externalReference,
				actions: $actions,
				// A route concluding is not the same as a subject being
				// cleared: another required route on the same subject may still
				// be waiting, and a consumer that read this conclusion as the
				// clearance would close past it.
				clearance: $this->clearanceOf(subject: $subject),
			)
		);
	}//end announce()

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
	 * What the stages say, when they say "concluded".
	 *
	 * Null when the subject never travelled a route, is still travelling (an
	 * active stage remains), or was instantiated and never touched (no stage
	 * ever decided anything).
	 *
	 * @param array<int, array<string, mixed>> $stages The subject's stages.
	 *
	 * @return array{0: string, 1: string, 2: string}|null [subjectSchema, routeId, outcome].
	 */
	private function conclusionOf(array $stages): ?array {
		if ($stages === []) {
			return null;
		}

		$subjectSchema = '';
		$routeId = '';
		$outcome = '';
		foreach ($stages as $stage) {
			if ((string)($stage['status'] ?? '') === 'active') {
				// Still travelling.
				return null;
			}

			$stageOutcome = (string)($stage['outcome'] ?? '');
			if ($stageOutcome !== '') {
				$outcome = $stageOutcome;
			}

			if ($subjectSchema === '') {
				$subjectSchema = (string)($stage['note'] ?? '');
			}

			if ($routeId === '') {
				$routeId = (string)($stage['route'] ?? '');
			}
		}

		if ($outcome === '') {
			// No stage ever decided: instantiated and untouched, not concluded.
			return null;
		}

		return [$subjectSchema, $routeId, $outcome];
	}//end conclusionOf()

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

	/**
	 * Every action recorded against the subject, chronological.
	 *
	 * @param string $subject The subject uuid.
	 *
	 * @return array<int, array<string, mixed>> The actions.
	 */
	private function actionTrail(string $subject): array {
		$rows = $this->store->findAll(schema: 'approval-action', filters: ['subject' => $subject]);
		usort(
			$rows,
			static fn (array $a, array $b): int => strcmp(
				(string)($a['recordedAt'] ?? ''),
				(string)($b['recordedAt'] ?? '')
			)
		);

		return $rows;
	}//end actionTrail()

}//end class
