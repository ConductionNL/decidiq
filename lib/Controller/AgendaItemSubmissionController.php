<?php

/**
 * Decidiq Agenda Item Submission Controller
 *
 * A member adds an item to an upcoming meeting, or withdraws their own, until
 * the meeting opens.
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
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use DateTimeImmutable;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\AgendaItemSubmissions;
use OCA\Decidiq\Service\AgendaSubmissionRequest;
use OCA\Decidiq\Service\MeetingSessionState;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * POST and DELETE on a meeting's agenda items: the members of its body until the meeting opens,
 * the chair's route (LiveAgendaItemController) while it is in session.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
class AgendaItemSubmissionController extends Controller {
	use TranslatesText;

	/**
	 * Construct the controller.
	 *
	 * @param IRequest               $request     The request.
	 * @param IUserSession           $userSession The signed-in user.
	 * @param AgendaItemSubmissions  $submissions Adds and withdraws members' items.
	 * @param LoggerInterface        $logger      Logs unexpected failures.
	 * @param IL10N|null             $l10n        Translates the messages; null keeps the English source.
	 * @param MeetingSessionState|null      $session The meeting's state; while it is in session the chair's route answers.
	 * @param LiveAgendaItemController|null $live    The chair's route for a meeting in session.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly AgendaItemSubmissions $submissions,
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n=null,
		private readonly ?MeetingSessionState $session=null,
		private readonly ?LiveAgendaItemController $live=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Add an item to the meeting: `POST /api/agendas/{meetingId}/items`, body `{title, description?, itemType?, estimatedDuration?}`.
	 *
	 * @param string $meetingId UUID of the meeting.
	 *
	 * @return JSONResponse 201 with the item, 400, 401, 403 or 404 with a message.
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	#[NoAdminRequired]
	public function create(string $meetingId): JSONResponse {
		$chairAnswer = $this->chairAnswer(meetingId: $meetingId, route: fn (): JSONResponse => $this->live->create(meetingId: $meetingId));
		if ($chairAnswer !== null) {
			return $chairAnswer;
		}

		$input = $this->request->getParams();
		return $this->respond(
			meetingId: $meetingId,
			action: fn (AgendaSubmissionRequest $request): array => $this->submissions->add(request: $request, input: $input)
		);
	}//end create()

	/**
	 * Withdraw the caller's own item: `DELETE /api/agendas/{meetingId}/items/{itemId}`.
	 *
	 * @param string $meetingId UUID of the meeting.
	 * @param string $itemId    UUID of the item.
	 *
	 * @return JSONResponse 200, or 401, 403 or 404 with a message.
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	#[NoAdminRequired]
	public function destroy(string $meetingId, string $itemId): JSONResponse {
		$chairAnswer = $this->chairAnswer(
			meetingId: $meetingId,
			route: fn (): JSONResponse => $this->live->destroy(meetingId: $meetingId, itemId: $itemId)
		);
		if ($chairAnswer !== null) {
			return $chairAnswer;
		}

		return $this->respond(
			meetingId: $meetingId,
			action: fn (AgendaSubmissionRequest $request): array => $this->submissions->withdraw(request: $request, itemId: $itemId)
		);
	}//end destroy()

	/**
	 * The chair's route answer for a meeting in session; null when the meeting is not in session, or the caller is
	 * refused there (403), so a member gets the member route's refusal and its wording instead.
	 *
	 * @param string   $meetingId The meeting.
	 * @param callable $route     The chair's route, answering a JSONResponse.
	 *
	 * @return JSONResponse|null
	 */
	private function chairAnswer(string $meetingId, callable $route): ?JSONResponse {
		if ($this->live === null || $this->inSession(meetingId: $meetingId) === false) {
			return null;
		}

		$answer = $route();
		if ($answer->getStatus() === Http::STATUS_FORBIDDEN) {
			return null;
		}

		return $answer;
	}//end chairAnswer()

	/**
	 * Whether the meeting is in session. One url serves both routes (Nextcloud matches the first route), so a
	 * meeting in session goes to the chair's route and a failed read keeps the member submission.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return bool
	 */
	private function inSession(string $meetingId): bool {
		if ($this->session === null) {
			return false;
		}

		try {
			return $this->session->isInSession(meetingId: $meetingId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Could not read whether meeting {meetingId} is in session: {message}',
				['meetingId' => $meetingId, 'message' => $e->getMessage()]
			);
			return false;
		}
	}//end inSession()

	/**
	 * Run an agenda change for the signed-in user: 401 when nobody is signed in, 500 without details on a failure.
	 *
	 * @param string  $meetingId The meeting.
	 * @param callable $action   The change, given the request and answering `{status, body}`.
	 *
	 * @return JSONResponse
	 */
	private function respond(string $meetingId, callable $action): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Authentication required')], Http::STATUS_UNAUTHORIZED);
		}

		$request = new AgendaSubmissionRequest(meetingId: $meetingId, userId: $user->getUID(), today: new DateTimeImmutable('today'));
		try {
			$result = $action($request);
		} catch (Throwable $e) {
			return $this->failure(e: $e, meetingId: $meetingId);
		}

		return new JSONResponse($result['body'], $result['status']);
	}//end respond()

	/**
	 * Log an unexpected failure and answer 500 without its details.
	 *
	 * @param Throwable $e         The failure.
	 * @param string    $meetingId The meeting.
	 *
	 * @return JSONResponse
	 */
	private function failure(Throwable $e, string $meetingId): JSONResponse {
		$this->logger->error(
			'Agenda item submission failed for meeting {meetingId}: {error}',
			['meetingId' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
		);

		return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failure()
}//end class
