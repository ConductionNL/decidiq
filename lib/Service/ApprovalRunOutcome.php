<?php

/**
 * Decidiq approval run outcome
 *
 * Reads how a subject's newest approval run ended from its run steps.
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
 * @spec openspec/specs/approval-route-events/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * The outcome of an approval run, read from its steps.
 *
 * @spec openspec/specs/approval-route-events/spec.md
 */
final class ApprovalRunOutcome {

	/**
	 * The outcome of the subject's newest run: '' while a step is open, else its latest decided step's.
	 *
	 * @param list<array<string, mixed>> $steps The subject's run steps, oldest run first.
	 *
	 * @return string The outcome.
	 *
	 * @spec openspec/specs/approval-route-events/spec.md
	 */
	public function outcomeOf(array $steps): string {
		$newest = (string)($steps[(count($steps) - 1)]['run'] ?? '');
		$ofRun  = array_values(
			array_filter(
				$steps,
				static fn (array $step): bool => ($step['run'] ?? '') === $newest
			)
		);
		if (in_array('active', array_column($ofRun, 'status'), true) === true) {
			return '';
		}

		return $this->latestDecided(steps: $ofRun);
	}//end outcomeOf()

	/**
	 * The status of the latest decided, not cancelled, step; '' when none was decided.
	 *
	 * @param list<array<string, mixed>> $steps The run's steps.
	 *
	 * @return string The outcome.
	 */
	private function latestDecided(array $steps): string {
		$outcome = '';
		$last    = '';
		foreach ($steps as $step) {
			$status = (string)($step['status'] ?? '');
			if ($status !== 'cancelled' && (string)($step['decidedAt'] ?? '') >= $last) {
				$outcome = $status;
				$last    = (string)($step['decidedAt'] ?? '');
			}
		}

		return $outcome;
	}//end latestDecided()
}//end class
