<?php

/**
 * Decidiq approval-route command engine.
 *
 * The thin idempotent layer the cross-app seam sits on. It resolves a route
 * template by its provenance pair and then DELEGATES to
 * {@see \OCA\Decidiq\Service\ApprovalRouteService} for everything a route
 * actually does.
 *
 * 🔴 IT IS NOT A SECOND ENGINE, and that is the whole design constraint. Which
 * stage is active, what a return does to the stages after it, which actors may
 * act, whether a mandatory stage may be skipped — all of that lives in
 * ApprovalRouteService and none of it is restated here. A seam that
 * re-implemented any of it would drift from the REST path silently, and the two
 * would answer differently for the same action.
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
 * @spec openspec/specs/approval-route-events/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\ApprovalRouteCommandServiceInterface;
use RuntimeException;

/**
 * Idempotent upsert of an approval-route template, plus delegated travel.
 *
 * @spec openspec/specs/approval-route-events/spec.md
 */
class ApprovalRouteCommandService implements ApprovalRouteCommandServiceInterface {

	/**
	 * Schema slug of the route template.
	 */
	private const SCHEMA_ROUTE = 'approval-route';

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectStore           $store   Reads and writes decidiq's register objects.
	 * @param ApprovalRouteService          $engine  The route engine every rule lives in.
	 * @param ApprovalRouteFlowStarter|null $flows   Sends a held route as an OpenRegister flow run; null keeps the old engine.
	 * @param ApprovalFlowGateway|null      $gateway Completes a step task for an action that arrives over the seam.
	 * @param MandateDirectory|null         $mandates Judges a mandate a delegate signs under; null refuses signing on behalf.
	 */
	public function __construct(
		private readonly RegisterObjectStore $store,
		private readonly ApprovalRouteService $engine,
		private readonly ?ApprovalRouteFlowStarter $flows = null,
		private readonly ?ApprovalFlowGateway $gateway = null,
		private readonly ?MandateDirectory $mandates = null,
	) {
	}//end __construct()

