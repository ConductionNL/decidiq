<?php

/**
 * Decidiq Motion Service
 *
 * Service for managing motion lifecycle, co-signatories, amendments, and budget impact.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\Contracts\MotionServiceInterface;
use OCA\Decidiq\Lifecycle\MotionLifecycleTransitioner;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IUserManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Stateless service handling motion lifecycle transitions, co-signatory management,
 * budget impact notes, amendment conflict detection, and amendment application.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1
 */
class MotionService implements MotionServiceInterface {

	/**
	 * The amendment side of a motion.
	 *
	 * @var MotionAmendmentService
	 */
	private readonly MotionAmendmentService $amendments;

	/**
	 * The forward-to-another-body path.
	 *
	 * @var MotionForwardingService
	 */
	private readonly MotionForwardingService $forwarding;

	/**
	 * Reads a motion's forwarding lineage.
	 *
	 * @var MotionForwardingLineage
	 */
	private readonly MotionForwardingLineage $lineage;

	/**
	 * The co-signing and budget-impact collaborator.
	 *
	 * @var MotionSubmissionService
	 */
	private readonly MotionSubmissionService $submission;

	/**
	 * Construct the MotionService.
	 *
	 * The amendment collaborator is built in the constructor body rather than
	 * injected, so the DI signature stays the four services below.
	 *
	 * @param ContainerInterface $container The DI container for lazy-loading OR services
	 * @param LoggerInterface $logger Logger interface
	 * @param IUserManager $userManager Nextcloud user manager for UID lookup
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		LoggerInterface $logger,
		IUserManager $userManager,
		ObjectServiceInterface $objectService,
	) {
		$this->amendments = new MotionAmendmentService(
			container: $container,
			logger: $logger,
			objectService: $objectService
		);
		$this->forwarding = new MotionForwardingService(
			container: $container,
			userManager: $userManager,
			objectService: $objectService
		);
		$this->lineage = new MotionForwardingLineage(container: $container, objectService: $objectService);
		$this->submission = new MotionSubmissionService(
			container: $container,
			logger: $logger,
			userManager: $userManager,
			objectService: $objectService
		);

	}//end __construct()

	/**
	 * Get the MotionLinkResolver from the container.
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return MotionLinkResolver
	 */
	private function getLinkResolver(): MotionLinkResolver {
		return $this->container->get(MotionLinkResolver::class);
	}//end getLinkResolver()

	/**
	 * Resolve the meeting UUID linked to a motion.
	 *
	 * Honours BOTH link shapes: the flat `meeting` property (what the UI and
	 * the Newman fixtures write) and the structured `relations` entry.
	 * Returns null when the motion, or any meeting link on it, cannot be
	 * resolved — callers treat that as "no meeting context".
	 *
	 * @param string $motionId The motion UUID
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The meeting UUID or null if not found
	 */
	#[Override]
	public function resolveMeetingId(string $motionId): ?string {
		return $this->getLinkResolver()->resolveMeetingId(motionId: $motionId);
	}//end resolveMeetingId()

	/**
	 * Transition a motion- or amendment-typed Decision to a new lifecycle state.
	 *
	 * Delegates to MotionLifecycleTransitioner, which owns the transition
	 * tables, the co-signer gate, the ADR-005 outcome axis and the
	 * terminal-completeness check. The seam stays here because every caller and
	 * every test addresses the state machine through MotionService; only the
	 * implementation moved.
	 *
	 * Controllers that expose this via HTTP must call their own
	 * requireChairOrSecretary() guard BEFORE invoking this method and pass the
	 * authenticated UID as actorId.
	 *
	 * ADR-005: `$outcome` carries the vote result — `adopted` or `rejected` —
	 * which is a value of `Decision.outcome`, NOT a lifecycle state. It is
	 * required when, and only when, the transition enters a terminal outcome
	 * state (`decided | enacted | archived`); passing it on an in-flight
	 * transition is a caller error and is refused, because an in-flight motion
	 * has no result yet and recording one would be a lie about what happened.
	 *
	 * @param string $objectId UUID of the motion- or amendment-typed Decision
	 * @param string $objectType ADR-005 decisionType discriminator: 'motion' or 'amendment'
	 * @param string $newState Target lifecycle state (Decision.lifecycle vocabulary)
	 * @param string $actorId Nextcloud user UID performing the transition, or 'system' for internal calls
	 * @param string|null $outcome Vote result ('adopted'|'rejected'), terminal states only
	 *
	 * @throws InvalidArgumentException When the transition, actor, co-signer count or outcome is refused
	 * @throws RuntimeException When the object cannot be found or saved
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return void
	 */
	#[Override]
	public function transitionLifecycle(
		string $objectId,
		string $objectType,
		string $newState,
		string $actorId,
		?string $outcome = null,
	): void {
		$this->container->get(MotionLifecycleTransitioner::class)->transition(
			objectId: $objectId,
			objectType: $objectType,
			newState: $newState,
			actorId: $actorId,
			outcome: $outcome,
		);

	}//end transitionLifecycle()


	/**
	 * Ask participants to co-sign a motion.
	 *
	 * @param string        $motionId       The motion UUID.
	 * @param array<string> $participantIds The participants to ask.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the motion is not found.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 */
	#[Override]
	public function requestCoSignature(string $motionId, array $participantIds): void {
		$this->submission->requestCoSignature(motionId: $motionId, participantIds: $participantIds);
	}//end requestCoSignature()



