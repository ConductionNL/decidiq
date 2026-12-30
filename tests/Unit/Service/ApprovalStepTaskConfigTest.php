<?php

/**
 * Tests: a route step's user-task config asks, offers outcomes and names its performer.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowOrder;
use OCA\Decidiq\Service\ApprovalFlowSubject;
use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use OCA\Decidiq\Service\ApprovalStepTaskConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The config of a step's user-task node.
 */
#[CoversClass(ApprovalStepTaskConfig::class)]
#[UsesClass(ApprovalFlowOrder::class)]
#[UsesClass(ApprovalRouteFlowCompiler::class)]
class ApprovalStepTaskConfigTest extends TestCase {
	/**
	 * A first step for a role asks its label, offers its stage type's verb, and has no return form.
	 *
	 * @return void
	 */
	public function testAFirstRoleStepHasItsTitleOutcomesAndRole(): void {
		$config = (new ApprovalStepTaskConfig())->forStep(
			step: ['label' => ' Legal check ', 'stageType' => 'advisory', 'actorType' => 'role', 'actor' => 'legal'],
			order: new ApprovalFlowOrder(number: 1, steps: [], next: 'order-2', earlier: []),
			outcomeKey: 'o1s1'
		);

		$this->assertSame(
			expected: [
				'title'         => 'Legal check',
				'outcomes'      => ['advised', 'rejected', 'returned'],
				'outcomeKey'    => 'o1s1',
				'advance'       => ApprovalRouteFlowCompiler::ADVANCE_IN_REQUEST,
				'candidateRole' => 'legal',
			],
			actual: $config
		);
	}//end testAFirstRoleStepHasItsTitleOutcomesAndRole()

	/**
	 * A person with a substitute is a pool of two, a deadline with a silence outcome times out, and a later step can name a return.
	 *
	 * @return void
	 */
	public function testALaterPersonStepWithSubstituteDeadlineAndReturnForm(): void {
		$config = (new ApprovalStepTaskConfig())->forStep(
			step: [
				'actorType'  => 'person',
				'actor'      => 'alice',
				'substitute' => 'bob',
				'dueAt'      => '2027-01-10T12:00:00Z',
				'onSilence'  => 'approved',
			],
			order: new ApprovalFlowOrder(number: 2, steps: [], next: 'route-approved', earlier: [1]),
			outcomeKey: 'o2s1'
		);

		$this->assertSame(expected: 'Step 2', actual: $config['title']);
		$this->assertSame(expected: ['approved', 'rejected', 'returned'], actual: $config['outcomes']);
		$this->assertSame(expected: ['alice', 'bob'], actual: $config['candidateUsers']);
		$this->assertArrayNotHasKey(key: 'assignee', array: $config);
		$this->assertSame(expected: '2027-01-10T12:00:00Z', actual: $config['dueAt']);
		$this->assertSame(expected: '2027-01-10T12:00:00Z', actual: $config['expiresAt']);
		$this->assertSame(expected: 'approved', actual: $config['onTimeout']);
		$this->assertSame(expected: ApprovalFlowSubject::DECISION_SCHEMA, actual: $config['formSchema']);
		$this->assertSame(
			expected: [['field' => ApprovalRouteFlowCompiler::RETURN_TO_ANSWER, 'required' => false, 'answer' => true]],
			actual: $config['formFields']
		);
	}//end testALaterPersonStepWithSubstituteDeadlineAndReturnForm()

	/**
	 * A person without a substitute is the assignee, and silence without a deadline sets no timeout.
	 *
	 * @return void
	 */
	public function testAPersonAloneIsTheAssigneeAndSilenceNeedsADeadline(): void {
		$config = (new ApprovalStepTaskConfig())->forStep(
			step: ['stageType' => 'endorsement', 'actorType' => 'person', 'actor' => 'alice', 'substitute' => 'alice', 'onSilence' => 'approved'],
			order: new ApprovalFlowOrder(number: 1, steps: [], next: 'route-approved', earlier: []),
			outcomeKey: 'o1s1'
		);

		$this->assertSame(expected: 'alice', actual: $config['assignee']);
		$this->assertSame(expected: 'endorsed', actual: $config['outcomes'][0]);
		$this->assertArrayNotHasKey(key: 'onTimeout', array: $config);
		$this->assertArrayNotHasKey(key: 'expiresAt', array: $config);
	}//end testAPersonAloneIsTheAssigneeAndSilenceNeedsADeadline()
}//end class
