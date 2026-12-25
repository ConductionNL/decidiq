<?php

/**
 * Why a source ORI record cannot be imported.
 *
 * @category Service
 * @package  OCA\Decidiq\Service\Ori
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service\Ori;

/**
 * The problems that stop one read source meeting or vote from being imported.
 *
 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
 */
final class OriRecordRefusal {

	/**
	 * Why a source meeting cannot be imported, or null when it can.
	 *
	 * @param array<string, mixed> $meeting The source meeting, read.
	 *
	 * @return string|null The problem to report.
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
	 */
	public function ofMeeting(array $meeting): ?string {
		if ($meeting['meetingType'] === null) {
			return 'unknown type ' . json_encode($meeting['typeSource']);
		}

		if ($meeting['lifecycle'] === null) {
			return 'unknown status ' . json_encode($meeting['statusSource']);
		}

		if ($meeting['scheduledDate'] === null) {
			return 'has no start date';
		}

		return null;
	}//end ofMeeting()

	/**
	 * Why a source vote cannot be imported, or null when it can.
	 *
	 * @param array<string, mixed> $vote The source vote, read.
	 * @param string|null          $item The agenda item it was taken on, resolved.
	 *
	 * @return string|null The problem to report.
	 *
	 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
	 */
	public function ofVote(array $vote, ?string $item): ?string {
		if ($item === null) {
			return 'agenda item ' . json_encode($vote['agendaItem']) . ' does not exist';
		}

		return $this->ofVoteContent(vote: $vote);
	}//end ofVote()

	/**
	 * Why the type or result of a source vote cannot be imported, or null when they can.
	 *
	 * @param array<string, mixed> $vote The source vote, read.
	 *
	 * @return string|null The problem to report.
	 */
	private function ofVoteContent(array $vote): ?string {
		if ($vote['decisionType'] === null) {
			return 'unknown type ' . json_encode($vote['typeSource']);
		}

		if ($vote['outcome'] === null && $vote['resultSource'] !== null) {
			return 'unknown result ' . json_encode($vote['resultSource']);
		}

		return null;
	}//end ofVoteContent()
}//end class
