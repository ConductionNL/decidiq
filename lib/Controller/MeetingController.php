<?php

/**
 * Decidiq Meeting Controller
 *
 * Controller for meeting lifecycle transitions.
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
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management/tasks.md#task-2.1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\MeetingPackageServiceInterface;
use OCA\Decidiq\Kernel\Contracts\MeetingRoleGateInterface;
use OCA\Decidiq\Kernel\Contracts\MeetingSeriesServiceInterface;
use OCA\Decidiq\Kernel\Contracts\MeetingServiceInterface;
use OCA\Decidiq\Kernel\Contracts\ProofPackageServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * Controller for meeting lifecycle transitions.
 *
 * ## Access control design (OWASP A01 / ADR-005)
 *
 * Meeting CRUD (create/read/update/delete/list) is handled directly by the
 * frontend via OpenRegister's object API — this controller exposes only the
 * guarded lifecycle transition endpoint, which requires server-side domain
 * validation, quorum checks, and chair-only enforcement that cannot be
 * expressed as a simple data write.
 *
 * This controller uses OpenRegister ObjectService RBAC rather than
 * `IGroupManager::isAdmin()` for the following domain reason:
 *
 * In Dutch local government, the meeting chair and clerk are NOT Nextcloud
 * system administrators. `requireChairOrSecretary()` (which gates on
 * `IGroupManager::isAdmin()`) would incorrectly block all legitimate users.
 *
 * Access control is enforced at the OpenRegister layer:
 * - `ObjectService::find()` returns null if the caller lacks read permission → 422
 * - `ObjectService::saveObject()` throws if the caller lacks write permission → 422
 *
 * The meeting objects carry per-object ACLs in OpenRegister; only users with
 * clerk or chair permission on the specific meeting object can transition it.
 * This is the approved pattern per ADR-005 for resources governed by
 * OpenRegister's own RBAC instead of Nextcloud group membership.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management/tasks.md#task-2.1
 */
class MeetingController extends Controller {
	use GovernanceControllerTrait;

