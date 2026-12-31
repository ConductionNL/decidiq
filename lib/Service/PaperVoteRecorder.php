<?php

/**
 * Decidiq Paper Vote Recorder
 *
 * A named vote taken on paper, entered by the chair or the secretary (board
 * DcEnterVotes): one ballot per member, each cast through the caster a
 * member's own vote goes through.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-system/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\PaperVoteRecorderInterface;
use Override;
use RuntimeException;

/**
 * Records paper ballots through VoteCastingService.
 *
 * @spec openspec/specs/voting-system/spec.md
 *
 * @psalm-api Reached through PaperVoteRecorderInterface, so psalm sees no caller of its public methods.
 */
class PaperVoteRecorder implements PaperVoteRecorderInterface {
	/**
	 * Constructor.
	 *
	 * @param VoteCastingService $caster Casts each ballot as the member's own vote
	 *
	 * @return void
	 */
	public function __construct(
		private readonly VoteCastingService $caster,
	) {
	}//end __construct()

	/**
	 * Record a named vote taken on paper: one ballot per member, entered by
	 * the chair or the secretary (board DcEnterVotes).
	 *
	 * Every ballot goes through the caster a member's own vote goes through,
	 * so the round must be open and each member must sit in the meeting, hold
	 * a seat and not be recused. A ballot the caster refuses is reported with
	 * its reason and the others are still recorded. The caller's authority is
	 * checked by VotingController::record().
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param array<int, mixed> $votes Rows of `{participant, value}`, value for | against | abstain
	 * @param string $callerUid The Nextcloud UID of the chair or secretary entering them
	 *
	 * @return array{recorded: int, refused: array<int, array{participant: string, message: string}>}
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	#[Override]
	public function recordVotes(string $votingRoundId, array $votes, string $callerUid): array {
		$recorded = 0;
		$refused = [];
		foreach ($votes as $row) {
			[$participant, $value] = $this->rowParts(row: $row);
			if ($participant === '' || in_array($value, ['for', 'against', 'abstain'], true) === false) {
				$refused[] = ['participant' => $participant, 'message' => 'A row needs a member and for, against or abstain'];
				continue;
			}

			try {
				$this->caster->castVote(
					cast: new VoteCast(votingRoundId: $votingRoundId, participantId: $participant, value: $value),
					callerUid: $callerUid
				);
				$recorded++;
			} catch (RuntimeException $e) {
				$refused[] = ['participant' => $participant, 'message' => $e->getMessage()];
			}
		}//end foreach

		return ['recorded' => $recorded, 'refused' => $refused];
	}//end recordVotes()

	/**
	 * The participant and value of one row, empty strings for a row that is no array.
	 *
	 * @param mixed $row One entered row.
	 *
	 * @return array{0: string, 1: string} The participant id and the value.
	 */
	private function rowParts(mixed $row): array {
		if (is_array($row) === false) {
			return ['', ''];
		}

		return [trim((string)($row['participant'] ?? '')), (string)($row['value'] ?? '')];
	}//end rowParts()
}//end class
