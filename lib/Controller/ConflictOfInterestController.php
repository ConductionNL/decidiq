<?php

/**
 * Decidiq Conflict-of-Interest Controller
 *
 * REST endpoints for conflict-of-interest declarations.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-4.3
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\ConflictOfInterestServiceInterface;
use OCA\Decidiq\Service\ConflictDeclaration;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * REST controller for the ConflictOfInterest entity.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-4.3
 */
class ConflictOfInterestController extends Controller {
	use GovernanceControllerTrait;

	/**
	 * Constructor for ConflictOfInterestController.
	 *
	 * @param IRequest $request The HTTP request
	 * @param ConflictOfInterestServiceInterface $conflictService The conflict service
	 * @param IUserSession $userSession The user session
	 * @param IGroupManager $groupManager Group manager (for admin bypass on the authorization guard)
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 */
	public function __construct(
		IRequest $request,
		private readonly ConflictOfInterestServiceInterface $conflictService,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * A refusal in the reader's language.
	 *
	 * @param string $text The English source.
	 *
	 * @return string The translated text, or the source without a translator.
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);
	}//end translate()

	/**
	 * Resolve the caller's UID for the authorization guard: null when the
	 * caller is a Nextcloud admin (admin bypass, mirroring
	 * `ProxyVoteController::resolveCallerUid()`'s convention), the UID
	 * otherwise.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/conflict-of-interest-authorization/spec.md#requirement-req-coi-101-only-the-declaring-member-or-an-authorized-official-may-record-a-declaration
	 */
	private function resolveCallerUid(): ?string {
		return (new GuardCaller(userSession: $this->userSession, groupManager: $this->groupManager))->uid();
	}//end resolveCallerUid()

	/**
	 * Map a service result to a JSONResponse, promoting authorization
	 * failures (service message prefixed `Forbidden:`) to `403 Forbidden`
	 * with a static message instead of the generic `422` that
	 * `respondFromResult()` would otherwise return (mirrors
	 * `ProxyVoteController::respondFromAuthorizedResult()`).
	 *
	 * @param array<string, mixed> $result The service result
	 * @param string $payloadKey Key of the success-side payload
	 * @param int $successCode HTTP code to return on success
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/conflict-of-interest-authorization/spec.md#requirement-req-coi-101-only-the-declaring-member-or-an-authorized-official-may-record-a-declaration
	 */
	private function respondFromAuthorizedResult(array $result, string $payloadKey, int $successCode = Http::STATUS_OK): JSONResponse {
		return (new ForbiddenResult(result: $result, l10n: $this->l10n))->response()
			?? $this->respondFromResult(result: $result, payloadKey: $payloadKey, successCode: $successCode);
	}//end respondFromAuthorizedResult()

	/**
	 * Record a new conflict-of-interest declaration.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-4.3
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/proposal.md#in-scope
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-001-declare-a-conflict-of-interest-from-the-page
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function declare(): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		$agendaItemId = (string)$this->request->getParam('agendaItemId', '');
		$membershipId = $this->requestedOrOwnMembershipId(agendaItemId: $agendaItemId);
		$error = $this->declarationTargetError(membershipId: $membershipId, agendaItemId: $agendaItemId);
		if ($error !== null) {
			return $error;
		}

		$declaration = $this->requestedDeclaration(membershipId: $membershipId, agendaItemId: $agendaItemId);
		$result = $this->conflictService->declare($declaration, $this->resolveCallerUid());

		return $this->respondFromAuthorizedResult(result: $result, payloadKey: 'declaration', successCode: Http::STATUS_CREATED);

	}//end declare()

	/**
	 * The Membership a declaration is for: the one in the request, or, when a
	 * member declares from a page without one, the caller's own (bod-10). An
	 * empty string when neither is known.
	 *
	 * @param string $agendaItemId The agenda item from the request
	 *
	 * @return string The Membership id, or ''.
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-001-declare-a-conflict-of-interest-from-the-page
	 */
	private function requestedOrOwnMembershipId(string $agendaItemId): string {
		$membershipId = (string)$this->request->getParam('membershipId', '');
		if ($membershipId !== '' || $agendaItemId === '') {
			return $membershipId;
		}

		return (string)$this->conflictService->membershipForUser((string)$this->userSession->getUser()?->getUID());
	}//end requestedOrOwnMembershipId()

	/**
	 * The 422 for a declaration without a target, or null when it has both.
	 * With an agenda item but no Membership, the caller's own lookup found
	 * none: they are not a member of any governance body.
	 *
	 * @param string $membershipId The resolved Membership id
	 * @param string $agendaItemId The agenda item from the request
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-001-declare-a-conflict-of-interest-from-the-page
	 */
	private function declarationTargetError(string $membershipId, string $agendaItemId): ?JSONResponse {
		if ($membershipId !== '' && $agendaItemId !== '') {
			return null;
		}

		if ($agendaItemId !== '') {
			return new JSONResponse(
				['message' => $this->translate(text: 'You are not a member of a governance body, so there is no declaration to record.')],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return new JSONResponse(
			['message' => "Missing required parameter 'membershipId' or 'agendaItemId'."],
			Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end declarationTargetError()

	/**
	 * The declaration the request describes, with its severity and initial action.
	 *
	 * @param string $membershipId The resolved Membership id
	 * @param string $agendaItemId The agenda item
	 *
	 * @return ConflictDeclaration The assessed declaration.
	 *
	 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-001-declare-a-conflict-of-interest-from-the-page
	 */
	private function requestedDeclaration(string $membershipId, string $agendaItemId): ConflictDeclaration {
		$declaration = new ConflictDeclaration(
			membershipId: $membershipId,
			agendaItemId: $agendaItemId,
			type: (string)$this->request->getParam('declarationType', 'none'),
			description: (string)$this->request->getParam('description', '')
		);

		return $declaration->assessed(
			severity: (string)$this->request->getParam('severity', 'material'),
			initialAction: $this->requestedInitialAction()
		);
	}//end requestedDeclaration()

	/**
	 * The declaration's initial action: recused from the vote when the request asks for it.
	 *
	 * @return string
	 */
	private function requestedInitialAction(): string {
		if (filter_var($this->request->getParam('recuseFromVote', false), FILTER_VALIDATE_BOOLEAN) === true) {
			return 'recused-from-vote';
		}

		return 'no-action-needed';
	}//end requestedInitialAction()

	/**
	 * List active conflicts for a member's Membership (optionally narrowed
	 * to one agenda item).
	 *
	 * @param string $id UUID of the Membership (was Participant)
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-4.3
	 * @spec openspec/changes/archive/2026-08-19-model-debt-cleanup-code/proposal.md#in-scope
	 * @spec openspec/specs/conflict-of-interest-authorization/spec.md#requirement-req-coi-102-only-the-member-or-an-authorized-official-may-read-a-members-conflict-declarations
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function forMember(string $id): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		$agendaItemId = (string)$this->request->getParam('agendaItemId', '');
		if ($agendaItemId === '') {
			return new JSONResponse(['message' => "Missing required parameter 'agendaItemId'."], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$callerUid = $this->resolveCallerUid();
		if ($callerUid !== null
			&& $this->conflictService->isAuthorizedForMember(membershipId: $id, agendaItemId: $agendaItemId, callerUid: $callerUid) === false
		) {
			return new JSONResponse(['message' => $this->translate(text: 'Forbidden.')], Http::STATUS_FORBIDDEN);
		}

		try {
			$conflict = $this->conflictService->getActiveConflicts($id, $agendaItemId);
		} catch (RuntimeException $e) {
			return new JSONResponse(
				['message' => $this->translate(text: 'The declarations could not be read. Try again in a moment.')],
				Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return new JSONResponse(['conflict' => $conflict]);
	}//end forMember()

	/**
	 * Update the action-taken on an existing declaration.
	 *
	 * @param string $id UUID of the declaration
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-4.3
	 * @spec openspec/specs/conflict-of-interest-authorization/spec.md#requirement-req-coi-103-only-a-chair-or-secretary-may-record-the-action-taken
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function recordAction(string $id): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		$action = (string)$this->request->getParam('actionTaken', '');
		if ($action === '') {
			return new JSONResponse(['message' => "Missing required parameter 'actionTaken'."], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$callerUid = $this->resolveCallerUid();

		return $this->respondFromAuthorizedResult(
			result: $this->conflictService->recordAction($id, $action, $callerUid),
			payloadKey: 'declaration'
		);

	}//end recordAction()
}//end class
