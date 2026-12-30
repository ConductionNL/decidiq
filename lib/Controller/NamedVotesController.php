<?php

/**
 * Decidiq Named Votes Controller
 *
 * Records the members' choices on an open roll call round, entered by the
 * chair or secretary of the round's meeting. Guard -> read input -> delegate
 * to RecordedVoteWriter; a refusal is answered with its status and the
 * members it names.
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
 * @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-002-the-chair-or-secretary-records-each-members-choice
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Exception\RecordedVotesRefusedException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\VotingRoundGuardInterface;
use OCA\Decidiq\Service\RecordedVoteWriter;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Thin controller for the roll call entered by name.
 *
 * @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-002-the-chair-or-secretary-records-each-members-choice
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class NamedVotesController extends Controller {
	/**
	 * Constructor for NamedVotesController.
	 *
	 * @param IRequest                  $request     The request object
	 * @param RecordedVoteWriter        $writer      Records the members' choices on a roll call round
	 * @param IUserSession              $userSession The user session
	 * @param VotingRoundGuardInterface $guard       Resolves the round's meeting and checks the presiding role
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-002-the-chair-or-secretary-records-each-members-choice
	 */
	public function __construct(
		IRequest $request,
		private readonly RecordedVoteWriter $writer,
		private readonly IUserSession $userSession,
		private readonly VotingRoundGuardInterface $guard,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Record each member's choice on an open roll call round (chair or secretary of its meeting).
	 *
	 * @param string $id The voting round.
	 *
	 * @return JSONResponse 200 `{votingRoundId, recorded}`, 403, or 400 / 404 / 409 naming the entries refused.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-named-paper-vote-entry/specs/vote-casting/spec.md#requirement-req-npv-002-the-chair-or-secretary-records-each-members-choice
	 */
	#[NoAdminRequired]
	public function record(string $id): JSONResponse {
		$meetingId = $this->guard->resolveMeetingIdFromVotingRound(votingRoundId: $id);
		$guard     = $this->guard->requireChairOrSecretary(meetingId: $meetingId);
		if ($guard !== null) {
			return $guard;
		}

		return $this->recordFor(votingRoundId: $id, params: $this->request->getParams());

	}//end record()

	/**
	 * Record the entries the request carries, or answer the refusal.
	 *
	 * @param string               $votingRoundId The voting round UUID
	 * @param array<string, mixed> $params        The request parameters
	 *
	 * @return JSONResponse The recorded votes, or the refusal with its status
	 */
	private function recordFor(string $votingRoundId, array $params): JSONResponse {
		try {
			$recorded = $this->writer->record(
				votingRoundId: $votingRoundId,
				entries: $this->requestedEntries(params: $params),
				heldAt: $this->requestedHeldAt(params: $params),
				recordedBy: (string) $this->userSession->getUser()?->getUID()
			);
		} catch (RecordedVotesRefusedException $refusal) {
			$data = ['message' => $refusal->getMessage(), 'participantIds' => $refusal->participantIds];
			return new JSONResponse(data: $data, statusCode: $refusal->status);
		}

		return new JSONResponse(data: $recorded);

	}//end recordFor()

	/**
	 * The requested entries as a list; anything else is no entries.
	 *
	 * @param array<string, mixed> $params The request parameters
	 *
	 * @return array<int, mixed>
	 */
	private function requestedEntries(array $params): array {
		$entries = ($params['entries'] ?? []);
		if (is_array($entries) === false) {
			return [];
		}

		return array_values($entries);

	}//end requestedEntries()

	/**
	 * The requested held-at time, or null when none was sent as a string.
	 *
	 * @param array<string, mixed> $params The request parameters
	 *
	 * @return string|null
	 */
	private function requestedHeldAt(array $params): ?string {
		$heldAt = ($params['heldAt'] ?? null);
		if (is_string($heldAt) === false) {
			return null;
		}

		return $heldAt;

	}//end requestedHeldAt()
}//end class