	/**
	 * Add a co-signer to a motion.
	 *
	 * @param string $motionId     The motion UUID.
	 * @param string $coSignerName The co-signer's name.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the motion is not found.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 */
	#[Override]
	public function addCoSigner(string $motionId, string $coSignerName): void {
		$this->submission->addCoSigner(motionId: $motionId, coSignerName: $coSignerName);
	}//end addCoSigner()


	/**
	 * Whether a user was asked to co-sign a motion.
	 *
	 * @param string $motionId     The motion UUID.
	 * @param string $nextcloudUid The user.
	 *
	 * @return bool
	 *
	 * @throws \RuntimeException When the motion is not found.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 */
	#[Override]
	public function isPendingCoSigner(string $motionId, string $nextcloudUid): bool {
		return $this->submission->isPendingCoSigner(motionId: $motionId, nextcloudUid: $nextcloudUid);
	}//end isPendingCoSigner()


	/**
	 * Save the budget impact of a motion.
	 *
	 * @param string $motionId    The motion UUID.
	 * @param string $budgetLine  The budget line.
	 * @param float  $amountDelta The change in amount.
	 * @param string $rationale   Why.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the motion is not found.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 */
	#[Override]
	public function saveBudgetImpact(string $motionId, string $budgetLine, float $amountDelta, string $rationale): void {
		$this->submission->saveBudgetImpact(motionId: $motionId, budgetLine: $budgetLine, amountDelta: $amountDelta, rationale: $rationale);
	}//end saveBudgetImpact()


	/**
	 * Resolve every Amendment that belongs to a Motion.
	 *
	 * Delegates to MotionAmendmentService, which honours BOTH link shapes (the
	 * flat `amends` property and a structured `relations` entry) and
	 * dedups by id.
	 *
	 * @param string $motionId UUID of the parent Motion
	 *
	 * @return array<int, array<string, mixed>> Serialized amendment objects
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	public function getAmendmentsForMotion(string $motionId): array {
		return $this->amendments->getAmendmentsForMotion(motionId: $motionId);
	}//end getAmendmentsForMotion()

	/**
	 * Stamp the parliamentary voting order on a motion's amendments.
	 *
	 * @param string $motionId UUID of the parent Motion
	 * @param array<string> $orderedAmendmentIds The amendment UUIDs in voting order
	 * @param string $actorId The Nextcloud user ID of the chair
	 *
	 * @return array<int, array<string, mixed>> The reordered amendments
	 *
	 * @throws InvalidArgumentException When an id does not belong to the motion
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	#[Override]
	public function setAmendmentVotingOrder(string $motionId, array $orderedAmendmentIds, string $actorId): array {
		return $this->amendments->setAmendmentVotingOrder(
			motionId: $motionId,
			orderedAmendmentIds: $orderedAmendmentIds,
			actorId: $actorId
		);

	}//end setAmendmentVotingOrder()

	/**
	 * Flag amendments that overlap with a newly submitted one.
	 *
	 * @param string $motionId UUID of the parent Motion
	 * @param string $newAmendmentId UUID of the newly submitted Amendment
	 *
	 * @return void
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	public function detectConflicts(string $motionId, string $newAmendmentId): void {
		$this->amendments->detectConflicts(motionId: $motionId, newAmendmentId: $newAmendmentId);

	}//end detectConflicts()

	/**
	 * Merge an adopted amendment into its parent motion's text.
	 *
	 * @param string $motionId UUID of the parent Motion
	 * @param string $amendmentId UUID of the adopted Amendment
	 *
	 * @return void
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	public function applyAmendment(string $motionId, string $amendmentId): void {
		$this->amendments->applyAmendment(motionId: $motionId, amendmentId: $amendmentId);

	}//end applyAmendment()

	/**
	 * Forward a motion to a target governance body with optional approval workflow.
	 *
	 * Checks the actor's role against the motion_forwarding_roles config. Creates a new
	 * Motion in the target body and stores a relation between the forwarded and source
	 * motions. If approval is required, the forwarded Motion is created with lifecycle
	 * 'proposed' (ADR-005 Decision vocabulary) and a notification is sent to the target chair.
	 *
	 * @param string $motionId The motion UUID to forward
	 * @param string $targetBodyId The target governance body UUID
	 * @param string $actorId The Nextcloud user ID of the person forwarding
	 * @param string $justification The reason for forwarding
	 *
	 * @return array<string,mixed> The created forwarded Motion object
	 *
	 * @throws RuntimeException When role is not authorized or motion is not found
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
	 */
	#[Override]
	public function forwardMotion(string $motionId, string $targetBodyId, string $actorId, string $justification): array {
		return $this->forwarding->forward(
			motionId: $motionId,
			targetBodyId: $targetBodyId,
			actorId: $actorId,
			justification: $justification
		);

	}//end forwardMotion()

	/**
	 * Where a motion was forwarded to and came from, and the bodies it can go to.
	 *
	 * @param string $motionId The motion's id.
	 *
	 * @return array<string, mixed> forwardedTo, forwardedFrom, bodyId and targets.
	 *
	 * @throws RuntimeException When the motion cannot be read by the caller.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
	 */
	#[Override]
	public function forwardingOverview(string $motionId): array {
		return $this->lineage->overview(motionId: $motionId);

	}//end forwardingOverview()
}//end class
