<?php

/**
 * Decidiq approval-route engine.
 *
 * Turns an `ApprovalRoute` template into `DecisionStage` rows against a subject,
 * and advances them as `ApprovalAction`s arrive.
 *
 * WHY THIS CLASS EXISTS. `DecisionStage` modelled the stages of a route and
 * NOTHING in this app ever wrote one — six seeded rows, two readers, and a route
 * tab whose own header says it is read-only. A schema without an engine is a
 * description of a capability, not the capability.
 *
 * THE ENGINE IS FAIL-CLOSED. An action by an actor the active stage does not
 * name is refused; a skip of a mandatory stage is refused; a return that points
 * forwards is refused. A sign-off route is only worth anything if the sequence
 * is enforced, and a guard whose result the caller may ignore is not a guard.
 *
 * THE PARAFERING RUNTIME LIVES HERE NOW (parafering-route-runtime). dossiq's
 * pipeline owned four things this engine did not: a stage-typed action
 * vocabulary, mandated delegate signing, a return that goes back to the sender
 * rather than to an earlier step, and steps that run in parallel. All four are
 * absorbed below, so dossiq can retire its route advancement the way it retired
 * decision authoring — raise, wait for the conclusion, record.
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
 * @spec openspec/specs/approval-routes/spec.md
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\ApprovalRouteServiceInterface;
use OCP\IL10N;
use Override;
use RuntimeException;

/**
 * What a route on a subject reads: its runs on OpenRegister's flow engine, and
 * the stage rows of routes the retired stage engine ran, kept as history.
 *
 * The stage engine that advanced those rows was deleted (retire-the-stage-approval-engine
 * 9.1). Every route is sent as a flow (ApprovalRouteFlowStarter) and acted on
 * through its step tasks; this class answers whether a subject may be reached,
 * which routes it waits on, and what its steps are.
 *
 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
class ApprovalRouteService implements ApprovalRouteServiceInterface {
	/**
	 * Shapes a run's open step tasks as the routes the clearance answer reads.
	 *
	 * @var OpenApprovalGuard
	 */
	private readonly OpenApprovalGuard $openGuard;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectStore      $store Reads the subject, the route rows and the stage rows.
	 * @param ApprovalFlowGateway|null $flows Reads the tasks of routes sent as flows; null reads stage rows only.
	 * @param IL10N|null               $l10n  Translates the refusals; null keeps the English source.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function __construct(
		private readonly RegisterObjectStore $store,
		private readonly ?ApprovalFlowGateway $flows=null,
		private readonly ?IL10N $l10n=null,
	) {
		$this->openGuard = new OpenApprovalGuard();
	}//end __construct()

	/**
	 * Translate a refusal, falling back to the English source.
	 *
	 * @param string            $text       The English source string.
	 * @param array<int, mixed> $parameters Values for its placeholders.
	 *
	 * @return string The refusal in the reader's language.
	 */
	private function translate(string $text, array $parameters=[]): string {
		return ($this->l10n?->t($text, $parameters) ?? vsprintf($text, $parameters));
	}//end translate()

	/**
	 * Refuse a caller who cannot reach the subject.
	 *
	 * A REAL authorisation check, not an authentication one. Instantiating a
	 * route writes sign-off stages against someone else's object, so "is signed
	 * in" is not the question — "may this user see this subject" is.
	 *
	 * The check is delegated to OpenRegister: the read runs as the acting user,
	 * so OR's register RBAC and multitenancy decide. A user who cannot reach the
	 * subject gets nothing back, and nothing back is a refusal.
	 *
	 * THE SUBJECT MAY BE ANOTHER APP'S OBJECT (REQ-AR-008 holds a route on a
	 * document). A subject named with its register is read there. Without one,
	 * decidiq's own register is asked first; when OpenRegister refuses because
	 * that register does not carry the schema (a dossiq `informatieobject`),
	 * the subject is read by uuid across every register instead. Both reads
	 * still run as the acting user, so the check stays an authorisation check.
	 * A schema decidiq DOES carry whose object is not there is still refused:
	 * the fallback answers "wrong register", never "not allowed".
	 *
	 * @param string $subject The subject's uuid.
	 * @param string $subjectSchema The subject's schema slug.
	 * @param string $subjectRegister The subject's register; '' when unknown.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the subject cannot be reached.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-008)
	 */
	#[Override]
	public function assertSubjectAccessible(string $subject, string $subjectSchema, string $subjectRegister = ''): void {
		if ($subject === '' || $subjectSchema === '') {
			throw new RuntimeException('A subject and its schema are required.');
		}

		// Resolved with find(), NOT findAll() + a top-level 'id' filter: OpenRegister
		// applies filters to the object's own JSON properties and its identity
		// lives in `@self`, so the filter form matches nothing and reads as
		// "unreachable" for every subject that exists (dossiq#1686's class).
		if ($this->store->findSubject(uuid: $subject, schema: $subjectSchema, register: $subjectRegister) === null) {
			throw new RuntimeException($this->translate(text: 'This subject cannot be reached, so no route may be started on it.'));
		}
	}//end assertSubjectAccessible()

	/**
	 * The subject's stages, ordered by sequence.
	 *
	 * PUBLIC because the cross-app command seam needs to answer "did that action
	 * finish the route" and must do it by asking THIS class, not by running its
	 * own query. A second reader of decision-stage rows is how the seam and the
	 * engine start to disagree about what a route's state is.
	 *
	 * @param string $subject The subject uuid.
	 *
	 * @return array<int, array<string, mixed>> The stages.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	#[Override]
	public function stagesFor(string $subject): array {
		$rows = $this->store->findAll(schema: 'decision-stage', filters: ['decision' => $subject]);
		usort($rows, static fn (array $a, array $b): int => ((int)$a['sequence'] <=> (int)$b['sequence']));

		return $rows;
	}//end stagesFor()

	/**
	 * The routes on a subject, each with the steps it still waits on, shaped for the clearance question.
	 *
	 * A route sent as a flow waits on the open steps of its run
	 * (retire-the-stage-approval-engine 5.2). Stage rows are what the retired
	 * stage engine left: they still hold a subject that was never sent as a flow,
	 * since a route somebody started there was never concluded and reading it as
	 * cleared would let the subject past an approval nobody gave; once the
	 * subject is sent as a flow, the run answers and the stage rows are history.
	 * A stage whose `route` is empty is a route in its own right.
	 *
	 * @param string $subject The subject uuid.
	 *
	 * @return array<int, array<string, mixed>> The routes with their waiting steps.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function routesWithStagesFor(string $subject): array {
		$tasks = [];
		if ($this->flows !== null) {
			$tasks = $this->flows->routeTasksOn(subject: $subject);
		}

		if ($tasks !== []) {
			$open = array_values(array_filter($tasks, static fn (array $task): bool => ($task['terminal'] ?? false) === false));
			$routes = [];
			foreach ($this->openGuard->routesFromOpenTasks(tasks: $open) as $run) {
				$routes[] = $this->routeWithStages(routeId: $run['id'], stages: $run['stages']);
			}

			return $routes;
		}

		$grouped = [];
		foreach ($this->stagesFor(subject: $subject) as $stage) {
			$routeId = (string)($stage['route'] ?? '');
			if (isset($grouped[$routeId]) === false) {
				$grouped[$routeId] = [];
			}

			$grouped[$routeId][] = $stage;
		}

		$routes = [];
		foreach ($grouped as $routeId => $stages) {
			$routes[] = $this->routeWithStages(routeId: (string)$routeId, stages: $stages);
		}

		return $routes;
	}//end routesWithStagesFor()

	/**
	 * A subject's route steps, read from its approval runs' tasks.
	 *
	 * @param string $subject The subject uuid; the caller has checked it is reachable.
	 *
	 * @return list<array<string, mixed>> The steps, oldest run first; none without a flow reader.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function runStepsFor(string $subject): array {
		if ($this->flows === null) {
			return [];
		}

		return $this->openGuard->stepsFromRunTasks(tasks: $this->flows->routeTasksOn(subject: $subject));
	}//end runStepsFor()

	/**
	 * One route on a subject, in the shape the clearance question reads.
	 *
	 * @param string                           $routeId The route's id; '' for a route held without a template.
	 * @param array<int, array<string, mixed>> $stages  Its stages, or the open steps of its run.
	 *
	 * @return array<string, mixed> The route with `id`, `name`, `required` and `stages`.
	 */
	private function routeWithStages(string $routeId, array $stages): array {
		$route = null;
		if ($routeId !== '') {
			$route = $this->store->find(schema: 'approval-route', uuid: $routeId);
		}

		return [
			'id' => $routeId,
			'name' => (string)($route['name'] ?? ''),
			// Unset reads as required, here as in the clearance service: a
			// route somebody bothered to start is one somebody is waiting
			// on, and a route we could not read must not clear a subject.
			'required' => (($route['required'] ?? true) !== false),
			'stages' => $stages,
		];
	}//end routeWithStages()
}//end class
