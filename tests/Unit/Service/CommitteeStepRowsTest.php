<?php

/**
 * Unit tests for CommitteeStepRows.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\CommitteeStepRows;
use PHPUnit\Framework\TestCase;

/**
 * A committee step waits on a meeting, not a person, and is shown as a task row.
 *
 * @spec openspec/specs/decision-as-a-walked-process/spec.md#requirement-req-dwp-010-a-case-reaches-a-committee-and-the-decision-returns
 */
class CommitteeStepRowsTest extends TestCase {

	/**
	 * Only marked step nodes without an open task of this run wait on a committee.
	 *
	 * @return void
	 */
	public function testUntaskedStepsAreMarkedStepNodesWithoutATask(): void {
		$run = new class {
			/**
			 * The run's uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'run-1';
			}

			/**
			 * The run's token marking.
			 *
			 * @return array<string, int>
			 */
			public function getMarking(): array {
				return ['start' => 1, 'step-1-1' => 1, 'step-2-1' => 1, 'step-x' => 1];
			}
		};

		self::assertSame(['step-2-1'], (new CommitteeStepRows())->untaskedSteps(run: $run, openNodes: ['run-1|step-1-1' => true, 'run-2|step-2-1' => true]));
	}//end testUntaskedStepsAreMarkedStepNodesWithoutATask()

	/**
	 * A committee row carries the run, the flow, the step's label and the agenda item the step placed.
	 *
	 * @return void
	 */
	public function testARowHasTheTaskRowShape(): void {
		$row = (new CommitteeStepRows())->row(
			at: ['run' => 'run-1', 'flow' => 'approval-route:x', 'labels' => ['step-2-1' => 'College'], 'resume' => ['step-2-1' => ['agendaItem' => 'ai-9']]],
			node: 'step-2-1'
		);

		self::assertSame('', $row['uuid']);
		self::assertSame('run-1', $row['run']);
		self::assertSame('approval-route:x', $row['flow']);
		self::assertSame('step-2-1', $row['node']);
		self::assertSame('College', $row['title']);
		self::assertSame('ai-9', $row['agendaItem']);
		self::assertSame('committee', $row['waitingOn']);
		self::assertSame('', (new CommitteeStepRows())->row(at: ['run' => 'r', 'flow' => 'f', 'labels' => [], 'resume' => []], node: 'step-1-1')['agendaItem']);
	}//end testARowHasTheTaskRowShape()
}//end class
