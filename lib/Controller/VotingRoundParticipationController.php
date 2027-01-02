<?php

/**
 * Decidiq Voting Round Participation Controller
 *
 * How many invited members have voted in a round, and the reminder to those
 * who have not. Separate from VotingController, which changes rounds, and from
 * VotingRoundLiveController, which serves the running tally.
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
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\AppInfo\Application;
use OCA\Decidiq\Service\VotingRoundGuard;
use OCA\Decidiq\Service\VotingRoundParticipation;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Participation of a voting round: the distribution counts and the manual reminder.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class VotingRoundParticipationController extends Controller {
	use TranslatesText;

	/**
	 * Wire the controller to what it reads and who may ask.
	 *
	 * @param VotingRoundParticipation $participation Counts and reminds
	 * @param VotingRoundGuard         $guard         Per-meeting authorisation guard
	 * @param IUserSession             $userSession   The user session
	 * @param IRequest                 $request       The request object
	 * @param IL10N|null               $l10n          Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	public function __construct(
		private readonly VotingRoundParticipation $participation,
		private readonly VotingRoundGuard $guard,
		private readonly IUserSession $userSession,
		IRequest $request,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(request: $request, appName: Application::APP_ID);

	}//end __construct()

	/**
	 * How many members a round was opened to and how many ballots are in.
	 *
	 * GET /api/voting-rounds/{id}/distribution
	 *
	 * A member of the round, its chair or its secretary sees the two counts; no vote value and no voter is returned.
	 *
	 * @param string $id The voting round UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function distribution(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->outsiderRefusal(votingRoundId: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		$counts = $this->participation->distribution(votingRoundId: $id);
		if ($counts === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Voting round not found.')], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($counts);

	}//end distribution()

	/**
	 * Remind the members who have not voted yet.
	 *
	 * POST /api/voting-rounds/{id}/remind
	 *
	 * Only the meeting's chair or secretary may send it; anyone else gets 403.
	 *
	 * @param string $id The voting round UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 5, period: 60)]
	public function remind(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$meetingId = $this->guard->resolveMeetingIdFromVotingRound(votingRoundId: $id);
		$refusal   = $this->guard->requireChairOrSecretary(meetingId: $meetingId);
		if ($refusal !== null) {
			return $refusal;
		}

		$reminded = $this->participation->remind(votingRoundId: $id);
		if ($reminded === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Voting round not found.')], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['reminded' => $reminded]);

	}//end remind()

	/**
	 * Refuse a reader who is neither invited to the round nor its chair or secretary.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return JSONResponse|null The refusal, or null when the reader may see the counts
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	private function outsiderRefusal(string $votingRoundId): ?JSONResponse {
		$uid = $this->userSession->getUser()->getUID();
		if ($this->participation->isInvited(votingRoundId: $votingRoundId, uid: $uid) !== false) {
			return null;
		}

		$meetingId = $this->guard->resolveMeetingIdFromVotingRound(votingRoundId: $votingRoundId);

		return $this->guard->requireChairOrSecretary(meetingId: $meetingId);
	}//end outsiderRefusal()
}//end class
