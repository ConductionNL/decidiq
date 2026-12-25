<?php

/**
 * Unit tests for CommitteeMeetingAgenda: a committee step's meeting, agenda item and outcome.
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
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTime;
use OCA\Decidiq\Service\CommitteeMeetingAgenda;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CommitteeMeetingAgenda.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
#[CoversClass(\OCA\Decidiq\Service\CommitteeMeetingAgenda::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRef::class)]
class CommitteeMeetingAgendaTest extends TestCase {

	/**
	 * The register store.
	 *
	 * @var RegisterObjectStore&MockObject
	 */
	private RegisterObjectStore&MockObject $store;

	/**
	 * The agenda under test.
	 *
	 * @var CommitteeMeetingAgenda
	 */
	private CommitteeMeetingAgenda $agenda;

	/**
	 * Build the agenda with a clock at 2026-06-01 12:00 UTC.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(RegisterObjectStore::class);
		$clock       = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-06-01T12:00:00+00:00'));
		$this->agenda = new CommitteeMeetingAgenda(store: $this->store, timeFactory: $clock);
	}//end setUp()

	/**
	 * A blank body has no next meeting and reads nothing.
	 *
	 * @return void
	 */
	public function testNextMeetingWithoutBody(): void {
		$this->store->expects($this->never())->method('findAll');

		$this->assertNull($this->agenda->nextMeeting('  '));
	}//end testNextMeetingWithoutBody()

	/**
	 * The earliest upcoming open regular meeting is returned.
	 *
	 * @return void
	 */
	public function testNextMeetingPicksEarliestOpenMeeting(): void {
		$later  = ['id' => 'm3', 'meetingType' => 'regular', 'scheduledDate' => '2026-07-01T10:00:00+00:00'];
		$sooner = ['id' => 'm2', 'meetingType' => 'regular', 'scheduledDate' => '2026-06-10T10:00:00+00:00'];
		$this->store->expects($this->once())
			->method('findAll')
			->with('meeting', ['governanceBody' => 'b1', 'meetingType' => 'regular'])
			->willReturn(
				[
					$later,
					['id' => 'm1', 'meetingType' => 'regular', 'scheduledDate' => '2026-05-01T10:00:00+00:00'],
					['id' => 'm4', 'meetingType' => 'regular', 'scheduledDate' => '2026-06-05T10:00:00+00:00', 'lifecycle' => 'cancelled'],
					$sooner,
				]
			);

		$this->assertSame($sooner, $this->agenda->nextMeeting('b1'));
	}//end testNextMeetingPicksEarliestOpenMeeting()

	/**
	 * No open meeting means none.
	 *
	 * @return void
	 */
	public function testNextMeetingNone(): void {
		$this->store->method('findAll')->willReturn([]);

		$this->assertNull($this->agenda->nextMeeting('b1'));
	}//end testNextMeetingNone()

	/**
	 * Only regular, unclosed, dated, future meetings take items.
	 *
	 * @return void
	 */
	public function testTakesItems(): void {
		$future = '2026-06-02T10:00:00+00:00';
		$this->assertTrue($this->agenda->takesItems(['meetingType' => 'regular', 'scheduledDate' => $future]));
		$this->assertFalse($this->agenda->takesItems(['meetingType' => 'extra', 'scheduledDate' => $future]));
		$this->assertFalse($this->agenda->takesItems(['meetingType' => 'regular', 'lifecycle' => 'closed', 'scheduledDate' => $future]));
		$this->assertFalse($this->agenda->takesItems(['meetingType' => 'regular']));
		$this->assertFalse($this->agenda->takesItems(['meetingType' => 'regular', 'scheduledDate' => '2026-05-31T10:00:00+00:00']));
		$this->assertFalse($this->agenda->takesItems(['meetingType' => 'regular', 'scheduledDate' => 'not a date']));
	}//end testTakesItems()

	/**
	 * A new item is placed after the meeting's last item.
	 *
	 * @return void
	 */
	public function testPlaceOnAppendsAfterLastItem(): void {
		$this->store->expects($this->once())
			->method('findAll')
			->with('agenda-item', ['meeting' => 'm1'])
			->willReturn([['orderNumber' => 2], ['orderNumber' => 7], []]);
		$this->store->expects($this->once())
			->method('save')
			->with(
				'agenda-item',
				[
					'title'       => 'Budget',
					'description' => 'Approve the budget',
					'itemType'    => 'decision',
					'orderNumber' => 8,
					'meeting'     => 'm1',
				]
			)
			->willReturn(['id' => 'ai1']);

		$this->assertSame(['id' => 'ai1'], $this->agenda->placeOn(['id' => 'm1'], 'Budget', 'Approve the budget'));
	}//end testPlaceOnAppendsAfterLastItem()

	/**
	 * A blank item has no outcome and reads nothing.
	 *
	 * @return void
	 */
	public function testOutcomeOnWithoutItem(): void {
		$this->store->expects($this->never())->method('findAll');

		$this->assertSame('', $this->agenda->outcomeOn(' '));
	}//end testOutcomeOnWithoutItem()

	/**
	 * Only this item's settling decision counts.
	 *
	 * @return void
	 */
	public function testOutcomeOnReturnsSettlingOutcome(): void {
		$this->store->expects($this->once())
			->method('findAll')
			->with('decision', ['agendaItem' => 'ai1'])
			->willReturn(
				[
					['agendaItem' => 'other', 'outcome' => 'adopted'],
					['agendaItem' => 'ai1', 'outcome' => 'postponed'],
					['agendaItem' => ['id' => 'ai1'], 'outcome' => 'rejected'],
				]
			);

		$this->assertSame('rejected', $this->agenda->outcomeOn('ai1'));
	}//end testOutcomeOnReturnsSettlingOutcome()

	/**
	 * Without a settling decision the outcome stays open.
	 *
	 * @return void
	 */
	public function testOutcomeOnWithoutSettlingDecision(): void {
		$this->store->method('findAll')->willReturn([['agendaItem' => 'ai1', 'outcome' => 'postponed']]);

		$this->assertSame('', $this->agenda->outcomeOn('ai1'));
	}//end testOutcomeOnWithoutSettlingDecision()

	/**
	 * A reference resolves from a string, an int, an object id or its @self id.
	 *
	 * @return void
	 */
	public function testRefOf(): void {
		$this->assertSame('a', CommitteeMeetingAgenda::refOf(' a '));
		$this->assertSame('7', CommitteeMeetingAgenda::refOf(7));
		$this->assertSame('b', CommitteeMeetingAgenda::refOf(['id' => 'b']));
		$this->assertSame('c', CommitteeMeetingAgenda::refOf(['@self' => ['id' => 'c']]));
		$this->assertSame('', CommitteeMeetingAgenda::refOf(null));
		$this->assertSame('', CommitteeMeetingAgenda::refOf([]));
	}//end testRefOf()

}//end class
