<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VotingHistoryRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The per-round rows of a member's voting history and their CSV.
 */
#[CoversClass(VotingHistoryRows::class)]
class VotingHistoryRowsTest extends TestCase {

	private VotingHistoryRows $rows;

	protected function setUp(): void {
		parent::setUp();
		$this->rows = new VotingHistoryRows();

	}//end setUp()

	/**
	 * A plain vote becomes a row without a delegator.
	 *
	 * @return void
	 */
	public function testARowCarriesTheRoundMotionAndVote(): void {
		$row = $this->rows->row(
			round: ['closedAt' => '2026-03-01'],
			motion: ['id' => 'm1', 'title' => 'Budget', 'motionType' => 'standard'],
			vote: ['value' => 'for', 'isProxy' => false, 'relations' => [['type' => 'delegator', 'name' => 'Not shown']]]
		);

		$this->assertSame(
			['round_date' => '2026-03-01', 'motion_title' => 'Budget', 'motion_type' => 'standard', 'vote_value' => 'for', 'is_proxy' => false, 'delegator_name' => '', 'motion_id' => 'm1'],
			$row
		);

	}//end testARowCarriesTheRoundMotionAndVote()

	/**
	 * A proxy ballot names the delegator of its relation.
	 *
	 * @return void
	 */
	public function testAProxyVoteNamesItsDelegator(): void {
		$row = $this->rows->row(
			round: ['closedAt' => '2026-03-01'],
			motion: ['uuid' => 'm2', 'title' => 'Roads'],
			vote: ['value' => 'abstain', 'isProxy' => true, 'relations' => [['type' => 'other'], ['type' => 'delegator', 'name' => 'Sanne Mulder']]]
		);

		$this->assertTrue($row['is_proxy']);
		$this->assertSame('Sanne Mulder', $row['delegator_name']);
		$this->assertSame('m2', $row['motion_id']);

	}//end testAProxyVoteNamesItsDelegator()

	/**
	 * Rows sort by round date, newest first.
	 *
	 * @return void
	 */
	public function testRowsAreOrderedNewestRoundFirst(): void {
		$sorted = $this->rows->newestFirst(rows: [['round_date' => '2026-01-01'], ['round_date' => '2026-03-01'], ['round_date' => '2026-02-01']]);

		$this->assertSame(['2026-03-01', '2026-02-01', '2026-01-01'], array_column($sorted, 'round_date'));

	}//end testRowsAreOrderedNewestRoundFirst()

	/**
	 * The CSV has the header, writes booleans as words and quotes what needs it.
	 *
	 * @return void
	 */
	public function testTheCsvHasTheSixColumnsAndQuotesWhatNeedsIt(): void {
		$csv = $this->rows->toCsv(
			rows: [
				['round_date' => '2026-03-01', 'motion_title' => 'Budget, "final"', 'motion_type' => 'standard', 'vote_value' => 'for', 'is_proxy' => true, 'delegator_name' => 'Sanne'],
			]
		);

		$this->assertSame(
			"round_date,motion_title,motion_type,vote_value,is_proxy,delegator_name\r\n2026-03-01,\"Budget, \"\"final\"\"\",standard,for,true,Sanne\r\n",
			$csv
		);

	}//end testTheCsvHasTheSixColumnsAndQuotesWhatNeedsIt()

	/**
	 * A title that starts like a spreadsheet formula is written as text.
	 *
	 * @return void
	 */
	public function testAFormulaShapedTitleIsDefused(): void {
		$csv = $this->rows->toCsv(rows: [['round_date' => '2026-03-01', 'motion_title' => '=SUM(A1)', 'motion_type' => '', 'vote_value' => 'for', 'is_proxy' => false, 'delegator_name' => '']]);

		$this->assertStringContainsString("2026-03-01,'=SUM(A1),,for,false,", $csv);

	}//end testAFormulaShapedTitleIsDefused()

	/**
	 * A title that starts with a tab or a carriage return is written as text as well.
	 *
	 * @return void
	 */
	public function testATabOrCarriageReturnTitleIsDefused(): void {
		$row = ['round_date' => '2026-03-01', 'motion_title' => "\t=1", 'motion_type' => '', 'vote_value' => 'for', 'is_proxy' => false, 'delegator_name' => ''];

		$this->assertStringContainsString("2026-03-01,'\t=1,,for,false,", $this->rows->toCsv(rows: [$row]));

		$row['motion_title'] = "\r=1";
		$this->assertStringContainsString("2026-03-01,\"'\r=1\",,for,false,", $this->rows->toCsv(rows: [$row]));

	}//end testATabOrCarriageReturnTitleIsDefused()

	/**
	 * With no rows the CSV is the header alone.
	 *
	 * @return void
	 */
	public function testNoRowsGiveTheHeaderOnly(): void {
		$this->assertSame("round_date,motion_title,motion_type,vote_value,is_proxy,delegator_name\r\n", $this->rows->toCsv(rows: []));

	}//end testNoRowsGiveTheHeaderOnly()

}//end class