	/**
	 * Hold a route template, and optionally start a subject travelling it.
	 *
	 * @param string $sourceApp App id of the producer.
	 * @param string $externalReference The producer's own id for the route.
	 * @param array<string, mixed> $template The template: name, steps and the optional descriptors.
	 * @param string $subject Optional subject to instantiate against.
	 * @param string $subjectSchema Schema slug of that subject.
	 *
	 * @return array{id: string, created: bool, stageCount: int} What happened.
	 *
	 * @throws RuntimeException When the command is incomplete or a write fails.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	public function holdRoute(
		string $sourceApp,
		string $externalReference,
		array $template,
		string $subject = '',
		string $subjectSchema = '',
	): array {
		if ($sourceApp === '' || $externalReference === '') {
			throw new RuntimeException(
				'An approval-route command needs both sourceApp and externalReference: they are the key a re-run resolves on'
			);
		}

		$payload  = $this->buildTemplate(sourceApp: $sourceApp, externalReference: $externalReference, template: $template);
		$existing = $this->findRoute(sourceApp: $sourceApp, externalReference: $externalReference);
		$stored   = $this->store->save(schema: self::SCHEMA_ROUTE, object: $payload, uuid: $this->idOf(row: ($existing ?? [])));

		$routeId = $this->idOf(row: $stored);
		if ($routeId === null) {
			throw new RuntimeException('OpenRegister returned an approval route with no id');
		}

		$stageCount = $this->travel(
			route: $stored,
			travel: ['routeId' => $routeId, 'subject' => $subject, 'subjectSchema' => $subjectSchema]
		);

		return ['id' => $routeId, 'created' => ($existing === null), 'stageCount' => $stageCount];

	}//end holdRoute()

	/**
	 * Record one action against a subject already travelling a route.
	 *
	 * @param array<string, mixed> $action The action, in the engine's own shape.
	 *
	 * @return array{recorded: bool, completed: bool} What happened.
	 *
	 * @throws RuntimeException When the engine refuses.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	public function recordAction(array $action): array {
		// A subject on a flow: the action completes its open step task.
		$open = $this->openRunStepsOf(subject: (string)($action['subject'] ?? ''));
		if ($open !== [] && $this->gateway !== null) {
			return $this->recordOnRun(action: $action, open: $open);
		}

		// Stage rows of the retired stage engine are history: nothing acts on
		// them any more (retire-the-stage-approval-engine 9.1).
		throw new RuntimeException('This subject has no step waiting on a person; there is nothing to act on.');

	}//end recordAction()

	/**
	 * The outcome recorded on the last decided stage of a subject's route.
	 *
	 * @param string $subject The subject uuid.
	 *
	 * @return string The outcome, or an empty string.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	public function finalOutcomeOf(string $subject): string {
		$steps = $this->engine->runStepsFor(subject: $subject);
		if ($steps !== []) {
			return $this->runOutcomeOf(steps: $steps);
		}

		$stages = $this->engine->stagesFor(subject: $subject);

		$outcome = '';
		foreach ($stages as $stage) {
			$stageOutcome = (string)($stage['outcome'] ?? '');
			if ($stageOutcome !== '') {
				$outcome = $stageOutcome;
			}
		}

		return $outcome;

	}//end finalOutcomeOf()

	/**
	 * Start the subject travelling the held route, when a subject was named.
	 *
	 * @param array<string, mixed>                                         $route  The stored route.
	 * @param array{routeId: string, subject: string, subjectSchema: string} $travel The route's id, the subject's uuid and its schema slug.
	 *
	 * @return int The number of steps the route travels; 0 without a subject.
	 *
	 * @throws RuntimeException When a subject is named but this installation offers no flows.
	 */
	private function travel(array $route, array $travel): int {
		if ($travel['subject'] === '') {
			return 0;
		}

		if ($this->flows === null) {
			// The stage engine that travelled a route without OpenRegister's
			// flows was retired (retire-the-stage-approval-engine 9.1).
			throw new RuntimeException('Approval routes run on OpenRegister flows, which this installation does not offer.');
		}

		// On the flow (retire-the-stage-approval-engine 2.1): one run per
		// travel, and a re-run of the same command while that run is still
		// open starts nothing, as instantiate() never doubled the stages.
		return $this->travelAsFlow(
			route: $route,
			routeId: $travel['routeId'],
			subject: $travel['subject'],
			subjectSchema: $travel['subjectSchema']
		);

	}//end travel()

	/**
	 * Send a held route on a subject as a flow run, unless one of its runs is still open there.
	 *
	 * @param array<string, mixed> $route         The stored route.
	 * @param string               $routeId       The route's id.
	 * @param string               $subject       The subject's uuid.
	 * @param string               $subjectSchema The subject's schema slug.
	 *
	 * @return int The number of steps the route travels.
	 */
	private function travelAsFlow(array $route, string $routeId, string $subject, string $subjectSchema): int {
		$steps = count((array)($route['steps'] ?? []));
		foreach ($this->openRunStepsOf(subject: $subject) as $open) {
			if ((string)($open['route'] ?? '') === $routeId) {
				return $steps;
			}
		}

		if ($subjectSchema === '') {
			$subjectSchema = ApprovalFlowSubject::DECISION_SCHEMA;
		}

		$this->flows?->send(
			route: $route,
			request: [
				'subject'       => $subject,
				'subjectSchema' => $subjectSchema,
				'nominations'   => [],
				'requester'     => '',
				'deadline'      => '',
				'stages'        => $this->engine->stagesFor(subject: $subject),
			]
		);

		return $steps;
	}//end travelAsFlow()

