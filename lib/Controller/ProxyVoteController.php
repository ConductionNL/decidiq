<?php

/**
 * Decidiq Proxy Vote Controller
 *
 * REST surface for proxy listing, suspension and revocation. Proxies are
 * granted per voting round through `VotingController::proxy()`.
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\ProxyVoteServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * REST controller for proxy votes.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-2
 */
class ProxyVoteController extends Controller {
	use GovernanceControllerTrait;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The HTTP request
	 * @param ProxyVoteServiceInterface $proxyService Proxy service
	 * @param IUserSession $userSession User session
	 * @param IGroupManager $groupManager Group manager (for admin bypass on the authorization guard)
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 */
	public function __construct(
		IRequest $request,
		private readonly ProxyVoteServiceInterface $proxyService,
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
	 * `MotionCoauthorController`'s `$accessUid` convention), the UID otherwise.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-2
	 */
	private function resolveCallerUid(): ?string {
		return (new GuardCaller(userSession: $this->userSession, groupManager: $this->groupManager))->uid();
	}//end resolveCallerUid()

	/**
	 * Map a service result to a JSONResponse, promoting authorization
	 * failures (service message prefixed `Forbidden:`) to `403 Forbidden`
	 * with a static message instead of the generic `422` that
	 * `respondFromResult()` would otherwise return.
	 *
	 * @param array<string, mixed> $result The service result
	 * @param string $payloadKey Key of the success-side payload
	 * @param int $successCode HTTP code to return on success
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-2
	 */
	private function respondFromAuthorizedResult(array $result, string $payloadKey, int $successCode = Http::STATUS_OK): JSONResponse {
		return (new ForbiddenResult(result: $result, l10n: $this->l10n))->response()
			?? $this->respondFromResult(result: $result, payloadKey: $payloadKey, successCode: $successCode);
	}//end respondFromAuthorizedResult()

	/**
	 * List proxies for the requested meeting.
	 *
	 * `meetingId` is caller-supplied, so the caller must be authorized FOR
	 * THAT MEETING before the register is read: a participant of the meeting's
	 * GovernanceBody, or an admin. `requireUserOr401()` above answers "is
	 * anyone logged in", which under `#[NoAdminRequired]` the framework has
	 * already settled — it is not an authorization guard.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
	 * @spec openspec/changes/archive/2026-11-12-member-proxy-authorization/specs/member-proxy-authorization/spec.md#requirement-req-mpa-008-per-meeting-proxy-register-attachable-to-the-minutes
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		$meetingId = (string)$this->request->getParam('meetingId', '');
		if ($meetingId === '') {
			return new JSONResponse(
				['message' => "Missing required parameter 'meetingId'."],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		if ($this->mayList(meetingId: $meetingId) === false) {
			return new JSONResponse(['message' => $this->translate(text: 'Forbidden.')], Http::STATUS_FORBIDDEN);
		}

		$result = $this->proxyService->forMeeting($meetingId, $this->statusFilter());

		return new JSONResponse(['results' => $result['proxies'], 'total' => $result['count']]);

	}//end index()

	/**
	 * Whether the caller may list the meeting's proxies; a caller without a uid is not checked here.
	 *
	 * @param string $meetingId The meeting UUID
	 *
	 * @return bool
	 */
	private function mayList(string $meetingId): bool {
		$callerUid = $this->resolveCallerUid();
		if ($callerUid === null) {
			return true;
		}

		return $this->proxyService->isAuthorizedToList(meetingId: $meetingId, callerUid: $callerUid);

	}//end mayList()

	/**
	 * The requested status filter, or null when none was asked for.
	 *
	 * @return string|null
	 */
	private function statusFilter(): ?string {
		$status = (string)$this->request->getParam('status', '');
		if ($status === '') {
			return null;
		}

		return $status;

	}//end statusFilter()

	/**
	 * Suspend a proxy.
	 *
	 * @param string $id UUID of the proxy
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function suspend(string $id): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		$actor = (string)$this->userSession->getUser()?->getUID();
		$callerUid = $this->resolveCallerUid();
		return $this->respondFromAuthorizedResult(
			result: $this->proxyService->suspend($id, $actor, $callerUid),
			payloadKey: 'proxy'
		);

	}//end suspend()

	/**
	 * Revoke a proxy.
	 *
	 * @param string $id UUID of the proxy
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-5.1
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function revoke(string $id): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		$actor = (string)$this->userSession->getUser()?->getUID();
		$callerUid = $this->resolveCallerUid();
		return $this->respondFromAuthorizedResult(
			result: $this->proxyService->revoke($id, $actor, $callerUid),
			payloadKey: 'proxy'
		);

	}//end revoke()
}//end class
