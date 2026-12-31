<?php

/**
 * Unit tests for ApprovalRouteStepMapper: shaping route steps into stage fields.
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
 * @spec openspec/specs/parafering-route-runtime/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalRouteStepMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ApprovalRouteStepMapper.
 *
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */
#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteStepMapper::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalNomination::class)]
class ApprovalRouteStepMapperCoverageTest extends TestCase {

	/**
	 * The mapper under test.
	 *
	 * @var ApprovalRouteStepMapper
	 */
	private ApprovalRouteStepMapper $mapper;

	/**
	 * Build the mapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = new ApprovalRouteStepMapper();
	}//end setUp()

	/**
	 * Non-array nominations are dropped and the nomination keys are stripped.
	 *
	 * @return void
	 */
	public function testWithNominationsIgnoresNonArrayNominations(): void {
		$route = [
			'name'                                 => 'R',
			'steps'                                => [['stageType' => 'advice', 'order' => 1, 'actor' => 'a']],
			ApprovalRouteStepMapper::NOMINATIONS   => 'not-an-array',
			ApprovalRouteStepMapper::NOMINATED_BY  => 'alice',
		];

		$result = $this->mapper->withNominations($route);

		$this->assertArrayNotHasKey(ApprovalRouteStepMapper::NOMINATIONS, $result);
		$this->assertArrayNotHasKey(ApprovalRouteStepMapper::NOMINATED_BY, $result);
		$this->assertSame('R', $result['name']);
		$this->assertSame([['stageType' => 'advice', 'order' => 1, 'actor' => 'a']], $result['steps']);
	}//end testWithNominationsIgnoresNonArrayNominations()

	/**
	 * Steps are filtered to those with a stage type and sorted by order.
	 *
	 * @return void
	 */
	public function testOrderedStepsFiltersAndSorts(): void {
		$route = [
			'steps' => [
				['stageType' => 'sign', 'order' => 3],
				'junk',
				['order' => 1],
				['stageType' => 'advice', 'order' => 1],
				['stageType' => 'endorse'],
			],
		];

		$this->assertSame(
			[
				['stageType' => 'endorse'],
				['stageType' => 'advice', 'order' => 1],
				['stageType' => 'sign', 'order' => 3],
			],
			$this->mapper->orderedSteps($route)
		);
	}//end testOrderedStepsFiltersAndSorts()

	/**
	 * Steps stored as JSON are decoded first.
	 *
	 * @return void
	 */
	public function testOrderedStepsDecodesJson(): void {
		$route = ['steps' => json_encode([['stageType' => 'b', 'order' => 2], ['stageType' => 'a', 'order' => 1]])];

		$this->assertSame(
			[['stageType' => 'a', 'order' => 1], ['stageType' => 'b', 'order' => 2]],
			$this->mapper->orderedSteps($route)
		);
	}//end testOrderedStepsDecodesJson()

	/**
	 * Undecodable JSON and non-array steps yield no steps.
	 *
	 * @return void
	 */
	public function testOrderedStepsRejectsInvalidSteps(): void {
		$this->assertSame([], $this->mapper->orderedSteps(['steps' => '{not json']));
		$this->assertSame([], $this->mapper->orderedSteps(['steps' => '"a string"']));
		$this->assertSame([], $this->mapper->orderedSteps(['steps' => 42]));
		$this->assertSame([], $this->mapper->orderedSteps([]));
	}//end testOrderedStepsRejectsInvalidSteps()

	/**
	 * A declared order wins; otherwise the position plus one.
	 *
	 * @return void
	 */
	public function testSequenceOf(): void {
		$this->assertSame(5, $this->mapper->sequenceOf(['order' => 5], 0));
		$this->assertSame(3, $this->mapper->sequenceOf([], 2));
		$this->assertSame(1, $this->mapper->sequenceOf(['order' => 0], 0));
	}//end testSequenceOf()

	/**
	 * Only a body actor is recorded as a body.
	 *
	 * @return void
	 */
	public function testDecisionMakerType(): void {
		$this->assertSame('body', $this->mapper->decisionMakerType(['actorType' => 'body']));
		$this->assertSame('person', $this->mapper->decisionMakerType(['actorType' => 'person']));
		$this->assertSame('person', $this->mapper->decisionMakerType([]));
	}//end testDecisionMakerType()