	/**
	 * Record an action that arrived over the seam by completing the actor's open step task.
	 *
	 * The command and answer shapes stay: `recorded` once OpenRegister took the
	 * completion, `completed` once no step of that run is open any more. The
	 * actor's own open step is completed; with none, the first open step is
	 * tried and OpenRegister's refusal (not the named person) is the answer.
	 *
	 * @param array<string, mixed>       $action The action: subject, actor, action, comment, returnToStep, ...
	 * @param list<array<string, mixed>> $open   The subject's open run steps.
	 *
	 * @return array{recorded: bool, completed: bool} What happened.
	 *
	 * @throws RuntimeException When the action cannot be recorded on a flow step.
	 */
	private function recordOnRun(array $action, array $open): array {
		$step  = $this->stepToComplete(action: $action, open: $open);
		$actor = (string)($action['actor'] ?? '');
		$verb  = $this->assertMayComplete(step: $step, action: $action);

		$answers = [];
		if ((int)($action['returnToStep'] ?? 0) > 0) {
			$answers['returnToStep'] = (int)$action['returnToStep'];
		}

		$comment = (string)($action['comment'] ?? '');
		if ($comment === '') {
			$comment = (string)($action['advice'] ?? '');
		}

		$this->gateway?->completeTask(
			task: (string)$step['task'],
			outcome: $verb,
			comment: $comment,
			answers: $answers,
			actor: $actor
		);

		$stillOpen = array_filter(
			$this->openRunStepsOf(subject: (string)($action['subject'] ?? '')),
			static fn (array $other): bool => ($other['run'] ?? '') === ($step['run'] ?? '')
		);

		return ['recorded' => true, 'completed' => ($stillOpen === [])];
	}//end recordOnRun()

	/**
	 * The open step an action completes: the actor's own, else the first, handed to a mandated delegate when one signs.
	 *
	 * @param array<string, mixed>       $action The action.
	 * @param list<array<string, mixed>> $open   The subject's open run steps.
	 *
	 * @return array<string, mixed> The step.
	 *
	 * @throws RuntimeException When no open step waits on a person.
	 */
	private function stepToComplete(array $action, array $open): array {
		// A committee step waits on the committee's meeting, not on a person.
		$open = array_values(array_filter($open, static fn (array $step): bool => (string)($step['task'] ?? '') !== ''));
		if ($open === []) {
			throw new RuntimeException('This step waits on the committee\'s decision at its meeting, not on a person.');
		}

		$actor      = (string)($action['actor'] ?? '');
		$onBehalfOf = trim((string)($action['onBehalfOf'] ?? ''));
		$mandate    = trim((string)($action['mandate'] ?? ''));

		$step = $open[0];
		foreach ($open as $candidate) {
			if (self::names(step: $candidate, actor: $actor) === true
				|| ($onBehalfOf !== '' && (string)($candidate['assignedPerson'] ?? '') === $onBehalfOf)
			) {
				$step = $candidate;
				break;
			}
		}

		if ($onBehalfOf !== '' || $mandate !== '') {
			$this->handToMandatedDelegate(step: $step, actor: $actor, onBehalfOf: $onBehalfOf, mandate: $mandate);
			$step['assignedPerson'] = $actor;
		}

		return $step;
	}//end stepToComplete()

	/**
	 * Refuse an action the step does not allow, and return its verb.
	 *
	 * @param array<string, mixed> $step   The step.
	 * @param array<string, mixed> $action The action.
	 *
	 * @return string The verb.
	 *
	 * @throws RuntimeException When the actor is not the named person or the verb is not offered.
	 */
	private function assertMayComplete(array $step, array $action): string {
		self::assertNamesActor(step: $step, actor: (string)($action['actor'] ?? ''));

		return self::assertVerbOffered(step: $step, action: $action);
	}//end assertMayComplete()

