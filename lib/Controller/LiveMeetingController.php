<?php

/**
 * Decidiq Live Meeting Controller
 *
 * Controller for live meeting operations such as recording decisions during
 * an active meeting via the live decision panel.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use Exception;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\LiveDecisionServiceInterface;
use OCA\Decidiq\Kernel\Contracts\ParticipantResolverInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Controller for live meeting operations.
 *
 * Provides the endpoint for recording decisions during an active meeting.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class LiveMeetingController extends Controller {
	use TranslatesText;

	/**
	 * Constructor for LiveMeetingController.
	 *
	 * @param IRequest $request The HTTP request
	 * @param LiveDecisionServiceInterface $liveDecisionService The live decision service
	 * @param IUserSession $userSession The current user session
	 * @param IGroupManager $groupManager Group manager for admin checks
	 * @param ParticipantResolverInterface $participantResolver Participant resolver for meeting-based access checks
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.2
	 */
	public function __construct(
		IRequest $request,
		private LiveDecisionServiceInterface $liveDecisionService,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private ParticipantResolverInterface $participantResolver,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Verify that the caller is an NC admin or holds a chair/secretary role for the meeting.
	 *
	 * @param string $meetingId UUID of the meeting
	 *
	 * @return JSONResponse|null Null if authorised, a 403/401 JSONResponse otherwise.
	 */
	private function requireChairOrAdmin(string $meetingId): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->mayRunMeeting(userId: $user->getUID(), meetingId: $meetingId) === true) {
			return null;
		}

		return new JSONResponse(
			['error' => 'Forbidden: chair or secretary role required for this meeting.'],
			Http::STATUS_FORBIDDEN
		);

	}//end requireChairOrAdmin()

	/**
	 * Whether the user is an administrator or holds the chair or secretary role of the meeting.
	 *
	 * @param string $userId    The Nextcloud user id.
	 * @param string $meetingId UUID of the meeting.
	 *
	 * @return bool True when the user may run the meeting.
	 */
	private function mayRunMeeting(string $userId, string $meetingId): bool {
		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		return $this->participantResolver->hasRole(
			meetingId: $meetingId,
			nextcloudUid: $userId,
			roles: ['chair', 'secretary'],
		) === true;
	}//end mayRunMeeting()

	/**
	 * Record a decision during an active meeting.
	 *
	 * POST /api/meetings/{meetingId}/live-decisions
	 *
	 * Body: { "title": string, "text": string, "outcome": string, "legalBasis"?: string,
	 *        "decisionType"?: string, "agendaItem"?: string }
	 *
	 * Returns 200 with the created Decision object on success.
	 * Returns 400 when required fields are missing.
	 * Returns 401 when not authenticated.
	 * Returns 403 when the caller does not hold a chair or secretary role for the meeting.
	 * Returns 404 when the Meeting is not found.
	 * Returns 409 when the Meeting is not in 'opened' state.
	 *
	 * @param string $meetingId The Meeting ID
	 *
	 * @return JSONResponse The created Decision object
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.2
	 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-003-a-decision-is-recorded-when-it-is-taken
	 */
	#[NoAdminRequired]
	public function recordLiveDecision(string $meetingId): JSONResponse {
		$denied = $this->requireChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$decisionData = $this->liveDecisionData();
			if ($decisionData === null) {
				return new JSONResponse(
					['error' => 'Missing required fields: title, text, outcome'],
					400
				);
			}

			$decisionSlug = $this->liveDecisionService->recordDecision(
				$meetingId,
				$decisionData
			);

			return new JSONResponse(
				[
					'slug' => $decisionSlug,
					'message' => $this->translate(text: 'Decision recorded successfully'),
				]
			);
		} catch (MissingObjectException $e) {
			return new JSONResponse(['error' => $this->translate(text: $e->getMessage())], 404);
		} catch (Exception $e) {
			return $this->failureResponse(exception: $e);
		}//end try
	}//end recordLiveDecision()

	/**
	 * The decision a live-decision request carries.
	 *
	 * @return array<string,mixed>|null The decision data, or null when a required field is empty
	 */
	private function liveDecisionData(): ?array {
		$decision = [
			'title' => $this->request->getParam('title'),
			'text' => $this->request->getParam('text'),
			'outcome' => $this->request->getParam('outcome'),
		];
		if (self::lacksRequiredField(decision: $decision) === true) {
			return null;
		}

		return $decision + [
			'legalBasis' => $this->request->getParam('legalBasis'),
			'decisionType' => $this->request->getParam('decisionType'),
			'agendaItem' => $this->request->getParam('agendaItem'),
		];
	}//end liveDecisionData()

	/**
	 * Whether a decision misses its title, text or outcome.
	 *
	 * @param array<string,mixed> $decision The title, text and outcome
	 *
	 * @return bool True when any of them is empty
	 */
	private static function lacksRequiredField(array $decision): bool {
		return empty($decision['title']) === true || empty($decision['text']) === true || empty($decision['outcome']) === true;
	}//end lacksRequiredField()

	/**
	 * The response for a failed recording: 409 passes its message translated, anything else is a generic 500.
	 *
	 * @param Exception $exception The failure
	 *
	 * @return JSONResponse The error response
	 */
	private function failureResponse(Exception $exception): JSONResponse {
		if ((int)$exception->getCode() === 409) {
			return new JSONResponse(['error' => $this->translate(text: $exception->getMessage())], 409);
		}

		return new JSONResponse(['error' => $this->translate(text: 'Internal server error.')], 500);
	}//end failureResponse()
}//end class
