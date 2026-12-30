<?php

/**
 * Decidiq Decision Lifecycle Service
 *
 * Orchestrates guarded decision lifecycle transitions: validates the action
 * against DecisionTransitionGuard's transition map and per-domain policy,
 * enforces chair-only transitions (fail closed) and the quorum gate before
 * `voting`, persists the new lifecycle via OpenRegister, and appends a
 * hash-chained `decision-transition` audit entry.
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
 * @spec openspec/specs/decision-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\DecisionLifecycleServiceInterface;
use OCA\Decidiq\Kernel\Contracts\DecisionTransitionGuardInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Service for guarded decision lifecycle state transitions.
 *
 * Decision CRUD stays on OpenRegister's object API (ADR-022); this service
 * owns only the state machine, which needs server-side validation that
 * cannot be expressed as a plain data write.
 *
 * ## Access control design (OWASP A01 / ADR-005)
 *
 * Per-object authorization is OpenRegister ObjectService RBAC — find()
 * returns null/throws for objects the caller may not read, saveObject()
 * throws without write access — the approved pattern documented on
 * MeetingController (chairs and clerks are NOT Nextcloud admins). The
 * chair-only gate layers role semantics on top and FAILS CLOSED when no
 * chair can be resolved.
 *
 * @spec openspec/specs/decision-management/spec.md
 *
 * @psalm-api Reached through DecisionLifecycleServiceInterface, so psalm sees no caller of its public methods.
 */
class DecisionLifecycleService implements DecisionLifecycleServiceInterface {
	/**
	 * Resolves the decision, its linked meeting, domain, governance body and chair.
	 *
	 * @var DecisionContextResolver
	 */
	private readonly DecisionContextResolver $contextResolver;

	/**
	 * Materializes the memberships and position holds an enacted appointment creates.
	 *
	 * @var AppointmentMemberships
	 */
	private readonly AppointmentMemberships $appointments;

	/**
	 * Saves the decision and runs its outcome effects (resolution record, conclusion event).
	 *
	 * @var DecisionOutcomeEffects
	 */
	private readonly DecisionOutcomeEffects $effects;