	/**
	 * Refuse an actor who is not the person the step names.
	 *
	 * The seam's rule, as on the old engine: only the person a step names
	 * acts on it (REQ-ARE-004). OpenRegister would also let an administrator
	 * complete somebody else's task, which a producer must not be able to
	 * do in somebody's name. A step for a group or role names no person
	 * here; OpenRegister decides who of them may.
	 *
	 * @param array<string, mixed> $step  The step.
	 * @param string               $actor The acting user.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the actor is not the named person.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	private static function assertNamesActor(array $step, string $actor): void {
		$named = (string)($step['assignedPerson'] ?? '') !== '' || ((array)($step['candidates'] ?? [])) !== [];
		if ($named === true && self::names(step: $step, actor: $actor) === false) {
			throw new RuntimeException(sprintf('%s is not the person this step waits on.', $actor));
		}
	}//end assertNamesActor()

	/**
	 * Refuse a verb the step does not offer, or an advice without its text, and return the verb.
	 *
	 * @param array<string, mixed> $step   The step.
	 * @param array<string, mixed> $action The action.
	 *
	 * @return string The verb.
	 *
	 * @throws RuntimeException When the verb is not offered or an advice has no text.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	private static function assertVerbOffered(array $step, array $action): string {
		// REQ-PRR-001: the verb is one the step's stage type offers, and an
		// advice carries its text. OpenRegister records the offered outcomes on
		// the task for its inbox but does not refuse another one, so the seam
		// refuses it here, before anything is written.
		$verb    = (string)($action['action'] ?? '');
		$offered = (array)($step['outcomes'] ?? []);
		if ($offered !== [] && in_array($verb, $offered, true) === false) {
			throw new RuntimeException(sprintf('This step completes with %s, not with %s.', implode(', ', $offered), $verb));
		}

		self::assertAdviceHasText(verb: $verb, action: $action);

		return $verb;
	}//end assertVerbOffered()

	/**
	 * Refuse an advice that carries no text.
	 *
	 * @param string               $verb   The verb.
	 * @param array<string, mixed> $action The action.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When an advice has neither advice nor comment text.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	private static function assertAdviceHasText(string $verb, array $action): void {
		if ($verb === ApprovalRouteFlowCompiler::OUTCOME_ADVISED
			&& trim((string)($action['advice'] ?? '')) === ''
			&& trim((string)($action['comment'] ?? '')) === ''
		) {
			throw new RuntimeException('An advice needs its text.');
		}
	}//end assertAdviceHasText()

	/**
	 * Hand a step's task to the delegate who signs under a mandate (REQ-PRR-002).
	 *
	 * Accepted only when `onBehalfOf` names exactly the person the step waits
	 * on and a mandate is presented; a mandate this register holds must be
	 * effective, within its window and name this delegate, while a reference it
	 * does not hold is carried verbatim as an external mandate. The task then
	 * waits on the delegate and keeps naming the person as `onBehalfOf`.
	 *
	 * @param array<string, mixed> $step       The open step.
	 * @param string               $actor      The delegate.
	 * @param string               $onBehalfOf The person the delegate signs for.
	 * @param string               $mandate    The mandate reference.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the delegate may not sign for that person.
	 */
	private function handToMandatedDelegate(array $step, string $actor, string $onBehalfOf, string $mandate): void {
		$assignee = (string)($step['assignedPerson'] ?? '');
		if ($this->mandates === null || $onBehalfOf === '' || $mandate === '' || $onBehalfOf !== $assignee) {
			throw new RuntimeException('Signing for somebody else needs a mandate and must name the person this step waits on.');
		}

		$this->mandates->assertMayActUnder(mandate: $mandate, actor: $actor);
		$this->gateway?->delegateTask(task: (string)$step['task'], delegate: $actor, mandate: $mandate, assignee: $assignee);
	}//end handToMandatedDelegate()

	/**
	 * Whether a step names this person: its assignee or one of its candidate users.
	 *
	 * @param array<string, mixed> $step  The open step.
	 * @param string               $actor The acting user id.
	 *
	 * @return bool True when the step names them.
	 */
	private static function names(array $step, string $actor): bool {
		if ($actor === '') {
			return false;
		}

		return (string)($step['assignedPerson'] ?? '') === $actor
			|| in_array($actor, (array)($step['candidates'] ?? []), true);
	}//end names()

