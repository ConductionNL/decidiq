<?php

/**
 * Decidiq Motion Controller
 *
 * Thin REST controller for motion lifecycle, co-signature, and budget impact endpoints.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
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

namespace OCA\Decidiq\Controller;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\MotionServiceInterface;
use OCA\Decidiq\Kernel\Contracts\MotionStagesInterface;
use OCA\Decidiq\Kernel\Contracts\ParticipantResolverInterface;
use OCA\Decidiq\Service\MotionForwardingRoles;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * Thin controller for motion lifecycle and co-signature API endpoints.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.2
 */
class MotionController extends Controller {
	use HttpStatuses;

	/**
	 * Who may act per guard: the participant roles, then the 403 messages for
	 * the per-meeting denial and for the global fallback.
	 *
	 * @var array<string, array{0: list<string>, 1: string, 2: string}>
	 */
	private const ROLE_GUARDS = [
		'chairOrSecretary' => [['chair', 'secretary'], 'Chair or secretary role required for this meeting', 'Chair or secretary role required'],
		'chair'            => [['chair'], 'Chair role required for this meeting', 'Chair role required'],
	];

	/**
	 * Constructor for MotionController.
	 *
	 * @param IRequest $request The request object
	 * @param MotionServiceInterface $motionService The motion service
	 * @param IUserSession $userSession The user session
	 * @param IGroupManager $groupManager The group manager
	 * @param IAppConfig $appConfig The app config
	 * @param ParticipantResolverInterface $participantResolver Per-meeting participant/role resolver
	 * @param MotionStagesInterface $motionStages The stage steps a caller may take
	 * @param IL10N $l10n Translates the refusals
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.2
	 */
	public function __construct(
		IRequest $request,
		private readonly MotionServiceInterface $motionService,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IAppConfig $appConfig,
		private readonly ParticipantResolverInterface $participantResolver,
		private readonly MotionStagesInterface $motionStages,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * A relayed refusal in the reader's language.
	 *
	 * @param string $text The English source the service threw.
	 *
	 * @return string The translated text; a sentence without a catalogue entry stays as it is.
	 */
	private function translate(string $text): string {
		return $this->l10n->t($text);
	}//end translate()

	/**
	 * Require the current user to hold the guard's role on THIS motion's meeting.
	 *
	 * When $motionId is provided, resolves the linked meeting and checks via
	 * ParticipantResolver::hasRole() that the caller holds one of the guard's
	 * Participant roles in that specific meeting's governance body, preventing
	 * cross-body privilege escalation in multi-council deployments. Setting the
	 * amendment voting order is the chair's prerogative (motion-amendment spec),
	 * so for the `chair` guard the secretary does not suffice.
	 *
	 * Falls back to the global chair_group / admin check only when the meeting
	 * cannot be resolved (or no motion id was given). Fail closed: any failure
	 * yields a 401/403.
	 *
	 * @param string      $guard    `chairOrSecretary` or `chair` (a key of ROLE_GUARDS).
	 * @param string|null $motionId UUID of the motion to scope the role check (optional)
	 *
	 * @return JSONResponse|null A 403/401 response on failure, null when authorized
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	private function requireRole(string $guard, ?string $motionId = null): ?JSONResponse {
		[$roles, $scopedMessage, $globalMessage] = self::ROLE_GUARDS[$guard];

		return $this->requireMeetingRole(motionId: $motionId, roles: $roles, scopedMessage: $scopedMessage, globalMessage: $globalMessage);
	}//end requireRole()

	/**
	 * Shared per-meeting role guard behind requireRole().
	 *
	 * Resolves the meeting linked to the motion and verifies the caller holds
	 * one of $roles in that meeting's governance body, preventing cross-body
	 * privilege escalation. When no meeting can be resolved (or no motion id was
	 * supplied) it falls back to the global chair_group / system-admin check.
	 * Fail closed: any failure yields a 401/403.
	 *
	 * @param string|null $motionId UUID of the motion to scope the check (optional)
	 * @param array<string> $roles Participant roles that satisfy the guard
	 * @param string $scopedMessage 403 message for the per-meeting denial
	 * @param string $globalMessage 403 message for the global-fallback denial
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return JSONResponse|null A 401/403 response on failure, null when authorized
	 */
	private function requireMeetingRole(?string $motionId, array $roles, string $scopedMessage, string $globalMessage): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		$uid = $user->getUID();
		$meetingId = $this->meetingOf(motionId: $motionId);

		// Per-meeting role check when the motion resolves to a meeting.
		if ($meetingId !== null) {
			return $this->scopedRoleRefusal(meetingId: $meetingId, uid: $uid, roles: $roles, message: $scopedMessage);
		}

		// Fallback: global chair_group or system-admin check (no meeting context available).
		if ($this->hasGlobalChairAuthority(uid: $uid) === false) {
			return new JSONResponse(['message' => $globalMessage], self::STATUS_FORBIDDEN);
		}

		return null;
	}//end requireMeetingRole()

