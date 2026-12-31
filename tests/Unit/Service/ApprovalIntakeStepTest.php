<?php

/**
 * The intake step shaping and wiring in isolation: an intake step's task
 * offers the two verdicts with a required ground, the admissible verdict
 * walks on along the approve edge, the inadmissible one ends the run at
 * intake, and the verdict is written only where the subject declares it.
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

use OCA\Decidiq\Service\ApprovalFlowSubject;
use OCA\Decidiq\Service\ApprovalIntakeStep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\ApprovalIntakeStep::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowSubject::class)]
class ApprovalIntakeStepTest extends TestCase {

	/**
	 * The step under test.
	 *
	 * @var ApprovalIntakeStep
	 */
	private ApprovalIntakeStep $step;

	/**
	 * Build the step.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->step = new ApprovalIntakeStep();
	}//end setUp()

	/**
	 * A compiled task node.
	 *
	 * @return array<string, mixed>
	 */
	private function taskNode(): array {
		return [
			'id' => 'step-1',
			'type' => 'openregister.user-task',
			'config' => ['title' => 'Check', 'outcomeKey' => 'task1', 'outcomes' => ['approved', 'rejected']],
			'exits' => [['id' => 'approved'], ['id' => 'rejected']],
		];
	}//end taskNode()

	/**
	 * A non-intake step leaves the node as the compiler made it.
	 *
	 * @return void
	 */
	public function testShapedLeavesOtherStepsAlone(): void {
		$node = $this->taskNode();
		$this->assertSame($node, $this->step->shaped($node, ['stepKind' => 'approval']));
		$this->assertSame($node, $this->step->shaped($node, []));
	}//end testShapedLeavesOtherStepsAlone()

	/**
	 * An intake step offers the verdicts, a required ground, and conditional exits.
	 *
	 * @return void
	 */
	public function testShapedMakesAnIntakeTask(): void {
		$shaped = $this->step->shaped($this->taskNode(), ['stepKind' => 'intake']);

		$this->assertSame('Check', $shaped['config']['title']);
		$this->assertSame('task1', $shaped['config']['outcomeKey']);
		$this->assertSame(['ontvankelijk', 'niet-ontvankelijk'], $shaped['config']['outcomes']);
		$this->assertSame('fields', $shaped['config']['formKind']);
		$this->assertSame('decision', $shaped['config']['formSchema']);
		$this->assertSame(
			[['field' => 'ontvankelijkheidGround', 'required' => true, 'answer' => true]],
			$shaped['config']['formFields']
		);
		$this->assertSame(
			[
				['id' => 'niet-ontvankelijk', 'condition' => ['==' => [['var' => 'json.task1.outcome'], 'niet-ontvankelijk']]],
				['id' => 'ontvankelijk'],
			],
			$shaped['exits']
		);
		$this->assertTrue($this->step->isIntakeTask($shaped));
	}//end testShapedMakesAnIntakeTask()

	/**
	 * Only user tasks offering the inadmissible verdict count as intake tasks.
	 *
	 * @return void
	 */
	public function testIsIntakeTask(): void {
		$this->assertFalse($this->step->isIntakeTask($this->taskNode()));
		$this->assertFalse($this->step->isIntakeTask(['type' => 'openregister.merge', 'config' => ['outcomes' => ['niet-ontvankelijk']]]));
		$this->assertFalse($this->step->isIntakeTask([]));
		$this->assertTrue($this->step->isIntakeTask(['type' => 'openregister.user-task', 'config' => ['outcomes' => ['niet-ontvankelijk']]]));
	}//end testIsIntakeTask()

	/**
	 * A flow without intake tasks is returned unchanged.
	 *
	 * @return void
	 */
	public function testWiredWithoutIntakeIsUnchanged(): void {
		$document = ['nodes' => [$this->taskNode()], 'edges' => [['id' => 'e', 'from' => 'start', 'to' => 'step-1']]];
		$this->assertSame($document, $this->step->wired($document, new ApprovalFlowSubject()));
	}//end testWiredWithoutIntakeIsUnchanged()

	/**
	 * The intake task's approve edge becomes the admissible way on, its other
	 * edges go, and the inadmissible verdict ends the run at intake.
	 *
	 * @return void
	 */
	public function testWiredRoutesVerdictsOnADecision(): void {
		$intake   = $this->step->shaped($this->taskNode(), ['stepKind' => 'intake']);
		$document = [
			'nodes' => [$intake, ['id' => 'step-2', 'type' => 'openregister.user-task', 'config' => []]],
			'edges' => [
				['id' => 'start>step-1', 'from' => 'start', 'to' => 'step-1'],
				['id' => 'a', 'from' => 'step-1', 'to' => 'step-2', 'fromExit' => 'approved'],
				['id' => 'r', 'from' => 'step-1', 'to' => 'rejected-end', 'fromExit' => 'rejected'],
				['id' => 'x', 'from' => 'step-1', 'to' => 'other'],
			],
		];

		$wired = $this->step->wired($document, new ApprovalFlowSubject());

		$this->assertSame(
			[
				['id' => 'start>step-1', 'from' => 'start', 'to' => 'step-1'],
				['id' => 'step-1>step-1-ontvankelijk:ontvankelijk', 'from' => 'step-1', 'to' => 'step-1-ontvankelijk', 'fromExit' => 'ontvankelijk'],
				['id' => 'step-1>step-1-niet-ontvankelijk:niet-ontvankelijk', 'from' => 'step-1', 'to' => 'step-1-niet-ontvankelijk', 'fromExit' => 'niet-ontvankelijk'],
				['id' => 'step-1-ontvankelijk>step-2', 'from' => 'step-1-ontvankelijk', 'to' => 'step-2'],
				['id' => 'step-1-niet-ontvankelijk>route-ended-at-intake', 'from' => 'step-1-niet-ontvankelijk', 'to' => 'route-ended-at-intake'],
				['id' => 'route-ended-at-intake>end-ended-at-intake', 'from' => 'route-ended-at-intake', 'to' => 'end-ended-at-intake'],
			],
			$wired['edges']
		);

		$nodes = array_column($wired['nodes'], null, 'id');
		$this->assertCount(6, $nodes);

		$admitted = $nodes['step-1-ontvankelijk'];
		$this->assertSame('openregister.object-write', $admitted['type']);
		$this->assertSame('omit', $admitted['config']['onMissing']);
		$this->assertSame(
			[
				'ontvankelijkheid' => 'ontvankelijk',
				'ontvankelijkheidGround' => '{{task1.answers.ontvankelijkheidGround}}',
				'ontvankelijkheidDecidedBy' => '{{task1.completedBy}}',
			],
			$admitted['config']['fields']
		);
		$this->assertSame('niet-ontvankelijk', $nodes['step-1-niet-ontvankelijk']['config']['fields']['ontvankelijkheid']);

		$this->assertSame(
			['approvalRouteStatus' => ApprovalIntakeStep::STATUS_ENDED_AT_INTAKE, 'approvalCurrentOrder' => null],
			$nodes['route-ended-at-intake']['config']['fields']
		);
		$this->assertSame(['id' => 'end-ended-at-intake', 'type' => 'openregister.end', 'config' => []], $nodes['end-ended-at-intake']);
	}//end testWiredRoutesVerdictsOnADecision()

	/**
	 * A subject declaring no verdict fields gets pass-through merges, and an
	 * intake without an approve edge walks on to nowhere.
	 *
	 * @return void
	 */
	public function testWiredOnASubjectWithoutVerdictFields(): void {
		$intake   = $this->step->shaped(['id' => 'step-1', 'type' => 'openregister.user-task', 'config' => []], ['stepKind' => 'intake']);
		$document = ['nodes' => [$intake], 'edges' => []];
		$subject  = new ApprovalFlowSubject(register: 'decidiq', schema: 'agenda-item', properties: ['title']);

		$wired = $this->step->wired($document, $subject);
		$nodes = array_column($wired['nodes'], null, 'id');

		$this->assertSame(['id' => 'step-1-ontvankelijk', 'type' => 'openregister.merge', 'config' => []], $nodes['step-1-ontvankelijk']);
		$this->assertSame(['id' => 'step-1-niet-ontvankelijk', 'type' => 'openregister.merge', 'config' => []], $nodes['step-1-niet-ontvankelijk']);
		$this->assertSame('openregister.merge', $nodes['route-ended-at-intake']['type']);
		$this->assertContains(['id' => 'step-1-ontvankelijk>', 'from' => 'step-1-ontvankelijk', 'to' => null], $wired['edges']);
	}//end testWiredOnASubjectWithoutVerdictFields()
}//end class
