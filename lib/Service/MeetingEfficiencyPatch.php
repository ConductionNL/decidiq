<?php

/**
 * Meeting Efficiency Patch
 *
 * The opened and closed stamps and the final meeting cost of a lifecycle transition.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/meeting-efficiency/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Efficiency fields for MeetingService transitions.
 */
class MeetingEfficiencyPatch {

	/**
	 * Constructor.
	 *
	 * @param MeetingCostService $meetingCostService Computes the final meetingCost stamped on close
	 * @param LoggerInterface    $logger             The logger
	 */
	public function __construct(
		private readonly MeetingCostService $meetingCostService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build the additive meeting-efficiency patch for a lifecycle transition.
	 *
	 * On the first 'open' (no openedAt yet) stamps `openedAt` so the cost /
	 * duration window starts at the real meeting start and is not reset by a
	 * later pause/resume or adjourn/resume. On 'close' stamps `closedAt` and,
	 * fail-soft, the final `meetingCost` resolved server-side from stored data
	 * (a cost error never blocks closing a meeting).
	 *
	 * @param string                                              $meetingId Meeting UUID
	 * @param array{action: string, meeting: array<string,mixed>} $change    The action and the current meeting object
	 *
	 * @return array<string, mixed> The fields to merge into the saved object (may be empty)
	 *
	 * @spec openspec/specs/meeting-efficiency/spec.md
	 */
	public function buildEfficiencyPatch(string $meetingId, array $change): array {
		if ($change['action'] === 'open' && empty($change['meeting']['openedAt']) === true) {
			return ['openedAt' => (new DateTimeImmutable('now'))->format(DateTimeInterface::ATOM)];
		}

		if ($change['action'] === 'close') {
			return $this->closePatch(meetingId: $meetingId, meetingData: $change['meeting']);
		}

		return [];
	}//end buildEfficiencyPatch()

	/**
	 * The close stamps: closedAt and, fail-soft, the final meetingCost.
	 *
	 * @param string               $meetingId   Meeting UUID
	 * @param array<string, mixed> $meetingData Current meeting object
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/meeting-efficiency/spec.md
	 */
	private function closePatch(string $meetingId, array $meetingData): array {
		$closedAt = (new DateTimeImmutable('now'))->format(DateTimeInterface::ATOM);
		$patch    = ['closedAt' => $closedAt];
		try {
			// Pass the closedAt forward so the elapsed window is closed.
			$cost = $this->meetingCostService->calculateForMeeting(meetingId: $meetingId, meeting: array_merge($meetingData, ['closedAt' => $closedAt]));
			if ($cost !== null) {
				$patch['meetingCost'] = $cost;
			}
		} catch (Throwable $e) {
			// Fail-soft: cost errors must never block closing a meeting.
			$this->logger->debug('Decidiq: meetingCost computation skipped on close', ['meetingId' => $meetingId, 'error' => $e->getMessage()]);
		}

		return $patch;
	}//end closePatch()
}//end class
