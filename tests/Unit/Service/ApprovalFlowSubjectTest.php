<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowSubject;
use PHPUnit\Framework\TestCase;

/**
 * Which route fields a run's subject declares.
 *
 * @covers \OCA\Decidiq\Service\ApprovalFlowSubject
 *
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
 */
class ApprovalFlowSubjectTest extends TestCase {

	/**
	 * A decision declares every route field and is the decision subject.
	 */
	public function testADecisionDeclaresEveryRouteField(): void {
		$subject = ApprovalFlowSubject::decision();

		$this->assertSame('decidiq', $subject->register);
		$this->assertSame('decision', $subject->schema);
		$this->assertSame(['approvalRouteStatus', 'approvalCurrentOrder'], $subject->routeFields);
		$this->assertTrue($subject->isDecision());
	}//end testADecisionDeclaresEveryRouteField()

	/**
	 * The declared route fields keep their own order, whatever order the schema lists them in, and nothing else counts.
	 */
	public function testOnlyRouteFieldsCountInTheirOwnOrder(): void {
		$subject = new ApprovalFlowSubject('decidiq', 'motion', ['title', 'approvalCurrentOrder', 'approvalRouteStatus']);

		$this->assertSame(['approvalRouteStatus', 'approvalCurrentOrder'], $subject->routeFields);
		$this->assertFalse($subject->isDecision(), 'a motion is not the decision subject');
	}//end testOnlyRouteFieldsCountInTheirOwnOrder()

	/**
	 * A decision schema that lacks a route field is not the shape every earlier flow had.
	 */
	public function testADecisionWithoutEveryRouteFieldIsNotTheDecisionShape(): void {
		$this->assertFalse((new ApprovalFlowSubject('decidiq', 'decision', ['approvalRouteStatus']))->isDecision());
	}//end testADecisionWithoutEveryRouteFieldIsNotTheDecisionShape()

	/**
	 * Writable values are cut to the declared fields; with none declared nothing is writable.
	 */
	public function testWritableKeepsOnlyDeclaredFields(): void {
		$values = ['approvalRouteStatus' => 'running', 'approvalCurrentOrder' => 2];

		$this->assertSame(['approvalRouteStatus' => 'running'], (new ApprovalFlowSubject('a', 'b', ['approvalRouteStatus']))->writable($values));
		$this->assertSame([], (new ApprovalFlowSubject('a', 'b', []))->writable($values));
		$this->assertSame($values, ApprovalFlowSubject::decision()->writable($values));
	}//end testWritableKeepsOnlyDeclaredFields()
}//end class
