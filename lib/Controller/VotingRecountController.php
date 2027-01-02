<?php

/**
 * Decidiq Voting Recount Controller
 *
 * POST /api/voting-rounds/{id}/recount and /recount-resolve: the chair or
 * secretary recounts a closed round and settles a disputed result.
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
 * @spec openspec/specs/vote-review-and-recount/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\VotingErrorResponderInterface;
use OCA\Decidiq\Kernel\Contracts\VotingRecountServiceInterface;
use OCA\Decidiq\Kernel\Contracts\VotingRoundGuardInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * Recount of a closed voting round and settlement of a disputed result.
 *
 * @spec openspec/specs/vote-review-and-recount/spec.md
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class VotingRecountController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                      $request      HTTP request
	 * @param VotingRecountServiceInterface $recounts     Recounts and settles rounds
	 * @param VotingRoundGuardInterface     $guard        Per-meeting authorisation guard
	 * @param VotingErrorResponderInterface $errors       Exception-to-status mapping
	 * @param IUserSession                  $userSession  User session, for who settled a result
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly VotingRecountServiceInterface $recounts,
		private readonly VotingRoundGuardInterface $guard,
		private readonly VotingErrorResponderInterface $errors,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Recount a closed round once.
	 *
	 * POST /api/voting-rounds/{id}/recount
	 *
	 * @param string $id The voting round UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-001-chair-or-secretary-can-request-a-recount-after-votinground-closes
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function requestRecount(string $id): JSONResponse {
		$refused = $this->refuseUnlessChairOrSecretary(votingRoundId: $id);
		if ($refused !== null) {
			return $refused;
		}

		return $this->errors->badRequestOrNotFound(fn (): JSONResponse => $this->recountOutcome(votingRoundId: $id));
	}//end requestRecount()

	/**
	 * Settle a disputed result with the final result and counts.
	 *
	 * POST /api/voting-rounds/{id}/recount-resolve
	 * Body: { "finalResult": "adopted", "votesFor": 17, "votesAgainst": 15 }
	 *
	 * @param string $id The voting round UUID
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-003-chair-or-secretary-can-resolve-a-disputed-result
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function resolveRecount(string $id): JSONResponse {
		$refused = $this->refuseUnlessChairOrSecretary(votingRoundId: $id);
		if ($refused !== null) {
			return $refused;
		}

		return $this->errors->badRequestOrNotFound(fn (): JSONResponse => $this->resolveOutcome(votingRoundId: $id));
	}//end resolveRecount()

	/**
	 * The answer of a recount: its outcome, or the refusal it ended in.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-001-chair-or-secretary-can-request-a-recount-after-votinground-closes
	 */
	private function recountOutcome(string $votingRoundId): JSONResponse {
		try {
			return new JSONResponse($this->recounts->recount(votingRoundId: $votingRoundId));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			if ($e->getCode() === Http::STATUS_CONFLICT) {
				return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
			}

			throw $e;
		}
	}//end recountOutcome()

	/**
	 * The answer of a settlement: the settled round, or the refusal it ended in.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-003-chair-or-secretary-can-resolve-a-disputed-result
	 */
	private function resolveOutcome(string $votingRoundId): JSONResponse {
		$final = array_merge($this->request->getParams(), ['actor' => ($this->userSession->getUser()?->getDisplayName() ?? '')]);
		try {
			return new JSONResponse($this->recounts->resolve(votingRoundId: $votingRoundId, final: $final));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end resolveOutcome()

	/**
	 * The refusal for a caller who is not chair or secretary of the round's meeting.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may go on
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md
	 */
	private function refuseUnlessChairOrSecretary(string $votingRoundId): ?JSONResponse {
		$meetingId = $this->guard->resolveMeetingIdFromVotingRound(votingRoundId: $votingRoundId);

		return $this->guard->requireChairOrSecretary(meetingId: $meetingId);
	}//end refuseUnlessChairOrSecretary()
}//end class