	/**
	 * The person and body fields carry the actor only for their own actor type.
	 *
	 * @return void
	 */
	public function testAssignedPersonAndBody(): void {
		$this->assertSame('alice', $this->mapper->assignedPerson(['actorType' => 'person', 'actor' => 'alice']));
		$this->assertSame('', $this->mapper->assignedPerson(['actorType' => 'person']));
		$this->assertSame('', $this->mapper->assignedPerson(['actorType' => 'role', 'actor' => 'griffier']));
		$this->assertSame('', $this->mapper->assignedPerson(['actorType' => 'body', 'actor' => 'b1']));

		$this->assertSame('b1', $this->mapper->assignedBody(['actorType' => 'body', 'actor' => 'b1']));
		$this->assertSame('', $this->mapper->assignedBody(['actorType' => 'body']));
		$this->assertSame('', $this->mapper->assignedBody(['actorType' => 'person', 'actor' => 'alice']));
		$this->assertSame('', $this->mapper->assignedBody([]));
	}//end testAssignedPersonAndBody()

	/**
	 * A declared label is trimmed; a missing one is derived from type and sequence.
	 *
	 * @return void
	 */
	public function testLabelOf(): void {
		$this->assertSame('Sign off', $this->mapper->labelOf(['label' => '  Sign off ', 'stageType' => 'sign'], 1));
		$this->assertSame('Endorsement (step 2)', $this->mapper->labelOf(['label' => '  ', 'stageType' => 'endorsement'], 2));
		$this->assertSame('Advice (step 4)', $this->mapper->labelOf(['stageType' => 'advice'], 4));
	}//end testLabelOf()

	/**
	 * Only the first sequence starts active.
	 *
	 * @return void
	 */
	public function testInitialStatus(): void {
		$this->assertSame('active', $this->mapper->initialStatus(1, 1));
		$this->assertSame('pending', $this->mapper->initialStatus(2, 1));
	}//end testInitialStatus()

	/**
	 * Declared fields are copied: strings trimmed, numbers cast, basis cleaned, empty dropped.
	 *
	 * @return void
	 */
	public function testDeclaredStepFields(): void {
		$fields = $this->mapper->declaredStepFields(
			[
				'actorRule'          => ' chair ',
				'onSilence'          => '',
				'thresholdKind'      => 'majority',
				'askSubstituteAfter' => '3',
				'thresholdValue'     => 0.5,
				'approvalBasis'      => [' title ', '', 'body'],
				'dueAt'              => ' 2026-12-31 ',
				'ignored'            => 'x',
			]
		);

		$this->assertSame(
			[
				'actorRule'          => 'chair',
				'thresholdKind'      => 'majority',
				'askSubstituteAfter' => 3.0,
				'thresholdValue'     => 0.5,
				'approvalBasis'      => ['title', 'body'],
				'dueAt'              => '2026-12-31',
			],
			$fields
		);
	}//end testDeclaredStepFields()

	/**
	 * An empty basis, a non-numeric number and no due date write nothing.
	 *
	 * @return void
	 */
	public function testDeclaredStepFieldsDropsEmptyValues(): void {
		$this->assertSame(
			[],
			$this->mapper->declaredStepFields(['approvalBasis' => [], 'thresholdValue' => 'lots', 'dueAt' => '  '])
		);
		$this->assertSame(['approvalBasis' => []], $this->mapper->declaredStepFields(['approvalBasis' => ['  ']]));
	}//end testDeclaredStepFieldsDropsEmptyValues()

	/**
	 * The actors are returned trimmed in step order, skipping empty and non-array steps.
	 *
	 * @return void
	 */
	public function testActorsOf(): void {
		$route = [
			'steps' => [
				['order' => 3, 'actor' => ' carol '],
				'junk',
				['order' => 1, 'actor' => 'alice'],
				['order' => 2, 'actor' => '  '],
				['order' => 2, 'actor' => 'bob'],
			],
		];

		$this->assertSame(['alice', 'bob', 'carol'], $this->mapper->actorsOf($route));
	}//end testActorsOf()

	/**
	 * A route without array steps names nobody.
	 *
	 * @return void
	 */
	public function testActorsOfWithoutSteps(): void {
		$this->assertSame([], $this->mapper->actorsOf(['steps' => 'nope']));
		$this->assertSame([], $this->mapper->actorsOf([]));
	}//end testActorsOfWithoutSteps()

}//end class