	/**
	 * Constructor for MeetingController.
	 *
	 * @param IRequest $request The HTTP request
	 * @param MeetingServiceInterface $meetingService The meeting service
	 * @param MeetingSeriesServiceInterface $meetingSeriesService Recurring-series generation service
	 * @param MeetingPackageServiceInterface $packageService Document package assembly service
	 * @param IUserSession $userSession The user session
	 * @param MeetingRoleGateInterface $roleGate Chair/secretary authorization (NC-admin fallback)
	 * @param ProofPackageServiceInterface $proofPackageService Notarial proof package assembly
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly MeetingServiceInterface $meetingService,
		private readonly MeetingSeriesServiceInterface $meetingSeriesService,
		private readonly MeetingPackageServiceInterface $packageService,
		private readonly IUserSession $userSession,
		private readonly MeetingRoleGateInterface $roleGate,
		private readonly ProofPackageServiceInterface $proofPackageService,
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
	 * Apply a lifecycle transition to a meeting.
	 *
	 * Access control: OpenRegister ObjectService RBAC (see class docblock).
	 * The caller must be authenticated; write-level access to the meeting object
	 * is enforced by ObjectService::saveObject() inside MeetingService::transition().
	 *
	 * Expects JSON body: { "action": "<schedule|open|pause|resume|adjourn|close>" }
	 *
	 * @param string $id UUID of the meeting
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management-core-t1/tasks.md#task-2.3
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-001-the-chair-moves-a-meeting-through-its-stages
	 *
	 * @return JSONResponse HTTP 200 with updated meeting on success; 403 for a caller who is not chair or secretary; 422 if transition is invalid
	 */
	#[NoAdminRequired]
	public function lifecycle(string $id): JSONResponse {
		// Require authentication — anonymous callers are rejected before service call.
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$action = $this->request->getParam('action', '');

		if (empty($action) === true) {
			return new JSONResponse(
				['message' => "Missing required parameter 'action'."],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		// Only the chair or secretary (or an NC admin) moves a meeting through its
		// stages: the stage buttons on the meeting page show for exactly them.
		$userId = $this->userSession->getUser()->getUID();
		if ($this->roleGate->isChairOrSecretary(meetingId: $id, userId: $userId) === false) {
			return new JSONResponse(
				['message' => $this->translate(text: 'Only the chair or secretary of the meeting may change its stage.')],
				Http::STATUS_FORBIDDEN
			);
		}

		$result = $this->meetingService->transition(meetingId: $id, action: $action, currentUserId: $userId);

		if ($result['success'] === false) {
			return $this->refused(result: $result);
		}

		return new JSONResponse($result);
	}//end lifecycle()

	/**
	 * Tell the caller the meeting's stage and the steps they may take.
	 *
	 * GET /api/meetings/{id}/transitions
	 *
	 * Access control: the meeting is read through ObjectService (OpenRegister
	 * RBAC), so a caller who cannot read it gets 404. Steps are offered only to
	 * the chair or secretary of the meeting or an NC admin, the same gate
	 * lifecycle() applies, and only the steps MeetingService would accept.
	 *
	 * @param string $id UUID of the meeting
	 *
	 * @return JSONResponse 200 with { lifecycle, actions }; 401 when anonymous; 404 when the meeting cannot be read
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-001-the-chair-moves-a-meeting-through-its-stages
	 */
	#[NoAdminRequired]
	public function transitions(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$userId = $user->getUID();
		$answer = $this->meetingService->availableActionsFor(meetingId: $id, userId: $userId);
		if ($answer === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Meeting not found.')], Http::STATUS_NOT_FOUND);
		}

		if ($this->roleGate->isChairOrSecretary(meetingId: $id, userId: $userId) === false) {
			$answer['actions'] = [];
		}

		return new JSONResponse($answer);

	}//end transitions()

	/**
	 * Generate the notarial proof package for a meeting.
	 *
	 * POST /api/meetings/{id}/proof-package
	 *
	 * Assembles the decision evidence (convocation record, quorum snapshot,
	 * votes tally, adopted decision texts) into a hash-sealed JSON + markdown
	 * package stored in the meeting's Files folder.
	 *
	 * Access control: chair or secretary of the meeting (via
	 * ParticipantResolver), with NC-admin fallback. Fails CLOSED — when the
	 * roles cannot be resolved the request is denied.
	 *
	 * Returns 200 with { files, sha256, generatedAt } on success.
	 * Returns 401 when not authenticated.
	 * Returns 403 when the caller lacks the chair/secretary role.
	 * Returns 404 when the meeting is not found.
	 * Returns 503 when OpenRegister or the Files backend is unavailable.
	 *
	 * @param string $id UUID of the meeting
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	#[NoAdminRequired]
	public function proofPackage(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$userId = $user->getUID();

		if ($this->roleGate->isChairOrSecretary(meetingId: $id, userId: $userId) === false) {
			return new JSONResponse(
				['message' => 'Forbidden: chair or secretary role required to generate a proof package.'],
				Http::STATUS_FORBIDDEN
			);
		}

		try {
			$result = $this->proofPackageService->assemble(
				meetingId: $id,
				generatedBy: $user->getDisplayName(),
			);
			return new JSONResponse($result);
		} catch (MissingObjectException $e) {
			return new JSONResponse(
				['message' => $e->getMessage()],
				Http::STATUS_NOT_FOUND
			);
		} catch (RuntimeException $e) {
			return new JSONResponse(
				['message' => $e->getMessage()],
				Http::STATUS_SERVICE_UNAVAILABLE
			);
		}//end try

	}//end proofPackage()

	/**
	 * Generate a recurring meeting series from a recurrence pattern.
	 *
	 * Access control: OpenRegister ObjectService RBAC (see class docblock).
	 * The caller must be authenticated; read access to the template meeting is
	 * enforced by ObjectService::find() inside MeetingSeriesService (null →
	 * "Meeting not found" → 422), and instance creation goes through
	 * ObjectService::saveObject() which enforces write access.
	 *
	 * Expects JSON body: { "pattern": { "frequency": "daily|weekly|monthly",
	 * "interval": 1, "until": "YYYY-MM-DD", "exceptions": ["YYYY-MM-DD"] } }
	 *
	 * @param string $id UUID of the template meeting
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/meeting-management/spec.md
	 *
	 * @return JSONResponse HTTP 200 with the series + created instances; 422 on invalid pattern or missing meeting
	 */
	#[NoAdminRequired]
	public function createSeries(string $id): JSONResponse {
		// Require authentication — anonymous callers are rejected before service call.
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$pattern = $this->request->getParam('pattern', null);
		if (is_array($pattern) === false || count($pattern) === 0) {
			return new JSONResponse(
				['message' => "Missing required parameter 'pattern'."],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		// Per-object guard (OWASP A01 / ADR-005): MeetingSeriesServiceInterface loads the
		// template via ObjectService::find() — OpenRegister RBAC returns null for
		// callers without read access, which surfaces as a 422 "Meeting not found".
		$result = $this->meetingSeriesService->generateSeries(
			meetingId: $id,
			pattern: $pattern,
			actor: $user->getUID()
		);

		if ($result['success'] === false) {
			return $this->refused(result: $result);
		}

		return new JSONResponse($result);
	}//end createSeries()

	/**
	 * Assemble the meeting document package (vergaderstukken).
	 *
	 * Access control: OpenRegister ObjectService RBAC (see class docblock).
	 * The caller must be authenticated; read access to the meeting is enforced
	 * by ObjectService::find() inside MeetingPackageService (null → "Meeting
	 * not found" → 422).
	 *
	 * @param string $id UUID of the meeting
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/agenda-management/spec.md
	 *
	 * @return JSONResponse HTTP 200 with the package path + counts; 422 when the meeting is missing or Files is unavailable
	 */
	#[NoAdminRequired]
	public function assemblePackage(string $id): JSONResponse {
		// Require authentication — anonymous callers are rejected before service call.
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		// Per-object guard (OWASP A01 / ADR-005): MeetingPackageServiceInterface loads the
		// meeting via ObjectService::find() — OpenRegister RBAC returns null for
		// callers without read access, which surfaces as a 422 "Meeting not found".
		$result = $this->packageService->assemble(meetingId: $id, userId: $user->getUID());

		if ($result['success'] === false) {
			return $this->refused(result: $result);
		}

		return new JSONResponse($result);
	}//end assemblePackage()

	/**
	 * Tell the caller which presiding roles they hold on a meeting.
	 *
	 * GET /api/meetings/{meetingId}/my-roles
	 *
	 * Access control: answers only about the signed-in caller, so there is no
	 * object of someone else's to guard. Anonymous callers get 401. The meeting
	 * page uses the answer to show reorder and live-screen controls exactly when
	 * the server's own guards would accept them.
	 *
	 * @param string $meetingId UUID of the meeting
	 *
	 * @return JSONResponse 200 with { chair, secretary, admin } booleans; 401 when anonymous
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
	 */
	#[NoAdminRequired]
	public function myRoles(string $meetingId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(
			$this->roleGate->rolesOf(meetingId: $meetingId, userId: $user->getUID())
		);

	}//end myRoles()
}//end class
