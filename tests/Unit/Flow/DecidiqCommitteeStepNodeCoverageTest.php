<?php

/**
 * Unit tests for the descriptors and refusals of DecidiqCommitteeStepNode.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Flow;

use OCA\Decidiq\Flow\DecidiqCommitteeStepNode;
use OCA\Decidiq\Service\CommitteeMeetingAgenda;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCP\IL10N;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use UnexpectedValueException;

/**
 * Descriptors, config validation, the missing slot and subject, the title fallback and the heartbeat floor.
 */
#[CoversClass(\OCA\Decidiq\Flow\DecidiqCommitteeStepNode::class)]
#[UsesClass(\OCA\Decidiq\Service\CommitteeMeetingAgenda::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRef::class)]
class DecidiqCommitteeStepNodeCoverageTest extends TestCase {

	private const CONFIG = ['committeeBody' => 'body-ruimte', 'title' => 'Commissie Ruimte', 'outcomeKey' => 'step_2_1'];

	/**
	 * The committee agenda.
	 *
	 * @var CommitteeMeetingAgenda&MockObject
	 */
	private CommitteeMeetingAgenda&MockObject $agenda;

	/**
	 * Node under test.
	 *
	 * @var DecidiqCommitteeStepNode
	 */
	private DecidiqCommitteeStepNode $node;

	/**
	 * Build the node with a marking l10n.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->agenda = $this->createMock(CommitteeMeetingAgenda::class);
		$l10n         = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => '[' . $text . ']');
		$this->node = new DecidiqCommitteeStepNode($this->agenda, $l10n, new NullLogger());
	}//end setUp()

	/**
	 * An empty resume slot for the node.
	 *
	 * @return FlowNodeResumeState
	 */
	private static function slot(): FlowNodeResumeState {
		return (new FlowResumeState([]))->forNode('step-2-1');
	}//end slot()

	/**
	 * The node describes itself, translated, and offers itself to admins and users only.
	 *
	 * @return void
	 */
	public function testDescriptors(): void {
		$this->assertSame('decidiq.committee-step', $this->node->getId());
		$this->assertSame('[Committee step]', $this->node->getDisplayName());
		$this->assertStringStartsWith('[Put the item on the committee', $this->node->getDescription());
		$this->assertSame('account-group', $this->node->getIcon());
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_ADMIN));
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_USER));
		$this->assertFalse($this->node->isAvailableForScope(99));
		$this->assertSame(['committeeBody', 'title', 'outcomeKey', 'heartbeatMinutes'], $this->node->configKeys());
	}//end testDescriptors()

	/**
	 * A config without a committee is refused.
	 *
	 * @return void
	 */
	public function testConfigNeedsACommittee(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('[Name the committee whose meeting decides this step.]');

		$this->node->validateConfig(['outcomeKey' => 'k', 'committeeBody' => ['id' => ' ']]);
	}//end testConfigNeedsACommittee()

	/**
	 * A config without an outcome key is refused.
	 *
	 * @return void
	 */
	public function testConfigNeedsAnOutcomeKey(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('[Name the key the committee\'s outcome is written under.]');

		$this->node->validateConfig(['committeeBody' => 'body', 'outcomeKey' => '  ']);
	}//end testConfigNeedsAnOutcomeKey()

	/**
	 * Without a resume slot the node refuses to run.
	 *
	 * @return void
	 */
	public function testExecuteNeedsAResumeSlot(): void {
		$this->agenda->expects(self::never())->method('placeOn');
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('decidiq.committee-step requires a node resume slot');

		$this->node->execute(new FlowNodeCall(items: [], config: self::CONFIG, context: []));
	}//end testExecuteNeedsAResumeSlot()

	/**
	 * Without a subject there is nothing to put on the agenda.
	 *
	 * @return void
	 */
	public function testExecuteNeedsASubject(): void {
		$this->agenda->expects(self::never())->method('nextMeeting');
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('decidiq.committee-step had no subject to put on the agenda');

		$this->node->execute(new FlowNodeCall(items: ['not an item'], config: self::CONFIG, context: [FlowNodeResumeState::CONTEXT_KEY => self::slot()]));
	}//end testExecuteNeedsASubject()

	/**
	 * An untitled subject is placed under the step's title, and a too-short heartbeat is raised to the floor.
	 *
	 * @return void
	 */
	public function testUntitledSubjectTakesTheStepTitleAndHeartbeatHasAFloor(): void {
		$this->agenda->method('nextMeeting')->willReturn(['id' => 'meeting-9']);
		$this->agenda->expects(self::once())->method('placeOn')
			->with(['id' => 'meeting-9'], 'Commissie Ruimte', 'Commissie Ruimte')
			->willReturn(['@self' => ['id' => 'item-7']]);
		$slot   = self::slot();
		$config = self::CONFIG + ['heartbeatMinutes' => 1];
		$before = new \DateTime();

		try {
			$this->node->execute(new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'dec-1']]]], config: $config, context: [FlowNodeResumeState::CONTEXT_KEY => $slot]));
			$this->fail('The step must wait for the committee.');
		} catch (FlowSuspension $waiting) {
			$minutes = ($waiting->getResumeAt()->getTimestamp() - $before->getTimestamp()) / 60;
			$this->assertGreaterThanOrEqual(14.9, $minutes);
			$this->assertLessThan(16, $minutes);
		}

		$this->assertSame('item-7', $slot->get('agendaItem'));
		$this->assertSame('dec-1', $slot->get('subject'));
	}//end testUntitledSubjectTakesTheStepTitleAndHeartbeatHasAFloor()

}//end class
