<?php

/**
 * Decidiq Meeting Series Controller
 *
 * Changes the pattern of a meeting series, cancels a whole series, and lists
 * meetings grouped by series (meeting-series REQ-MSR-003, -004, -005).
 * Generating a series stays on MeetingController::createSeries.
 *
 * Access control: every action needs a signed-in user; reads and writes go
 * through OpenRegister's ObjectService, which applies its RBAC. Changing the
 * pattern and cancelling the series also need the chair or secretary of the
 * meeting named in the route, the same gate as the meeting's stage buttons.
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
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\MeetingRoleGateInterface;
use OCA\Decidiq\Service\MeetingSeriesChange;
use OCA\Decidiq\Service\MeetingSeriesMaintenance;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Series-wide actions on meetings.
 *
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class MeetingSeriesController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request     The request.
	 * @param MeetingSeriesMaintenance $maintenance Regenerates, groups and cancels series.
	 * @param IUserSession             $userSession The signed-in user.
	 * @param MeetingRoleGateInterface $roleGate    Chair/secretary authorization (NC-admin fallback).
	 * @param IL10N|null               $l10n        Translator for refusals.
	 */
	public function __construct(
		IRequest $request,
		private readonly MeetingSeriesMaintenance $maintenance,
		private readonly IUserSession $userSession,
		private readonly MeetingRoleGateInterface $roleGate,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Change the series pattern of a template meeting.
	 *
	 * Expects JSON body: { "standingAgenda": "<agenda template uuid>" } to name the standing
	 * agenda (saved first when a pattern comes with it), { "clearStandingAgenda": true } to take it off,
	 * and/or { "pattern": { "frequency": "daily|weekly|monthly",
	 * "interval": 1, "until": "YYYY-MM-DD", "exceptions": ["YYYY-MM-DD"] } }
	 *
	 * @param string $id UUID of the template meeting
	 *
	 * @return JSONResponse 200 with the counts; 401, 403, or 422 on a bad pattern or a meeting outside a series
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
	 */
	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		$denied = $this->deniedFor(meetingId: $id);
		if ($denied !== null) {
			return $denied;
		}

		return $this->applyUpdate(id: $id);

	}//end update()

	/**
	 * Save the standing agenda when one is named, then the pattern when one comes with it.
	 *
	 * @param string $id UUID of the template meeting
	 *
	 * @return JSONResponse The answer of the last change made
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	private function applyUpdate(string $id): JSONResponse {
		$pattern = $this->request->getParam('pattern', null);
		$standing = trim((string)$this->request->getParam('standingAgenda', ''));
		if ($standing === '' && $this->request->getParam('clearStandingAgenda', false) === true) {
			return $this->clearStandingAgendaThen(id: $id, pattern: $pattern);
		}

		if ($standing === '') {
			return $this->changePatternOf(id: $id, pattern: $pattern);
		}

		// The standing agenda is saved first, so a pattern change that follows regenerates with it.
		$change = new MeetingSeriesChange(meetingId: $id, pattern: [], actor: $this->uid(), standingAgenda: $standing);
		$saved = $this->maintenance->changeStandingAgenda(change: $change);
		if ($this->hasPattern(pattern: $pattern) === false || $saved['success'] === false) {
			return $this->answer(result: $saved);
		}

		return $this->changePatternOf(id: $id, pattern: $pattern);

	}//end applyUpdate()

	/**
	 * Take the standing agenda off the series, then change the pattern when one comes with it.
	 *
	 * @param string $id      UUID of the template meeting
	 * @param mixed  $pattern The `pattern` parameter
	 *
	 * @return JSONResponse The answer of the last change made
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	private function clearStandingAgendaThen(string $id, mixed $pattern): JSONResponse {
		$change = new MeetingSeriesChange(meetingId: $id, pattern: [], actor: $this->uid());
		$cleared = $this->maintenance->clearStandingAgenda(change: $change);
		if ($this->hasPattern(pattern: $pattern) === false || $cleared['success'] === false) {
			return $this->answer(result: $cleared);
		}

		return $this->changePatternOf(id: $id, pattern: $pattern);

	}//end clearStandingAgendaThen()

	/**
	 * Whether a request carries a pattern.
	 *
	 * @param mixed $pattern The `pattern` parameter
	 *
	 * @return bool True for a non-empty array
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	private function hasPattern(mixed $pattern): bool {
		return is_array($pattern) === true && count($pattern) > 0;

	}//end hasPattern()

	/**
	 * Change the pattern of the series, or refuse a request without one.
	 *
	 * @param string $id      UUID of the template meeting
	 * @param mixed  $pattern The `pattern` parameter
	 *
	 * @return JSONResponse The answer
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
	 */
	private function changePatternOf(string $id, mixed $pattern): JSONResponse {
		if ($this->hasPattern(pattern: $pattern) === false) {
			return new JSONResponse(['message' => "Missing required parameter 'pattern'."], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$change = new MeetingSeriesChange(meetingId: $id, pattern: $pattern, actor: $this->uid());

		return $this->answer(result: $this->maintenance->changePattern(change: $change));

	}//end changePatternOf()

	/**
	 * Cancel the whole series the meeting belongs to.
	 *
	 * @param string $id UUID of a meeting of the series
	 *
	 * @return JSONResponse 200 with the counts; 401, 403, or 422 for a meeting outside a series or a cancel that failed
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-005-delete-a-meeting-series
	 */
	#[NoAdminRequired]
	public function destroy(string $id): JSONResponse {
		$denied = $this->deniedFor(meetingId: $id);
		if ($denied !== null) {
			return $denied;
		}

		return $this->answer(result: $this->maintenance->cancelSeries(meetingId: $id, actor: $this->uid()));
	}//end destroy()

	/**
	 * The meetings the caller can read, grouped by series.
	 *
	 * @return JSONResponse 200 with `{ results: [{ series, count, meetings }] }`; 401 without a user
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-004-list-meetings-grouped-by-series
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(['results' => $this->maintenance->groupBySeries()]);
	}//end index()

	/**
	 * The refusal for a caller who may not change this meeting's series, or null.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return JSONResponse|null
	 */
	private function deniedFor(string $meetingId): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->roleGate->isChairOrSecretary(meetingId: $meetingId, userId: $this->uid()) === false) {
			return new JSONResponse(['message' => $this->notChairOrSecretary()], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end deniedFor()

	/**
	 * The refusal for a caller who is not chair or secretary, translated.
	 *
	 * @return string
	 */
	private function notChairOrSecretary(): string {
		$message = ($this->l10n?->t('Only the chair or the secretary of this meeting can take the next step.') ?? '');
		if ($message === '') {
			$message = 'Only the chair or the secretary of this meeting can take the next step.';
		}

		return $message;
	}//end notChairOrSecretary()

	/**
	 * A service result as a response: 200 on success, 422 otherwise.
	 *
	 * @param array<string, mixed> $result The service result.
	 *
	 * @return JSONResponse
	 */
	private function answer(array $result): JSONResponse {
		if ($result['success'] === true) {
			return new JSONResponse($result);
		}

		return new JSONResponse($result, Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end answer()

	/**
	 * The signed-in user's id ('' when none).
	 *
	 * @return string
	 */
	private function uid(): string {
		return (string)$this->userSession->getUser()?->getUID();
	}//end uid()
}//end class
