<?php

/**
 * A committee step puts the subject on the committee's next meeting and waits for its decision.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Flow;

use OCA\Decidiq\Flow\DecidiqCommitteeStepNode;
use OCA\Decidiq\Service\ApprovalCommitteeStep;
use OCA\Decidiq\Service\CommitteeMeetingAgenda;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Task 4.2 of retire-the-stage-approval-engine.
 */
class DecidiqCommitteeStepNodeTest extends TestCase {
	private const CONFIG = ['committeeBody' => 'body-ruimte', 'title' => 'Commissie Ruimte', 'outcomeKey' => 'step_2_1'];

	/**
	 * The node over a canned agenda.
	 *
	 * @param CommitteeMeetingAgenda $agenda The agenda.
	 *
	 * @return DecidiqCommitteeStepNode
	 */
	private function node(CommitteeMeetingAgenda $agenda): DecidiqCommitteeStepNode {
		return new DecidiqCommitteeStepNode($agenda, $this->createStub(IL10N::class), new NullLogger());
	}

	/**
	 * A call for the subject, with a resume slot.
	 *
	 * @param FlowNodeResumeState $resume The slot.
	 *
	 * @return FlowNodeCall
	 */
	private static function call(FlowNodeResumeState $resume): FlowNodeCall {
		return new FlowNodeCall(
			items: [['json' => ['id' => 'dec-1', 'title' => 'Bestemmingsplan Centrum']]],
			config: self::CONFIG,
			context: [FlowNodeResumeState::CONTEXT_KEY => $resume]
		);
	}

	/**
	 * A slot for the step's node.
	 *
	 * @param array<string, mixed> $values What the slot already holds.
	 *
	 * @return FlowNodeResumeState
	 */
	private static function slot(array $values = []): FlowNodeResumeState {
		return (new FlowResumeState($values === [] ? [] : ['step-2-1' => $values]))->forNode('step-2-1');
	}

	/**
	 * The first entry puts the subject on the next meeting, records the item and waits.
	 *
	 * @return void
	 */
	public function testTheFirstEntryPlacesTheSubjectAndWaits(): void {
		$agenda = $this->createMock(CommitteeMeetingAgenda::class);
		$agenda->method('nextMeeting')->with('body-ruimte')->willReturn(['id' => 'meeting-9', 'scheduledDate' => '2026-12-15T19:00:00+01:00']);
		$agenda->expects($this->once())->method('placeOn')
			->with(['id' => 'meeting-9', 'scheduledDate' => '2026-12-15T19:00:00+01:00'], 'Bestemmingsplan Centrum', 'Commissie Ruimte')
			->willReturn(['id' => 'item-4']);
		$slot = self::slot();

		try {
			$this->node($agenda)->execute(self::call($slot));
			$this->fail('The step must wait for the committee.');
		} catch (FlowSuspension $waiting) {
			$this->assertNotNull($waiting->getResumeAt());
		}

		$this->assertSame('item-4', $slot->get('agendaItem'));
		$this->assertSame('meeting-9', $slot->get('meeting'));
	}

	/**
	 * Without a meeting that takes items the step waits and tries again; nothing is placed.
	 *
	 * @return void
	 */
	public function testWithoutAMeetingTheStepWaitsAndPlacesNothing(): void {
		$agenda = $this->createMock(CommitteeMeetingAgenda::class);
		$agenda->method('nextMeeting')->willReturn(null);
		$agenda->expects($this->never())->method('placeOn');
		$slot = self::slot();

		$this->expectException(FlowSuspension::class);
		try {
			$this->node($agenda)->execute(self::call($slot));
		} finally {
			$this->assertSame('', (string)$slot->get('agendaItem', ''));
		}
	}

	/**
	 * Once placed, the committee's adoption grants the step and its rejection rejects it; undecided waits.
	 *
	 * @return void
	 */
	public function testTheCommitteesDecisionIsTheStepsOutcome(): void {
		foreach (['adopted' => 'approved', 'rejected' => 'rejected'] as $decided => $outcome) {
			$agenda = $this->createMock(CommitteeMeetingAgenda::class);
			$agenda->method('outcomeOn')->with('item-4')->willReturn($decided);
			$agenda->expects($this->never())->method('placeOn');

			$items = $this->node($agenda)->execute(self::call(self::slot(['agendaItem' => 'item-4'])));

			$this->assertSame($outcome, $items[0]['json']['step_2_1']['outcome']);
			$this->assertSame($decided, $items[0]['json']['step_2_1']['committeeOutcome']);
		}

		$agenda = $this->createMock(CommitteeMeetingAgenda::class);
		$agenda->method('outcomeOn')->willReturn('');
		$this->expectException(FlowSuspension::class);
		$this->node($agenda)->execute(self::call(self::slot(['agendaItem' => 'item-4'])));
	}

	/**
	 * The compiler turns a committee step into this node, keeping its id, outcome key and exits.
	 *
	 * @return void
	 */
	public function testACommitteeStepCompilesToTheNode(): void {
		$task = ['id' => 'step-2-1', 'type' => 'openregister.user-task', 'label' => 'Commissie Ruimte', 'config' => ['title' => 'Commissie Ruimte', 'outcomeKey' => 'step_2_1', 'candidateRole' => 'x'], 'exits' => [['id' => 'approved']]];

		$shaped = (new ApprovalCommitteeStep())->shaped(node: $task, step: ['stepKind' => 'committee', 'committeeBody' => 'body-ruimte']);

		$this->assertSame(DecidiqCommitteeStepNode::NODE_ID, $shaped['type']);
		$this->assertSame(['committeeBody' => 'body-ruimte', 'title' => 'Commissie Ruimte', 'outcomeKey' => 'step_2_1'], $shaped['config']);
		$this->assertSame($task['exits'], $shaped['exits']);
		$this->assertSame($task, (new ApprovalCommitteeStep())->shaped(node: $task, step: ['stepKind' => 'committee']));
	}

	/**
	 * The agenda reads only the item's own decision, and only an adoption or a rejection settles it.
	 *
	 * @return void
	 */
	public function testTheAgendaReadsTheItemsOwnDecision(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturn([
			['agendaItem' => 'item-other', 'outcome' => 'adopted'],
			['agendaItem' => ['id' => 'item-4'], 'outcome' => 'deferred'],
			['agendaItem' => 'item-4', 'outcome' => 'rejected'],
		]);

		$this->assertSame('rejected', (new CommitteeMeetingAgenda($store, $this->createMock(ITimeFactory::class)))->outcomeOn('item-4'));
	}
}