	/**
	 * The meeting a motion belongs to, or null when it has none or no id is given.
	 *
	 * @param string|null $motionId The motion's id.
	 *
	 * @return string|null The meeting id, or null.
	 */
	private function meetingOf(?string $motionId): ?string {
		if ($motionId === null) {
			return null;
		}

		return $this->motionService->resolveMeetingId(motionId: $motionId);

	}//end meetingOf()

	/**
	 * Refuse a user who holds none of the roles on the meeting; null when they do.
	 *
	 * @param string        $meetingId The meeting's id.
	 * @param string        $uid       The user's Nextcloud UID.
	 * @param array<string> $roles     The roles that may act.
	 * @param string        $message   The refusal message.
	 *
	 * @return JSONResponse|null The refusal, or null when authorised.
	 */
	private function scopedRoleRefusal(string $meetingId, string $uid, array $roles, string $message): ?JSONResponse {
		$authorized = $this->participantResolver->hasRole(meetingId: $meetingId, nextcloudUid: $uid, roles: $roles);
		if ($authorized === true) {
			return null;
		}

		return new JSONResponse(['message' => $message], self::STATUS_FORBIDDEN);

	}//end scopedRoleRefusal()

	/**
	 * Global chair authority: chair_group membership, or system admin when unset.
	 *
	 * @param string $uid The Nextcloud UID to evaluate
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return bool True when the user holds global chair authority
	 */
	private function hasGlobalChairAuthority(string $uid): bool {
		$chairGroup = $this->appConfig->getValueString(AppIdentity::APP_ID, 'chair_group', '');
		if ($chairGroup === '') {
			return $this->groupManager->isAdmin($uid);
		}

		return $this->groupManager->isInGroup($uid, $chairGroup);
	}//end hasGlobalChairAuthority()

	/**
	 * Read the optional `outcome` request parameter.
	 *
	 * ADR-005 split the vote result off the lifecycle axis, so the transition
	 * endpoints take it as a separate field. Absent and empty are both mapped
	 * to null so that `outcome: ""` cannot reach the service as a present-but-
	 * blank value — MotionService validates it against the closed vocabulary
	 * and would reject the blank string with a message about a bad outcome when
	 * the caller in fact supplied none.
	 *
	 * @param array<string, mixed> $params The request parameters
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return string|null The requested outcome, or null when not supplied
	 */
	private function readOutcome(array $params): ?string {
		$outcome = ($params['outcome'] ?? null);
		if (is_string($outcome) === false || trim($outcome) === '') {
			return null;
		}

		return trim($outcome);
	}//end readOutcome()

