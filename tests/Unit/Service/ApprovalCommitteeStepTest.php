<?php

/**
 * Unit tests for ApprovalCommitteeStep: a route step of kind committee that
 * names its body turns its task node into a committee-step node, and any
 * other step leaves the node as it was.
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
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalCommitteeStep;
use PHPUnit\Framework\TestCase;

final class ApprovalCommitteeStepTest extends TestCase {

	/**
	 * A task node as the route compiler gives it.
	 *
	 * @return array<string, mixed>
	 */
	private function taskNode(): array {
		return [
			'id'      => 'step-2',
			'type'    => 'task',
			'label'   => 'Committee review',
			'config'  => ['title' => 'Review the proposal', 'outcomeKey' => 'step2Outcome', 'assignee' => 'alice'],
			'exits'   => ['approved' => 'next', 'rejected' => 'end'],
		];
	}//end taskNode()

	/**
	 * A committee step with a body becomes a committee-step node keeping its id, label, exits and outcome key.
	 *
	 * @return void
	 */
	public function testACommitteeStepWithABodyBecomesACommitteeNode(): void {
		$node   = $this->taskNode();
		$shaped = (new ApprovalCommitteeStep())->shaped($node, ['stepKind' => 'committee', 'committeeBody' => 'body-7']);

		$this->assertSame(ApprovalCommitteeStep::NODE_TYPE, $shaped['type']);
		$this->assertSame('decidiq.committee-step', $shaped['type']);
		$this->assertSame(
			['committeeBody' => 'body-7', 'title' => 'Review the proposal', 'outcomeKey' => 'step2Outcome'],
			$shaped['config']
		);
		$this->assertSame($node['id'], $shaped['id']);
		$this->assertSame($node['label'], $shaped['label']);
		$this->assertSame($node['exits'], $shaped['exits']);
	}//end testACommitteeStepWithABodyBecomesACommitteeNode()

	/**
	 * The body may be given as an object: its id is used.
	 *
	 * @return void
	 */
	public function testTheBodyMayBeAnObject(): void {
		$shaped = (new ApprovalCommitteeStep())->shaped(
			$this->taskNode(),
			['stepKind' => 'committee', 'committeeBody' => ['id' => 'body-9', 'name' => 'Board']]
		);

		$this->assertSame('body-9', $shaped['config']['committeeBody']);
	}//end testTheBodyMayBeAnObject()

	/**
	 * A committee step that names no body stays a task.
	 *
	 * @return void
	 */
	public function testACommitteeStepWithoutABodyStaysATask(): void {
		$node = $this->taskNode();

		$this->assertSame($node, (new ApprovalCommitteeStep())->shaped($node, ['stepKind' => 'committee']));
		$this->assertSame($node, (new ApprovalCommitteeStep())->shaped($node, ['stepKind' => 'committee', 'committeeBody' => '  ']));
	}//end testACommitteeStepWithoutABodyStaysATask()

	/**
	 * A step of another kind stays a task even when it names a body.
	 *
	 * @return void
	 */
	public function testAStepOfAnotherKindStaysATask(): void {
		$node = $this->taskNode();

		$this->assertSame($node, (new ApprovalCommitteeStep())->shaped($node, ['stepKind' => 'person', 'committeeBody' => 'body-7']));
		$this->assertSame($node, (new ApprovalCommitteeStep())->shaped($node, ['committeeBody' => 'body-7']));
	}//end testAStepOfAnotherKindStaysATask()
}//end class