	/**
	 * The open steps of the subject's approval runs.
	 *
	 * @param string $subject The subject's uuid.
	 *
	 * @return list<array<string, mixed>> The open steps.
	 */
	private function openRunStepsOf(string $subject): array {
		if ($subject === '') {
			return [];
		}

		return array_values(
			array_filter(
				$this->engine->runStepsFor(subject: $subject),
				static fn (array $step): bool => ($step['status'] ?? '') === 'active'
			)
		);
	}//end openRunStepsOf()

	/**
	 * The outcome of the subject's newest run: '' while a step is open, else its latest decided step's.
	 *
	 * @param list<array<string, mixed>> $steps The subject's run steps, oldest run first.
	 *
	 * @return string The outcome.
	 */
	private function runOutcomeOf(array $steps): string {
		$newest  = (string)($steps[(count($steps) - 1)]['run'] ?? '');
		$outcome = '';
		$last    = '';
		foreach ($steps as $step) {
			if (($step['run'] ?? '') !== $newest) {
				continue;
			}

			$status = (string)($step['status'] ?? '');
			if ($status === 'active') {
				return '';
			}

			if ($status !== 'cancelled' && (string)($step['decidedAt'] ?? '') >= $last) {
				$outcome = $status;
				$last    = (string)($step['decidedAt'] ?? '');
			}
		}

		return $outcome;
	}//end runOutcomeOf()

	/**
	 * Build the template object to store.
	 *
	 * @param string $sourceApp App id of the producer.
	 * @param string $externalReference The producer's own reference.
	 * @param array<string, mixed> $template The commanded template fields.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @throws RuntimeException When the template is unusable.
	 */
	private function buildTemplate(string $sourceApp, string $externalReference, array $template): array {
		$name = trim((string)($template['name'] ?? ''));
		if ($name === '') {
			throw new RuntimeException('An approval-route command needs a name');
		}

		$steps = ($template['steps'] ?? []);
		if (is_array($steps) === false || $steps === []) {
			// A route with no steps is a route nothing can travel, and
			// instantiate() would refuse it later with a message about a route
			// the producer no longer has in hand. Refuse it here instead.
			throw new RuntimeException('An approval route declares no steps, so there is nothing to travel');
		}

		$payload = [
			'name' => $name,
			'steps' => array_values($steps),
			'active' => (bool)($template['active'] ?? true),
			'isDefault' => (bool)($template['isDefault'] ?? false),
			'sourceApp' => $sourceApp,
			'externalReference' => $externalReference,
		];

		foreach (['subjectType', 'description'] as $key) {
			$value = trim((string)($template[$key] ?? ''));
			if ($value !== '') {
				$payload[$key] = $value;
			}
		}

		return $payload;

	}//end buildTemplate()

	/**
	 * Resolve an existing route by its provenance pair.
	 *
	 * @param string $sourceApp App id of the producer.
	 * @param string $externalReference The producer's own reference.
	 *
	 * @return array<string, mixed>|null The row, or null when none matches.
	 */
	private function findRoute(string $sourceApp, string $externalReference): ?array {
		$rows = $this->store->findAll(
			schema: self::SCHEMA_ROUTE,
			filters: [
				'sourceApp' => $sourceApp,
				'externalReference' => $externalReference,
			],
		);

		// Re-checked in PHP rather than trusted. A filter key the store does not
		// recognise is dropped rather than refused, and a dropped filter returns
		// EVERY route — which would make this match the first unrelated one and
		// overwrite somebody else's sign-off template.
		foreach ($rows as $row) {
			$matchesApp = ((string)($row['sourceApp'] ?? '') === $sourceApp);
			$matchesRef = ((string)($row['externalReference'] ?? '') === $externalReference);
			if ($matchesApp === true && $matchesRef === true) {
				return $row;
			}
		}

		return null;

	}//end findRoute()

	/**
	 * Read an object's id out of either shape OpenRegister returns.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null The id, or null when absent.
	 */
	private function idOf(array $row): ?string {
		$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
		if ($id === '') {
			return null;
		}

		return $id;

	}//end idOf()

}//end class