	/**
	 * Transition the lifecycle state of a Motion.
	 *
	 * POST /api/motions/{id}/transition
	 * Body: { "newState": "deliberating" }
	 * Body: { "newState": "decided", "outcome": "adopted" }
	 *
	 * ADR-005: `newState` is a `Decision.lifecycle` value
	 * (draft|proposed|deliberating|voting|decided|enacted|archived|withdrawn).
	 * The vote result travels in `outcome` (`adopted`|`rejected`), which is a
	 * separate axis and is required only when entering a terminal state.
	 *
	 * Access control: the chair or secretary of the motion's meeting takes
	 * any step; the member who submitted the motion may withdraw it (mot-08).
	 *
	 * @param string $id The motion UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.2
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function transition(string $id): JSONResponse {
		$params = $this->request->getParams();
		$newState = ($params['newState'] ?? '');
		$guard = $this->requireRole(guard: 'chairOrSecretary', motionId: $id);
		if ($guard !== null && $this->isOwnWithdrawal(motionId: $id, newState: $newState) === false) {
			return $guard;
		}

		$outcome = $this->readOutcome(params: $params);

		// The step is authorised above: the chair or secretary of the motion's
		// meeting, or its submitter withdrawing it. Those people hold no
		// OpenRegister update right on Decision, so the save runs as the
		// `system` actor (no RBAC), as opening and closing a voting round does;
		// under RBAC every Start the debate answered 500. OpenRegister's audit
		// trail still records the signed-in user.
		try {
			$this->motionService->transitionLifecycle(
				objectId: $id,
				objectType: 'motion',
				newState: $newState,
				actorId: 'system',
				outcome: $outcome
			);
			return new JSONResponse(['success' => true, 'newState' => $newState, 'outcome' => $outcome]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_NOT_FOUND);
		}

	}//end transition()

	/**
	 * Whether this is the submitter withdrawing her own motion, the one step
	 * a member who does not chair the meeting may take (mot-08).
	 *
	 * @param string $motionId The motion UUID
	 * @param mixed  $newState The requested stage
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/motion-status-management/spec.md#requirement-req-mst-001-move-a-motion-through-its-stages-on-its-page
	 */
	private function isOwnWithdrawal(string $motionId, mixed $newState): bool {
		$uid = ($this->userSession->getUser()?->getUID() ?? '');
		if ($newState !== 'withdrawn' || $uid === '') {
			return false;
		}

		return $this->motionStages->mayWithdraw(motionId: $motionId, uid: $uid);
	}//end isOwnWithdrawal()

	/**
	 * Tell the caller the motion's stage and the steps they may take.
	 *
	 * GET /api/motions/{id}/transitions
	 *
	 * Access control: the motion is read through ObjectService (OpenRegister
	 * RBAC), so a caller who cannot read it gets 404. The chair or secretary
	 * of its meeting is offered every step the motion lifecycle allows; the
	 * member who submitted it is offered Withdraw; anyone else no step. The
	 * same rule guards transition().
	 *
	 * @param string $id The motion UUID
	 *
	 * @return JSONResponse 200 with { lifecycle, outcome, actions }; 401 when anonymous; 404 when the motion cannot be read
	 *
	 * @spec openspec/specs/motion-status-management/spec.md#requirement-req-mst-001-move-a-motion-through-its-stages-on-its-page
	 */
	#[NoAdminRequired]
	public function transitions(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		$answer = $this->motionStages->forCaller(motionId: $id, uid: $user->getUID());
		if ($answer === null) {
			return new JSONResponse(['message' => $this->l10n->t('Motion not found.')], self::STATUS_NOT_FOUND);
		}

		return new JSONResponse($answer);
	}//end transitions()

