<?php

/**
 * Tests for the rules that refuse a read ORI meeting or vote.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-ori-adoption/specs/ori-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Ori;

use OCA\Decidiq\Service\Ori\OriRecordRefusal;
use PHPUnit\Framework\TestCase;

/**
 * A meeting or vote is refused with the first problem it has, and admitted when it has none.
 */
final class OriRecordRefusalTest extends TestCase {

	/**
	 * A meeting with a type, a status and a start date is admitted.
	 *
	 * @return void
	 */
	public function testACompleteMeetingIsAdmitted(): void {
		self::assertNull((new OriRecordRefusal())->ofMeeting(meeting: self::meeting()));
	}//end testACompleteMeetingIsAdmitted()

	/**
	 * Each missing meeting field is named in the refusal.
	 *
	 * @return void
	 */
	public function testAMeetingIsRefusedForEachMissingField(): void {
		self::assertSame('unknown type "Raad?"', (new OriRecordRefusal())->ofMeeting(meeting: ['meetingType' => null] + self::meeting()));
		self::assertSame('unknown status "Afgelast?"', (new OriRecordRefusal())->ofMeeting(meeting: ['lifecycle' => null] + self::meeting()));
		self::assertSame('has no start date', (new OriRecordRefusal())->ofMeeting(meeting: ['scheduledDate' => null] + self::meeting()));
	}//end testAMeetingIsRefusedForEachMissingField()

	/**
	 * A vote on a resolved item with a known type and result is admitted, also without a result.
	 *
	 * @return void
	 */
	public function testAKnownVoteOnAnItemIsAdmitted(): void {
		self::assertNull((new OriRecordRefusal())->ofVote(vote: self::vote(), item: 'item-1'));
		self::assertNull((new OriRecordRefusal())->ofVote(vote: ['outcome' => null, 'resultSource' => null] + self::vote(), item: 'item-1'));
	}//end testAKnownVoteOnAnItemIsAdmitted()

	/**
	 * A vote is refused for a missing item, an unknown type or an unknown result.
	 *
	 * @return void
	 */
	public function testAVoteIsRefusedForEachProblem(): void {
		self::assertSame('agenda item "src-item" does not exist', (new OriRecordRefusal())->ofVote(vote: self::vote(), item: null));
		self::assertSame('unknown type "Motie?"', (new OriRecordRefusal())->ofVote(vote: ['decisionType' => null] + self::vote(), item: 'item-1'));
		self::assertSame('unknown result "Gelijk?"', (new OriRecordRefusal())->ofVote(vote: ['outcome' => null] + self::vote(), item: 'item-1'));
	}//end testAVoteIsRefusedForEachProblem()

	/**
	 * A read meeting with every field the import needs.
	 *
	 * @return array<string, mixed>
	 */
	private static function meeting(): array {
		return [
			'meetingType'   => 'council',
			'typeSource'    => 'Raad?',
			'lifecycle'     => 'held',
			'statusSource'  => 'Afgelast?',
			'scheduledDate' => '2026-01-01',
		];
	}//end meeting()

	/**
	 * A read vote with a known type and result.
	 *
	 * @return array<string, mixed>
	 */
	private static function vote(): array {
		return [
			'agendaItem'   => 'src-item',
			'decisionType' => 'motion',
			'typeSource'   => 'Motie?',
			'outcome'      => 'adopted',
			'resultSource' => 'Gelijk?',
		];
	}//end vote()
}//end class
