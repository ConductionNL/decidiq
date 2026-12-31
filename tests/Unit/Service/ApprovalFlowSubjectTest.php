<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which route fields a run's subject declares.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
#[CoversClass(\OCA\Decidiq\Service\ApprovalFlowSubject::class)]
class ApprovalFlowSubjectTest extends TestCase {

	/**
	 * By default the subject is a decision that declares every route field, and adds nothing to a flow key.
	 *
	 * @return void
	 */
	public function testADecisionDeclaresEveryRouteField(): void {
		$subject = new ApprovalFlowSubject();

		$this->assertSame(expected: 'decidiq', actual: $subject->register);
		$this->assertSame(expected: 'decision', actual: $subject->schema);
		$this->assertSame(expected: ['approvalRouteStatus', 'approvalCurrentOrder'], actual: $subject->routeFields);
		$this->assertTrue(condition: $subject->isDecision());
		$this->assertSame(expected: '', actual: $subject->flowKeySuffix());
	}//end testADecisionDeclaresEveryRouteField()

	/**
	 * The declared route fields keep their own order, whatever order the schema lists them in, and nothing else counts.
	 *
	 * @return void
	 */
	public function testOnlyRouteFieldsCountInTheirOwnOrder(): void {
		$subject = new ApprovalFlowSubject(register: 'decidiq', schema: 'motion', properties: ['title', 'approvalCurrentOrder', 'approvalRouteStatus']);

		$this->assertSame(expected: ['approvalRouteStatus', 'approvalCurrentOrder'], actual: $subject->routeFields);
		$this->assertFalse(condition: $subject->isDecision(), message: 'a motion is not the decision subject');
		$this->assertSame(expected: ':decidiq.motion:approvalRouteStatus,approvalCurrentOrder', actual: $subject->flowKeySuffix());
	}//end testOnlyRouteFieldsCountInTheirOwnOrder()

	/**
	 * A decision schema that lacks a route field is not the shape every earlier flow had.
	 *
	 * @return void
	 */
	public function testADecisionWithoutEveryRouteFieldIsNotTheDecisionShape(): void {
		$subject = new ApprovalFlowSubject(register: 'decidiq', schema: 'decision', properties: ['approvalRouteStatus']);

		$this->assertFalse(condition: $subject->isDecision());
	}//end testADecisionWithoutEveryRouteFieldIsNotTheDecisionShape()

	/**
	 * Writable values are cut to the declared fields; with none declared nothing is writable.
	 *
	 * @return void
	 */
	public function testWritableKeepsOnlyDeclaredFields(): void {
		$values = ['approvalRouteStatus' => 'running', 'approvalCurrentOrder' => 2];
		$status = new ApprovalFlowSubject(register: 'a', schema: 'b', properties: ['approvalRouteStatus']);
		$none   = new ApprovalFlowSubject(register: 'a', schema: 'b', properties: []);

		$this->assertSame(expected: ['approvalRouteStatus' => 'running'], actual: $status->writable(values: $values));
		$this->assertSame(expected: [], actual: $none->writable(values: $values));
		$this->assertSame(expected: $values, actual: (new ApprovalFlowSubject())->writable(values: $values));
	}//end testWritableKeepsOnlyDeclaredFields()

	/**
	 * A subject declaring no route field gets a pass-through merge node instead of a write.
	 *
	 * @return void
	 */
	public function testASubjectWithoutRouteFieldsGetsAPassThroughNode(): void {
		$none = new ApprovalFlowSubject(register: 'a', schema: 'b', properties: []);

		$this->assertSame(
			expected: ['id' => 'write-1', 'type' => \OCA\Decidiq\Service\ApprovalRouteFlowCompiler::TYPE_MERGE, 'config' => []],
			actual: $none->routeWriteNode(id: 'write-1', values: ['approvalRouteStatus' => 'running'])
		);
	}//end testASubjectWithoutRouteFieldsGetsAPassThroughNode()
}//end class
