<?php

/**
 * Unit tests for the BackfillMeetingLegacyFields repair step: its name, the
 * summary it reports from the backfill's counts, and a warning per meeting
 * whose legacy meeting type matched no meeting type of its body.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Repair;

use ArrayObject;
use OCA\Decidiq\Repair\BackfillMeetingLegacyFields;
use OCA\Decidiq\Service\MeetingLegacyFieldsBackfill;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BackfillMeetingLegacyFields::class)]
class BackfillMeetingLegacyFieldsTest extends TestCase {

	private const SUMMARY = 'BackfillMeetingLegacyFields: %d meeting(s) got their meeting type, %d their attendance mode or location; '
		.'%d still rely on the legacy meeting type list.';

	/**
	 * A step over a backfill that answers the given result when run.
	 *
	 * @param array{typed: int, filled: int, unmatched: array<int, string>} $result The backfill's counts.
	 * @param boolean                                                      $runs   Whether the backfill is expected to run.
	 *
	 * @return BackfillMeetingLegacyFields
	 */
	private function stepAnswering(array $result, bool $runs=true): BackfillMeetingLegacyFields {
		$backfill = $this->createMock(type: MeetingLegacyFieldsBackfill::class);
		$calls = $this->once();
		if ($runs === false) {
			$calls = $this->never();
		}

		$backfill->expects($calls)->method('fill')->willReturn($result);

		return new BackfillMeetingLegacyFields(backfill: $backfill);
	}//end stepAnswering()

	/**
	 * An output that records its info and warning lines into the given store.
	 *
	 * @param ArrayObject $lines The store, keyed by level.
	 *
	 * @return IOutput
	 */
	private function recordingOutput(ArrayObject $lines): IOutput {
		$lines->exchangeArray(array: ['info' => [], 'warning' => []]);
		$output = $this->createMock(type: IOutput::class);
		foreach (['info', 'warning'] as $level) {
			$output->method($level)->willReturnCallback(
				static function (mixed $message) use ($lines, $level): void {
					$lines[$level] = array_merge($lines[$level], [(string) $message]);
				}
			);
		}

		return $output;
	}//end recordingOutput()

	/**
	 * The step names itself for the upgrade output.
	 *
	 * @return void
	 */
	public function testItNamesItselfForTheUpgradeOutput(): void {
		$step = $this->stepAnswering(result: ['typed' => 0, 'filled' => 0, 'unmatched' => []], runs: false);

		self::assertSame(expected: 'Move the legacy meeting type and attendance fields', actual: $step->getName());
	}//end testItNamesItselfForTheUpgradeOutput()

	/**
	 * The summary line carries the backfill's typed, filled and unmatched counts.
	 *
	 * @return void
	 */
	public function testItReportsWhatTheBackfillMoved(): void {
		$lines = new ArrayObject();
		$step  = $this->stepAnswering(result: ['typed' => 4, 'filled' => 2, 'unmatched' => ['m-9: Board']]);

		$step->run(output: $this->recordingOutput(lines: $lines));

		self::assertSame(expected: [sprintf(self::SUMMARY, 4, 2, 1)], actual: $lines['info']);
	}//end testItReportsWhatTheBackfillMoved()

	/**
	 * Each meeting whose legacy type matched no meeting type gets its own warning.
	 *
	 * @return void
	 */
	public function testItWarnsOncePerMeetingWhoseTypeMatchedNothing(): void {
		$lines = new ArrayObject();
		$step  = $this->stepAnswering(result: ['typed' => 0, 'filled' => 0, 'unmatched' => ['m-1: Board', 'm-2: Council']]);

		$step->run(output: $this->recordingOutput(lines: $lines));

		self::assertSame(
			expected: [
				'BackfillMeetingLegacyFields: no meeting type of its body matches m-1: Board',
				'BackfillMeetingLegacyFields: no meeting type of its body matches m-2: Council',
			],
			actual: $lines['warning']
		);
	}//end testItWarnsOncePerMeetingWhoseTypeMatchedNothing()

	/**
	 * A run that moved nothing still reports zeros, so it does not read as success, and warns about nothing.
	 *
	 * @return void
	 */
	public function testARunThatMovedNothingStillSaysSoAndWarnsAboutNothing(): void {
		$lines = new ArrayObject();
		$step  = $this->stepAnswering(result: ['typed' => 0, 'filled' => 0, 'unmatched' => []]);

		$step->run(output: $this->recordingOutput(lines: $lines));

		self::assertSame(expected: [sprintf(self::SUMMARY, 0, 0, 0)], actual: $lines['info']);
		self::assertSame(expected: [], actual: $lines['warning']);
	}//end testARunThatMovedNothingStillSaysSoAndWarnsAboutNothing()
}//end class
