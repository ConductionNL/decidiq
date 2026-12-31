<?php

/**
 * Unit tests for ApprovalRunOutcome: the outcome of the newest run of a subject
 * is empty while a step is open, otherwise the status of the latest decided step.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/approval-route-events/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalRunOutcome;
use PHPUnit\Framework\TestCase;

final class ApprovalRunOutcomeTest extends TestCase {

	/**
	 * No steps at all give no outcome.
	 *
	 * @return void
	 */
	public function testNoStepsGiveNoOutcome(): void {
		$this->assertSame('', (new ApprovalRunOutcome())->outcomeOf([]));
	}//end testNoStepsGiveNoOutcome()

	/**
	 * A step still active keeps the run open, whatever was decided before it.
	 *
	 * @return void
	 */
	public function testAnActiveStepKeepsTheRunOpen(): void {
		$steps = [
			['run' => 'r1', 'status' => 'approved', 'decidedAt' => '2026-12-01T10:00:00Z'],
			['run' => 'r1', 'status' => 'active', 'decidedAt' => ''],
		];

		$this->assertSame('', (new ApprovalRunOutcome())->outcomeOf($steps));
	}//end testAnActiveStepKeepsTheRunOpen()

	/**
	 * The outcome is the status of the step decided last, not the last one listed.
	 *
	 * @return void
	 */
	public function testTheLatestDecidedStepGivesTheOutcome(): void {
		$steps = [
			['run' => 'r1', 'status' => 'rejected', 'decidedAt' => '2026-12-02T09:00:00Z'],
			['run' => 'r1', 'status' => 'approved', 'decidedAt' => '2026-12-01T09:00:00Z'],
		];

		$this->assertSame('rejected', (new ApprovalRunOutcome())->outcomeOf($steps));
	}//end testTheLatestDecidedStepGivesTheOutcome()

	/**
	 * A cancelled step never gives the outcome, even when it was cancelled last.
	 *
	 * @return void
	 */
	public function testACancelledStepIsSkipped(): void {
		$steps = [
			['run' => 'r1', 'status' => 'approved', 'decidedAt' => '2026-12-01T09:00:00Z'],
			['run' => 'r1', 'status' => 'cancelled', 'decidedAt' => '2026-12-03T09:00:00Z'],
		];

		$this->assertSame('approved', (new ApprovalRunOutcome())->outcomeOf($steps));
	}//end testACancelledStepIsSkipped()

	/**
	 * Only the newest run counts: an open step of an older run does not hold it open.
	 *
	 * @return void
	 */
	public function testOnlyTheNewestRunCounts(): void {
		$steps = [
			['run' => 'r1', 'status' => 'active', 'decidedAt' => ''],
			['run' => 'r2', 'status' => 'approved', 'decidedAt' => '2026-12-05T09:00:00Z'],
		];

		$this->assertSame('approved', (new ApprovalRunOutcome())->outcomeOf($steps));
	}//end testOnlyTheNewestRunCounts()
}//end class