	/**
	 * Request co-signature from one or more participants for a Motion.
	 *
	 * POST /api/motions/{id}/co-sign-request
	 * Body: { "participantIds": ["uid1", "uid2"] }
	 *
	 * @param string $id The motion UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.2
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function coSignRequest(string $id): JSONResponse {
		$guard = $this->requireRole(guard: 'chairOrSecretary', motionId: $id);
		if ($guard !== null) {
			return $guard;
		}

		$params = $this->request->getParams();
		$participantIds = ($params['participantIds'] ?? []);

		if (empty($participantIds) === true) {
			return new JSONResponse(['message' => 'participantIds is required'], self::STATUS_BAD_REQUEST);
		}

		try {
			$this->motionService->requestCoSignature(motionId: $id, participantIds: $participantIds);
			return new JSONResponse(['success' => true]);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_NOT_FOUND);
		}

	}//end coSignRequest()

	/**
	 * Confirm co-signature on a Motion.
	 *
	 * POST /api/motions/{id}/co-sign-confirm
	 * Body: { "displayName": "A. de Vries" }
	 *
	 * @param string $id The motion UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.2
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function coSignConfirm(string $id): JSONResponse {
		// Always derive identity from the authenticated session — never trust client-supplied displayName.
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], self::STATUS_UNAUTHORIZED);
		}

		$uid = $user->getUID();
		$displayName = $user->getDisplayName();

		if (trim($displayName) === '') {
			return new JSONResponse(['message' => 'displayName is required'], self::STATUS_BAD_REQUEST);
		}

		// Verify that this user was explicitly invited to co-sign (OWASP A01 — Broken Access Control).
		if ($this->motionService->isPendingCoSigner(motionId: $id, nextcloudUid: $uid) === false) {
			return new JSONResponse(['message' => $this->l10n->t('You were not invited to co-sign this motion.')], self::STATUS_FORBIDDEN);
		}

		try {
			$this->motionService->addCoSigner(motionId: $id, coSignerName: $displayName);
			return new JSONResponse(['success' => true]);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_NOT_FOUND);
		}

	}//end coSignConfirm()

	/**
	 * Store budget impact details on a Motion.
	 *
	 * POST /api/motions/{id}/budget-impact
	 * Body: { "budgetLine": "string", "amountDelta": float, "rationale": "string" }
	 *
	 * @param string $id The motion UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.2
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function budgetImpact(string $id): JSONResponse {
		$guard = $this->requireRole(guard: 'chairOrSecretary', motionId: $id);
		if ($guard !== null) {
			return $guard;
		}

		$params = $this->request->getParams();
		$budgetLine = ($params['budgetLine'] ?? '');
		$amountDelta = (float)($params['amountDelta'] ?? 0.0);
		$rationale = ($params['rationale'] ?? '');

		try {
			$this->motionService->saveBudgetImpact(
				motionId: $id,
				budgetLine: $budgetLine,
				amountDelta: $amountDelta,
				rationale: $rationale
			);
			return new JSONResponse(['success' => true]);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_NOT_FOUND);
		}

	}//end budgetImpact()

	/**
	 * Transition the lifecycle state of an Amendment.
	 *
	 * POST /api/amendments/{id}/transition
	 * Body: { "newState": "deliberating" }
	 * Body: { "newState": "decided", "outcome": "adopted" }
	 *
	 * ADR-005: see transition() — `newState` is a lifecycle value, the vote
	 * result travels separately in `outcome`.
	 *
	 * @param string $id The amendment UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.2
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function amendmentTransition(string $id): JSONResponse {
		$guard = $this->requireRole(guard: 'chairOrSecretary');
		if ($guard !== null) {
			return $guard;
		}

		$params = $this->request->getParams();
		$newState = ($params['newState'] ?? '');
		$outcome = $this->readOutcome(params: $params);
		$actorId = ($this->userSession->getUser()?->getUID() ?? '');

		try {
			$this->motionService->transitionLifecycle(
				objectId: $id,
				objectType: 'amendment',
				newState: $newState,
				actorId: $actorId,
				outcome: $outcome
			);
			return new JSONResponse(['success' => true, 'newState' => $newState, 'outcome' => $outcome]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_NOT_FOUND);
		}

	}//end amendmentTransition()

	/**
	 * Forward a motion to a target governance body.
	 *
	 * POST /api/motions/{id}/forward
	 * Body: { "targetBodyId": "...", "justification": "..." }
	 *
	 * @param string $id The motion UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
	 *
	 * @return JSONResponse 201 with the forwarded motion; 400, 401 or 403 otherwise
	 */
	#[NoAdminRequired]
	public function forward(string $id): JSONResponse {
		$guard = $this->requireForwardingRole(motionId: $id);
		if ($guard !== null) {
			return $guard;
		}

		$params = $this->request->getParams();
		$targetBodyId = ($params['targetBodyId'] ?? '');
		$justification = ($params['justification'] ?? '');
		$actorId = ($this->userSession->getUser()?->getUID() ?? '');

		if ($targetBodyId === '' || $justification === '' || $actorId === '') {
			return new JSONResponse(['message' => 'targetBodyId, justification, and authentication required'], self::STATUS_BAD_REQUEST);
		}

		try {
			$forwardedMotion = $this->motionService->forwardMotion(
				motionId: $id,
				targetBodyId: $targetBodyId,
				actorId: $actorId,
				justification: $justification,
			);
			return new JSONResponse($forwardedMotion, self::STATUS_CREATED);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		}

	}//end forward()