	/**
	 * Constructor for DecisionLifecycleService.
	 *
	 * @param LoggerInterface $logger The logger
	 * @param DecisionTransitionGuardInterface $transitionGuard Pure transition map + per-domain policy guard
	 * @param AuditLogService $auditLogService Hash-chained append-only audit log
	 * @param ProcessTemplateService $templateService Resolves a body's process-template policy override (process-configuration)
	 * @param DecisionIntegrationService $integrationService Builds the cross-app outcome envelope for concluded delegated decisions
	 * @param IEventDispatcher $eventDispatcher Dispatches the DecisionConcludedEvent cross-app contract
	 * @param ObjectServiceInterface $objectService OpenRegister ObjectService contract (ADR-022/ADR-083)
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly DecisionTransitionGuardInterface $transitionGuard,
		private readonly AuditLogService $auditLogService,
		private readonly ProcessTemplateService $templateService,
		DecisionIntegrationService $integrationService,
		IEventDispatcher $eventDispatcher,
		private readonly ObjectServiceInterface $objectService,
	) {
		$this->contextResolver = new DecisionContextResolver(logger: $logger);
		$this->effects         = new DecisionOutcomeEffects(
			objectService: $objectService,
			integrationService: $integrationService,
			eventDispatcher: $eventDispatcher,
			logger: $logger,
			contextResolver: $this->contextResolver
		);
		$this->appointments = new AppointmentMemberships(
			objectService: $objectService,
			logger: $logger,
			contextResolver: $this->contextResolver
		);

	}//end __construct()

	/**
	 * Return the current lifecycle state and the allowed next transitions
	 * for a decision (consumed by the detail-view Lifecycle tab).
	 *
	 * Object-level read ACL: ObjectService::find() resolves the session user
	 * and returns null when the caller lacks read access — indistinguishable
	 * from a missing object, so UUID probing is not possible.
	 *
	 * @param string $decisionId UUID of the decision
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return array{success: bool, lifecycle: ?string, domain: ?string, actions: array<int, array<string, mixed>>,
	 *     withdrawable: bool, states: string[], message: string}
	 */
	#[Override]
	public function getAvailableTransitions(string $decisionId): array {
		try {
			$decision = $this->contextResolver->loadDecision(objectService: $this->objectService, decisionId: $decisionId);
			if ($decision === null) {
				return self::noTransitions(message: "Decision '$decisionId' not found.");
			}

			return $this->transitionsOf(decision: $decision);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: failed to resolve available decision transitions',
				['id' => $decisionId, 'exception' => $e->getMessage()]
			);
			return self::noTransitions(message: 'Failed to resolve available transitions.');
		}//end try

	}//end getAvailableTransitions()

	/**
	 * The lifecycle state of a loaded decision and its allowed next transitions.
	 *
	 * @param array<string, mixed> $decision The decision
	 *
	 * @return array{success: bool, lifecycle: ?string, domain: ?string, actions: array<int, array<string, mixed>>,
	 *     withdrawable: bool, states: string[], message: string}
	 */
	private function transitionsOf(array $decision): array {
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

	}//end transitionsOf()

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
			'policyOverride' => $this->resolvePolicyOverride(decision: $decision, meeting: $meeting),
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
	private static function noTransitions(string $message): array {
		return [
			'success' => false,
			'lifecycle' => null,
			'domain' => null,
			'actions' => [],
			'withdrawable' => false,
			'states' => DecisionTransitionGuardInterface::STATES,
			'message' => $message,
		];
	}//end noTransitions()

	/**
	 * Apply a lifecycle transition to a decision.
	 *
	 * Pipeline: OR find (per-object read ACL / 404) → transition-map
	 * validation → domain policy → chair-only gate (fail closed) → quorum
	 * gate before `voting` → outcome gate before `enact` → saveObject
	 * (per-object write ACL; sets enactedAt on enact) → hash-chained
	 * audit append.
	 *
	 * @param string $decisionId UUID of the decision to transition
	 * @param string $action Transition action: propose|deliberate|openVoting|decide|enact|archive
	 * @param string|null $currentUserId Nextcloud UID of the requesting user (chair gate + audit actor)
	 * @param string $comment Optional transition comment recorded in the audit entry
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return array{success: bool, decision: array|null, message: string}
	 */
	#[Override]
	public function transition(string $decisionId, string $action, ?string $currentUserId = null, string $comment = ''): array {
		$transition = $this->transitionGuard->resolveTransition(action: $action);
		if ($transition === null) {
			return [
				'success' => false,
				'decision' => null,
				'message' => 'Unknown action. Valid actions: ' . implode(', ', $this->transitionGuard->getKnownActions()) . '.',
			];
		}

		try {
			return $this->attemptTransition(
				decisionId: $decisionId,
				job: ['transition' => $transition, 'action' => $action, 'currentUserId' => $currentUserId, 'comment' => $comment]
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: decision lifecycle transition failed',
				['id' => $decisionId, 'action' => $action, 'exception' => $e->getMessage()]
			);
			return [
				'success' => false,
				'decision' => null,
				'message' => 'Transition failed. See server log for details.',
			];
		}//end try

	}//end transition()

	/**
	 * Load the decision, run every guard and, when none rejects, apply the transition.
	 *
	 * Exceptions propagate to transition(), which answers them.
	 *
	 * @param string               $decisionId The decision.
	 * @param array<string, mixed> $job        transition (resolved), action, currentUserId and comment.
	 *
	 * @return array{success: bool, decision: array<string, mixed>|null, message: string}
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 */
	private function attemptTransition(string $decisionId, array $job): array {
		$decision = $this->contextResolver->loadDecision(objectService: $this->objectService, decisionId: $decisionId);
		if ($decision === null) {
			return $this->refused(message: "Decision '$decisionId' not found.");
		}

		$transition = $job['transition'];
		$run = (new DecisionTransitionRun(decisionId: $decisionId, action: $job['action'], currentUserId: $job['currentUserId'], comment: $job['comment']))
			->entering(transition: $transition, currentLifecycle: (string)($decision['lifecycle'] ?? 'draft'));

		// Every guard (transition map, domain policy, chair-only fail-closed,
		// quorum before `voting`, outcome before `enact`) reports through one
		// rejection message; null means the transition may proceed.
		$rejection = $this->resolveRejection(run: $run, decision: $decision);
		if ($rejection !== null) {
			return $this->refused(message: $rejection);
		}

		return $this->commitTransition(run: $run, decision: $decision, target: $transition['to']);
	}//end attemptTransition()

	/**
	 * Write the transition onto the decision and run its after-effects.
	 *
	 * @param DecisionTransitionRun $run      The permitted transition.
	 * @param array<string, mixed>  $decision The decision as loaded.
	 * @param string                $target   The lifecycle state entered.
	 *
	 * @return array{success: bool, decision: array<string, mixed>|null, message: string}
	 */
	private function commitTransition(DecisionTransitionRun $run, array $decision, string $target): array {
		$decisionId = $run->decisionId;
		$changed    = array_merge($decision, $this->transitionPatch(target: $target));

		// Object-level write ACL: saveObject() throws when the session user lacks
		// write access on this specific object (caught in transition(), generic error).
		$updated = $this->effects->saveDecision(object: $changed, decisionId: $decisionId);
		if ($updated === null) {
			return $this->refused(message: "Decision '$decisionId' not found.");
		}

		$this->applyPostTransitionEffects(run: $run, decision: $changed);

		return [
			'success' => true,
			'decision' => $updated->jsonSerialize(),
			'message' => "Decision transitioned to '$target'.",
		];
	}//end commitTransition()

	/**
	 * The answer for a transition that did not happen.
	 *
	 * @param string $message Why the transition was refused.
	 *
	 * @return array{success: bool, decision: array<string, mixed>|null, message: string}
	 */
	private function refused(string $message): array {
		return [
			'success' => false,
			'decision' => null,
			'message' => $message,
		];
	}//end refused()

	/**
	 * The fields a transition into a lifecycle state writes onto the decision.
	 *
	 * @param string $target The lifecycle state entered.
	 *
	 * @return array<string, string>
	 */
	private function transitionPatch(string $target): array {
		$patch = ['lifecycle' => $target];
		if ($target === 'enacted') {
			$patch['enactedAt'] = date(DATE_ATOM);
		}

		return $patch;
	}//end transitionPatch()

	/**
	 * Resolve why a requested transition must be refused, or null when it may proceed.
	 *
	 * Evaluated in the documented order: transition-map from-state, per-domain
	 * policy, chair-only authorization (fail closed), then the state-entry
	 * gates (quorum before `voting`, outcome before `enact`).
	 *
	 * @param DecisionTransitionRun $run      The transition: action, user and states
	 * @param array<string, mixed>  $decision Decision object array
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string|null Rejection message, or null when the transition is permitted
	 */
	private function resolveRejection(DecisionTransitionRun $run, array $decision): ?string {
		if ($run->startsFromAllowedState() === false) {
			return $this->wrongStateRejection(run: $run);
		}

		$run = $this->inContext(run: $run, decision: $decision);

		return ($this->resolveDomainRejection(run: $run, decision: $decision)
			?? $this->resolveChairRejection(run: $run)
			?? $this->resolveStateGateRejection(decision: $decision, run: $run));

	}//end resolveRejection()

	/**
	 * The refusal for an action the decision's current state does not allow.
	 *
	 * @param DecisionTransitionRun $run The transition.
	 *
	 * @return string
	 */
	private function wrongStateRejection(DecisionTransitionRun $run): string {
		$currentLifecycle = $run->currentLifecycle();
		$allowed          = $this->transitionGuard->getAvailableActions(currentLifecycle: $currentLifecycle);
		return "Cannot '{$run->action}' a decision in '$currentLifecycle' state. "
			. 'Allowed transitions from this state: ' . implode(', ', $allowed) . '.';
	}//end wrongStateRejection()

	/**
	 * The run with its linked meeting, governance domain and process-template policy.
	 *
	 * A body's assigned process template drives the guard policy when present;
	 * null falls back to the hardcoded domain policy.
	 *
	 * @param DecisionTransitionRun $run      The transition.
	 * @param array<string, mixed>  $decision Decision object array
	 *
	 * @return DecisionTransitionRun
	 */
	private function inContext(DecisionTransitionRun $run, array $decision): DecisionTransitionRun {
		$meeting = $this->contextResolver->resolveLinkedMeeting(objectService: $this->objectService, decision: $decision);
		return $run->within(
			meeting: $meeting,
			domain: $this->contextResolver->resolveDomain(objectService: $this->objectService, decision: $decision, meeting: $meeting),
			policyOverride: $this->resolvePolicyOverride(decision: $decision, meeting: $meeting)
		);
	}//end inContext()

	/**
	 * Domain-level transition validation (default-deny for unknown domains).
	 *
	 * @param DecisionTransitionRun $run      The transition, already in its context.
	 * @param array<string, mixed>  $decision Decision object array
	 *
	 * @return string|null Refusal message, or null when the domain allows it
	 */
	private function resolveDomainRejection(DecisionTransitionRun $run, array $decision): ?string {
		if ($this->domainAllows(run: $run) === true) {
			return null;
		}

		return $this->contextResolver->domainRefusal(
			action: $run->action,
			domain: $run->domain(),
			decision: $decision,
			meeting: $run->meeting()
		);
	}//end resolveDomainRejection()

	/**
	 * Whether the governance domain's policy allows the transition.
	 *
	 * @param DecisionTransitionRun $run The transition, already in its context.
	 *
	 * @return bool
	 */
	private function domainAllows(DecisionTransitionRun $run): bool {
		return $this->transitionGuard->isTransitionAllowed(
			domain: $run->domain(),
			fromState: $run->currentLifecycle(),
			toState: $run->newState(),
			policyOverride: $run->policyOverride()
		);
	}//end domainAllows()

	/**
	 * Enforce the chair-only gate for a decision entering a lifecycle state
	 * outside the transition map (DecisionWithdrawFlow's `→ withdrawn` edge).
	 *
	 * Resolves the linked meeting, the governance domain and the body's
	 * process-template policy exactly as transition() does, then applies the
	 * same fail-closed chair gate, so the withdraw flow never duplicates it.
	 *
	 * @param array<string, mixed> $decision Decision object array
	 * @param string $currentLifecycle The decision's current lifecycle state
	 * @param string $newState The lifecycle state being entered
	 * @param string|null $currentUserId Nextcloud UID of the requesting user
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string|null Rejection message, or null when the caller is authorized
	 */
	public function resolveChairRejectionForDecision(
		array $decision,
		string $currentLifecycle,
		string $newState,
		?string $currentUserId,
	): ?string {
		$meeting = $this->contextResolver->resolveLinkedMeeting(objectService: $this->objectService, decision: $decision);
		$run = (new DecisionTransitionRun(
			decisionId: (string)($decision['id'] ?? ($decision['uuid'] ?? '')),
			action: 'withdraw',
			currentUserId: $currentUserId,
			comment: ''
		))->entering(
			transition: ['from' => [$currentLifecycle], 'to' => $newState],
			currentLifecycle: $currentLifecycle
		)->within(
			meeting: $meeting,
			domain: $this->contextResolver->resolveDomain(
				objectService: $this->objectService,
				decision: $decision,
				meeting: $meeting
			),
			policyOverride: $this->resolvePolicyOverride(decision: $decision, meeting: $meeting)
		);

		return $this->resolveChairRejection(run: $run);

	}//end resolveChairRejectionForDecision()

	/**
	 * Enforce chair-only transitions (OWASP A01:2021 — broken access control).
	 *
	 * FAILS CLOSED: a chair-only transition with no resolvable chair is
	 * rejected, never skipped.
	 *
	 * @param DecisionTransitionRun $run The transition: requesting user, states, meeting, domain and policy override
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string|null Rejection message, or null when the caller is authorized
	 */
	private function resolveChairRejection(DecisionTransitionRun $run): ?string {
		$requiresChair = $this->transitionGuard->requiresChairAuthorization(
			domain: $run->domain(),
			from: $run->currentLifecycle(),
			to: $run->newState(),
			policyOverride: $run->policyOverride()
		);
		if ($requiresChair !== true) {
			return null;
		}

		$chairNcUserId = $this->contextResolver->resolveChairUserId(
			objectService: $this->objectService,
			meeting: $run->meeting()
		);
		if ($chairNcUserId === null || $run->currentUserId !== $chairNcUserId) {
			return 'Only the meeting chair may perform this transition.';
		}

		return null;
	}//end resolveChairRejection()

	/**
	 * Enforce the gates guarding entry into a specific lifecycle state:
	 * quorum before `voting`, the adopted-outcome gate before `enacted`, and
	 * — for `decisionType=appointment` decisions entering `enacted` — the
	 * posts/candidates pairing gate (design.md D1, appointment-decision-type-
	 * membership): zero or exactly one `targetPosts` entry is never
	 * ambiguous, but more than one entry MUST match `candidates`' length
	 * exactly (paired by array index) or AppointmentMemberships::materialize()
	 * would have to guess the pairing — rejected here, fail closed, before
	 * the lifecycle write happens. Non-appointment decisions never carry
	 * `targetPosts`, so this branch never fires for them.
	 *
	 * @param array<string, mixed>  $decision Decision object array
	 * @param DecisionTransitionRun $run      The transition: the state being entered, meeting, domain and policy override
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 * @spec openspec/specs/decision-management/spec.md#requirement-the-enact-transition-rejects-an-unpairable-candidatesposts-mismatch
	 *
	 * @return string|null Rejection message, or null when the state may be entered
	 */
	private function resolveStateGateRejection(array $decision, DecisionTransitionRun $run): ?string {
		$newState = $run->newState();
		if ($newState === 'voting') {
			return $this->resolveQuorumRejection(run: $run);
		}

		if ($newState === 'enacted') {
			$rejection = $this->resolveEnactRejection(decision: $decision);
			if ($rejection !== null) {
				return $rejection;
			}
		}

		return $this->resolveTerminalCompletenessRejection(decision: $decision, newState: $newState);
	}//end resolveStateGateRejection()

	/**
	 * The enact gates: the adopted outcome, then the appointment posts/candidates pairing.
	 *
	 * @param array<string, mixed> $decision Decision object array
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 * @spec openspec/changes/archive/2026-08-19-appointment-decision-type-membership/specs/decision-management/spec.md#requirement-the-enact-transition-rejects-an-unpairable-candidatesposts-mismatch
	 *
	 * @return string|null Rejection message, or null when the decision may be enacted
	 */
	private function resolveEnactRejection(array $decision): ?string {
		// Outcome gate: only adopted decisions may be enacted.
		if ($this->transitionGuard->isEnactAllowed(decision: $decision) === false) {
			return "Only decisions with outcome 'adopted' may be enacted.";
		}

		return $this->resolvePostPairingRejection(decision: $decision);
	}//end resolveEnactRejection()

	/**
	 * Appointment posts/candidates pairing gate (design.md D1).
	 *
	 * Zero or exactly one `targetPosts` entry is never ambiguous (every
	 * candidate gets no post, or the same single post); more than one entry
	 * MUST match `candidates`' length exactly, paired by array index, or
	 * AppointmentMemberships::materialize() would have to guess. Non-appointment
	 * decisions never carry `targetPosts`, so this never fires for them.
	 *
	 * @param array<string, mixed> $decision Decision object array
	 *
	 * @spec openspec/changes/archive/2026-08-19-appointment-decision-type-membership/specs/decision-management/spec.md#requirement-the-enact-transition-rejects-an-unpairable-candidatesposts-mismatch
	 *
	 * @return string|null Rejection message, or null when the posts can be paired
	 */
	private function resolvePostPairingRejection(array $decision): ?string {
		$targetPosts = (array)($decision['targetPosts'] ?? []);
		if (($decision['decisionType'] ?? '') !== 'appointment' || count($targetPosts) <= 1) {
			return null;
		}

		$candidateCount = count((array)($decision['candidates'] ?? []));
		if (count($targetPosts) === $candidateCount) {
			return null;
		}

		return "Cannot enact: 'targetPosts' has " . count($targetPosts) . ' entries but '
			. "'candidates' has " . $candidateCount . ' — provide zero, one, or exactly '
			. 'one target post per candidate.';
	}//end resolvePostPairingRejection()

	/**
	 * Terminal-state completeness: a decided/enacted/archived decision needs its result.
	 *
	 * This gate is the reason `outcome` and `decisionDate` could safely leave
	 * the schema's unconditional `required[]`: an in-flight motion
	 * (draft/proposed/deliberating/voting) legitimately has neither and a
	 * `withdrawn` decision never acquires them, but a decision that reaches
	 * `decided`/`enacted`/`archived` without them is a real defect — and
	 * dropping the requirement outright would have made that undetectable.
	 *
	 * It is enforced HERE, at the transition boundary, rather than as a
	 * JSON-Schema `if`/`then` on the schema, because OpenRegister cannot
	 * enforce a conditional `required`: Schema::getSchemaObject() rebuilds the
	 * validated schema from a fixed key list, so the block is discarded before
	 * the validator ever runs (measured — see the register's
	 * `x-decidesk-terminal-completeness` note).
	 *
	 * @param array<string, mixed> $decision Decision object array
	 * @param string               $newState The state being entered
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string|null Rejection message, or null when the state may be entered
	 */
	private function resolveTerminalCompletenessRejection(array $decision, string $newState): ?string {
		if ($this->transitionGuard->isTerminalOutcomeState(lifecycle: $newState) === false) {
			return null;
		}

		$missing = $this->transitionGuard->getMissingTerminalFields(decision: $decision);
		if ($missing === []) {
			return null;
		}

		return "A decision cannot enter '$newState' without a recorded result. "
			. 'Missing or invalid: ' . implode(', ', $missing) . '.';
	}//end resolveTerminalCompletenessRejection()

	/**
	 * Enforce the quorum gate before entering `voting` (OWASP A01:2021).
	 *
	 * Applies when the domain enforces quorum AND a meeting is linked;
	 * standalone decisions (written-resolution path, BW 2:40) carry quorum on
	 * their voting round instead.
	 *
	 * @param DecisionTransitionRun $run The transition: meeting, domain and policy override
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return string|null Rejection message, or null when voting may open
	 */
	private function resolveQuorumRejection(DecisionTransitionRun $run): ?string {
		$meeting = $run->meeting();
		if ($meeting === null) {
			return null;
		}

		$quorumRequired = $this->transitionGuard->isQuorumRequired(
			domain: $run->domain(),
			policyOverride: $run->policyOverride()
		);
		if ($quorumRequired !== true) {
			return null;
		}

		if ($this->transitionGuard->isVotingOpenAllowed(meeting: $meeting) === false) {
			return 'Quorum is not met for the linked meeting. Cannot open voting.';
		}

		return null;
	}//end resolveQuorumRejection()

	/**
	 * Run every side effect that follows a persisted lifecycle transition:
	 * the generated resolution record (on enact), the hash-chained audit
	 * append, the info log line and the cross-app conclusion event.
	 *
	 * All of them are fail-soft — the lifecycle write already persisted, so a
	 * failure here is logged loudly and never rolls the transition back.
	 *
	 * Public so DecisionWithdrawFlow shares the same audit append and
	 * conclusion event instead of duplicating them.
	 *
	 * @param DecisionTransitionRun $run      The applied transition: decision, action, user (audit actor), comment and states
	 * @param array<string, mixed>  $decision Decision object array (post-transition)
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function applyPostTransitionEffects(DecisionTransitionRun $run, array $decision): void {
		$decisionId = $run->decisionId;
		$newState   = $run->newState();

		if ($newState === 'enacted') {
			$this->applyEnactEffects(decision: $decision, decisionId: $decisionId);
		}

		$this->appendTransitionAudit(run: $run);

		$this->logger->info(
			'Decidiq: decision lifecycle transitioned',
			['id' => $decisionId, 'action' => $run->action, 'from' => $run->currentLifecycle(), 'to' => $newState]
		);

		// Cross-app event contract (decidesk-decision-events): when a
		// delegated decision (one carrying provenance) reaches a terminal
		// outcome, emit DecisionConcludedEvent so the originating consumer
		// app can perform its own downstream side effects. Internal
		// (no-provenance) decisions emit nothing. Fail-soft — never roll back.
		$this->effects->emitConclusionIfDelegated(run: $run, decision: $decision);

	}//end applyPostTransitionEffects()

	/**
	 * What enacting a decision sets in motion: its resolution record and, for an adopted appointment, its memberships.
	 *
	 * The lifecycle write persisted already, so a resolution failure is logged
	 * loudly but does not roll the transition back.
	 *
	 * @param array<string, mixed> $decision   The decision as transitioned.
	 * @param string               $decisionId The decision UUID.
	 *
	 * @return void
	 */
	private function applyEnactEffects(array $decision, string $decisionId): void {
		// Enacting generates the formal resolution record (resolution-minutes spec).
		$this->effects->generateResolutionRecord(decision: $decision, decisionId: $decisionId);

		// Appointment adoption materializes Membership records
		// (decision-management, appointment-decision-type-membership): the
		// enact-time pairing gate already guarantees an unambiguous
		// targetPosts/candidates pairing, so this never has to guess.
		if ((string)($decision['decisionType'] ?? '') === 'appointment'
			&& (string)($decision['outcome'] ?? '') === 'adopted'
		) {
			$this->appointments->materialize(decision: $decision, decisionId: $decisionId);
		}
	}//end applyEnactEffects()

	/**
	 * Append the hash-chained immutable audit entry for the transition (WBTR).
	 *
	 * The transition itself persisted (and OR's own object audit trail recorded
	 * the change); a chain failure is surfaced loudly, never rolled back.
	 *
	 * @param DecisionTransitionRun $run The transition.
	 *
	 * @return void
	 */
	private function appendTransitionAudit(DecisionTransitionRun $run): void {
		$audit = $this->auditLogService->append(
			actor: ($run->currentUserId ?? 'system'),
			action: 'decision-transition',
			objectUids: [$run->decisionId],
			payload: $this->auditPayload(run: $run)
		);
		if ($audit['success'] === false) {
			$this->logger->error(
				'Decidiq: decision transition persisted but audit chain append failed',
				['id' => $run->decisionId, 'action' => $run->action, 'message' => $audit['message']]
			);
		}
	}//end appendTransitionAudit()

	/**
	 * The audit entry's payload: what was asked, from where, to where, and why.
	 *
	 * @param DecisionTransitionRun $run The transition.
	 *
	 * @return array<string, string>
	 */
	private function auditPayload(DecisionTransitionRun $run): array {
		return [
			'transition' => $run->action,
			'from' => $run->currentLifecycle(),
			'to' => $run->newState(),
			'comment' => $run->comment,
		];
	}//end auditPayload()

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
	private function resolvePolicyOverride(array $decision, ?array $meeting): ?array {
		$bodyId = $this->contextResolver->resolveGovernanceBodyId(decision: $decision, meeting: $meeting);
		if ($bodyId === null) {
			return null;
		}

		return $this->templateService->resolvePolicyForBody(governanceBodyId: $bodyId);
	}//end resolvePolicyOverride()
}//end class
