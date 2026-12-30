<?php

/**
 * Decidiq Decision Outcome Effects
 *
 * Saves a transitioned decision and runs what follows from its new state for
 * DecisionLifecycleService: the resolution record of an enacted decision and
 * the DecisionConcludedEvent of a delegated one.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decidesk-decision-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Event\DecisionConcludedEvent;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The save and the outcome effects of a decision transition.
 *
 * @spec openspec/specs/decidesk-decision-events/spec.md
 *
 * @psalm-api Built by DecisionLifecycleService, which the container builds and psalm cannot see.
 */
class DecisionOutcomeEffects {

	/**
	 * Terminal-outcome lifecycle states that conclude a delegated decision.
	 *
	 * `withdrawn` is not a state in the transition guard graph (which ends at
	 * `archived`) but IS a recognised `lifecycle` value getOutcomeEnvelope()
	 * maps to `status=withdrawn`; it is included so a withdrawal reaching
	 * transition() still notifies the consumer.
	 *
	 * @var list<string>
	 */
	private const TERMINAL_OUTCOME_STATES = ['decided', 'enacted', 'withdrawn'];

	/**
	 * Materializes the memberships and position holds an enacted appointment creates.
	 *
	 * @var AppointmentMemberships
	 */
	private readonly AppointmentMemberships $appointments;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface     $objectService      Saves the decision and the resolution record
	 * @param DecisionIntegrationService $integrationService Builds the outcome envelope of a delegated decision
	 * @param IEventDispatcher           $eventDispatcher    Dispatches the DecisionConcludedEvent
	 * @param LoggerInterface            $logger             Logs a failed effect
	 * @param DecisionContextResolver    $contextResolver    Reads a decision's meeting reference
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly DecisionIntegrationService $integrationService,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
		private readonly DecisionContextResolver $contextResolver,
	) {
		$this->appointments = new AppointmentMemberships(
			objectService: $objectService,
			logger: $logger,
			contextResolver: $contextResolver
		);
	}//end __construct()

	/**
	 * Materialize the Membership records of an adopted appointment decision.
	 *
	 * The enact-time pairing gate already guarantees an unambiguous
	 * targetPosts/candidates pairing, so this never has to guess. Any other
	 * decision is left alone.
	 *
	 * @param array<string, mixed> $decision   The decision as enacted.
	 * @param string               $decisionId The decision UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 */
	public function materializeAppointment(array $decision, string $decisionId): void {
		if ((string)($decision['decisionType'] ?? '') === 'appointment'
			&& (string)($decision['outcome'] ?? '') === 'adopted'
		) {
			$this->appointments->materialize(decision: $decision, decisionId: $decisionId);
		}
	}//end materializeAppointment()

	/**
	 * Save the transitioned decision; null when it disappeared during the write.
	 *
	 * Object-level write ACL: saveObject() throws when the session user lacks
	 * write access on this specific object.
	 *
	 * @param array<string, mixed> $object     The decision with its patch.
	 * @param string               $decisionId The decision.
	 *
	 * @return object|null The saved entity, or null when it no longer exists.
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 */
	public function saveDecision(array $object, string $decisionId): ?object {
		try {
			return $this->objectService->saveObject(
				object: $object,
				options: (new RegisterOptions())->save(schema: 'decision', uuid: $decisionId)
			);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end saveDecision()

	/**
	 * Emit a DecisionConcludedEvent when a delegated decision concludes.
	 *
	 * Only fires for a decision that carries provenance (`sourceApp` set) and
	 * whose new lifecycle state is terminal for outcome purposes
	 * (decided/enacted/withdrawn). The outcome envelope is built by
	 * DecisionIntegrationService::getOutcomeEnvelope() (status derived, signing
	 * resolved — no duplication). Fail-soft: any error is logged and the
	 * already-persisted transition is never rolled back.
	 *
	 * @param DecisionTransitionRun $run      The transition (decision id and its new state)
	 * @param array<string, mixed>  $decision Decision object array (post-transition)
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function emitConclusionIfDelegated(DecisionTransitionRun $run, array $decision): void {
		$sourceApp = (string)($decision['sourceApp'] ?? '');
		if ($sourceApp === '' || in_array($run->newState(), self::TERMINAL_OUTCOME_STATES, true) === false) {
			// Not terminal, or an internal decision (no consumer is waiting): emit nothing.
			return;
		}

		try {
			$this->dispatchConclusion(run: $run, decision: $decision);
		} catch (Throwable $e) {
			// The transition has already persisted; a dispatch failure must not
			// roll it back (matches generateResolutionRecord's fail-loud contract).
			$this->logger->error(
				'Decidiq: decision concluded but DecisionConcludedEvent dispatch failed',
				['id' => $run->decisionId, 'exception' => $e->getMessage()]
			);
		}

	}//end emitConclusionIfDelegated()

	/**
	 * Build the conclusion event from the outcome envelope and dispatch it.
	 *
	 * @param DecisionTransitionRun $run      The transition
	 * @param array<string, mixed>  $decision Decision object array (post-transition)
	 *
	 * @return void
	 */
	private function dispatchConclusion(DecisionTransitionRun $run, array $decision): void {
		$envelope = $this->integrationService->getOutcomeEnvelope($run->decisionId);
		if ($envelope === null) {
			return;
		}

		$sourceApp = (string)$decision['sourceApp'];
		$this->eventDispatcher->dispatchTyped($this->conclusionEvent(envelope: $envelope, decision: $decision));

		$this->logger->info(
			'Decidiq: dispatched DecisionConcludedEvent',
			['id' => $run->decisionId, 'sourceApp' => $sourceApp, 'state' => $run->newState()]
		);

	}//end dispatchConclusion()

	/**
	 * The conclusion event for a delegated decision's outcome envelope.
	 *
	 * @param array<string, mixed> $envelope Outcome envelope from getOutcomeEnvelope()
	 * @param array<string, mixed> $decision Decision object array (post-transition)
	 *
	 * @return DecisionConcludedEvent
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The event's named constructor is the one place an envelope maps onto it
	 */
	private function conclusionEvent(array $envelope, array $decision): DecisionConcludedEvent {
		return DecisionConcludedEvent::fromEnvelope(
			envelope: $envelope,
			outcome: (string)($decision['outcome'] ?? ''),
			sourceApp: (string)$decision['sourceApp'],
			correlationId: (string)($decision['externalReference'] ?? ''),
		);

	}//end conclusionEvent()

	/**
	 * Generate the formal resolution record for an enacted decision
	 * (per the decision-management enact scenario / resolution-minutes spec).
	 *
	 * The resolution captures the enacted decision: adopted status, the
	 * decision text as full text, legal basis, adoption and effective dates,
	 * and the meeting link when present.
	 *
	 * @param array<string, mixed> $decision Decision object array (post-transition)
	 * @param string $decisionId UUID of the enacted decision
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return void
	 */
	public function generateResolutionRecord(array $decision, string $decisionId): void {
		try {
			$meetingId = $this->contextResolver->resolveRelationId(
				value: $this->contextResolver->readMeetingReference(decision: $decision)
			);

			$resolution = [
				'title' => (string)($decision['title'] ?? ''),
				'fullText' => (string)($decision['text'] ?? ''),
				'legalBasis' => (string)($decision['legalBasis'] ?? ''),
				'status' => 'adopted',
				'adoptionDate' => (string)($decision['decisionDate'] ?? ''),
				'effectiveDate' => (string)($decision['enactedAt'] ?? ''),
				'background' => 'Generated from enacted decision ' . $decisionId . '.',
			];
			if ($meetingId !== null) {
				$resolution['meeting'] = $meetingId;
			}

			$this->objectService->saveObject(
				object: $resolution,
				options: (new RegisterOptions())->save(schema: 'decision')
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: decision enacted but resolution record generation failed',
				['id' => $decisionId, 'exception' => $e->getMessage()]
			);
		}//end try

	}//end generateResolutionRecord()
}//end class