	/**
	 * The motion page's forwarding panel: may the caller forward this motion,
	 * where did it go, where did it come from, and which bodies can it go to.
	 *
	 * GET /api/motions/{id}/forwarding
	 *
	 * @param string $id The motion UUID
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
	 *
	 * @return JSONResponse 200 with canForward, forwardedTo, forwardedFrom and targets; 401 or 404 otherwise
	 */
	#[NoAdminRequired]
	public function forwarding(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		try {
			$overview = $this->motionService->forwardingOverview(motionId: $id);
		} catch (RuntimeException) {
			return new JSONResponse(['message' => $this->l10n->t('Motion not found.')], self::STATUS_NOT_FOUND);
		}

		$canForward = ($this->requireForwardingRole(motionId: $id) === null);
		$targets    = [];
		if ($canForward === true) {
			$targets = ($overview['targets'] ?? []);
		}

		return new JSONResponse(
			[
				'canForward'    => $canForward,
				'forwardedTo'   => ($overview['forwardedTo'] ?? []),
				'forwardedFrom' => ($overview['forwardedFrom'] ?? null),
				'targets'       => $targets,
			]
		);

	}//end forwarding()

	/**
	 * Refuse a caller whose role in the motion's governance body is not one the
	 * "Doorzending" setting (`motion_forwarding_roles`) allows; null when it is.
	 *
	 * The role is read in the body of the motion's own meeting. A motion with no
	 * meeting falls back to the global chair authority, as every motion guard
	 * does. A setting that grants nobody refuses everyone (fail closed).
	 *
	 * @param string $motionId The motion's id.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
	 *
	 * @return JSONResponse|null A 401/403 response on failure, null when authorised.
	 */
	private function requireForwardingRole(string $motionId): ?JSONResponse {
		$roles = MotionForwardingRoles::parse(
			raw: $this->appConfig->getValueString(AppIdentity::APP_ID, MotionForwardingRoles::CONFIG_KEY, '')
		);
		if ($roles === [] && $this->userSession->getUser() !== null) {
			return new JSONResponse(['message' => 'Access denied'], self::STATUS_FORBIDDEN);
		}

		return $this->requireMeetingRole(motionId: $motionId, roles: $roles, scopedMessage: 'Access denied', globalMessage: 'Access denied');

	}//end requireForwardingRole()

	/**
	 * Set the amendment voting order on a motion (chair only).
	 *
	 * POST /api/motions/{id}/amendment-order
	 * Body: { "orderedAmendmentIds": ["uuid-first-voted", "uuid-second", ...] }
	 *
	 * Persists votingOrder 1..N on the motion's amendments in the supplied
	 * order (motion-amendment spec — the chair sets the order, most
	 * far-reaching first; VotingService enforces it when rounds are opened).
	 * Guard: per-meeting CHAIR role, fail closed.
	 *
	 * @param string $id The motion UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function amendmentOrder(string $id): JSONResponse {
		$guard = $this->requireRole(guard: 'chair', motionId: $id);
		if ($guard !== null) {
			return $guard;
		}

		$params = $this->request->getParams();
		$orderedAmendmentIds = ($params['orderedAmendmentIds'] ?? []);

		if (is_array($orderedAmendmentIds) === false || $orderedAmendmentIds === []) {
			return new JSONResponse(['message' => 'orderedAmendmentIds (non-empty array) is required'], self::STATUS_BAD_REQUEST);
		}

		$orderedAmendmentIds = array_values(array_map('strval', $orderedAmendmentIds));
		$actorId = ($this->userSession->getUser()?->getUID() ?? '');

		try {
			$updated = $this->motionService->setAmendmentVotingOrder(
				motionId: $id,
				orderedAmendmentIds: $orderedAmendmentIds,
				actorId: $actorId
			);
			return new JSONResponse(['success' => true, 'amendments' => $updated]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_NOT_FOUND);
		}

	}//end amendmentOrder()
}//end class
