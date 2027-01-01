<?php

/**
 * Tests for WrittenRoundOwnAnswer.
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
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\WrittenRoundOwnAnswer;
use OCA\Decidiq\Service\WrittenRoundStore;
use OCA\Decidiq\Tests\Unit\Support\WrittenRoundWorld;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-WRS-007-S5: the page tells a member their own answer state and the deadline.
 */
#[CoversClass(WrittenRoundOwnAnswer::class)]
#[UsesClass(WrittenRoundStore::class)]
class WrittenRoundOwnAnswerTest extends TestCase {

	/**
	 * The world the store reads.
	 *
	 * @var WrittenRoundWorld
	 */
	private WrittenRoundWorld $world;

	/**
	 * An open written round on d-1 with three members; m-1 answered twice.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->world = new WrittenRoundWorld(test: $this);
		$this->world->put('voting-round', ['id' => 'r-0', 'procedure' => 'written', 'decision' => 'd-1', 'electorate' => [], 'closedAt' => '2026-02-01T10:00:00+00:00']);
		$this->world->put(
			'voting-round',
			[
				'id' => 'r-1',
				'procedure' => 'written',
				'decision' => 'd-1',
				'electorate' => [
					['membership' => 'm-1', 'userId' => 'a'],
					['membership' => 'm-2', 'userId' => 'b'],
				],
				'votingDeadline' => '2026-03-13T16:00:00+00:00',
				'closedAt' => null,
			]
		);
		$this->world->put('vote', ['id' => 'v-1', 'votingRound' => 'r-1', 'membership' => 'm-1', 'value' => 'against', 'castAt' => '2026-03-09T11:30:00+00:00']);
		$this->world->put('vote', ['id' => 'v-2', 'votingRound' => 'r-1', 'membership' => 'm-1', 'value' => 'for', 'castAt' => '2026-03-10T08:45:00+00:00']);
	}//end setUp()

	/**
	 * The service over the world.
	 *
	 * @return WrittenRoundOwnAnswer
	 */
	private function service(): WrittenRoundOwnAnswer {
		return new WrittenRoundOwnAnswer(store: new WrittenRoundStore(objectService: $this->world->objectService()));
	}//end service()

	/**
	 * A member who answered reads their latest answer and the deadline of the open round.
	 *
	 * @return void
	 */
	public function testAMemberWhoAnsweredReadsTheirLatestAnswer(): void {
		$this->assertSame(
			['open' => true, 'inElectorate' => true, 'answered' => true, 'answer' => 'for', 'answerLabel' => 'For', 'deadline' => '2026-03-13T16:00:00+00:00'],
			$this->service()->stateFor(decisionId: 'd-1', userId: 'a')
		);
	}//end testAMemberWhoAnsweredReadsTheirLatestAnswer()

	/**
	 * A member who has not answered yet reads that, with the deadline.
	 *
	 * @return void
	 */
	public function testAMemberWhoHasNotAnsweredReadsThat(): void {
		$this->assertSame(
			['open' => true, 'inElectorate' => true, 'answered' => false, 'answer' => null, 'answerLabel' => null, 'deadline' => '2026-03-13T16:00:00+00:00'],
			$this->service()->stateFor(decisionId: 'd-1', userId: 'b')
		);
	}//end testAMemberWhoHasNotAnsweredReadsThat()

	/**
	 * Someone outside the electorate sees the round is open but has nothing to answer.
	 *
	 * @return void
	 */
	public function testSomeoneOutsideTheElectorateHasNothingToAnswer(): void {
		$state = $this->service()->stateFor(decisionId: 'd-1', userId: 'z');

		$this->assertTrue($state['open']);
		$this->assertFalse($state['inElectorate']);
		$this->assertFalse($state['answered']);
	}//end testSomeoneOutsideTheElectorateHasNothingToAnswer()

	/**
	 * A decision without an open written round reports no round.
	 *
	 * @return void
	 */
	public function testNoOpenRoundReportsNothing(): void {
		$this->assertSame(
			['open' => false, 'inElectorate' => false, 'answered' => false, 'answer' => null, 'answerLabel' => null, 'deadline' => null],
			$this->service()->stateFor(decisionId: 'd-2', userId: 'a')
		);
	}//end testNoOpenRoundReportsNothing()
}//end class
