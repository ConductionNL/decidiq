<?php

/**
 * Unit tests for RouteActionRules.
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
 * @spec openspec/specs/approval-route-events/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use OCA\Decidiq\Service\RouteActionRules;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RouteActionRulesTest extends TestCase {

	private RouteActionRules $rules;

	protected function setUp(): void {
		$this->rules = new RouteActionRules();

	}//end setUp()

	public function testNamesMatchesTheAssignedPerson(): void {
		$this->assertTrue($this->rules->names(step: ['assignedPerson' => 'anna'], actor: 'anna'));
		$this->assertFalse($this->rules->names(step: ['assignedPerson' => 'anna'], actor: 'bram'));

	}//end testNamesMatchesTheAssignedPerson()

	public function testNamesMatchesACandidateUser(): void {
		$step = ['candidates' => ['anna', 'bram']];

		$this->assertTrue($this->rules->names(step: $step, actor: 'bram'));
		$this->assertFalse($this->rules->names(step: $step, actor: 'chris'));

	}//end testNamesMatchesACandidateUser()

	public function testNamesNeverMatchesAnEmptyActor(): void {
		$this->assertFalse($this->rules->names(step: ['assignedPerson' => ''], actor: ''));

	}//end testNamesNeverMatchesAnEmptyActor()

	public function testAssertActsOnRefusesSomebodyElse(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('bram is not the person this step waits on.');

		$this->rules->assertActsOn(step: ['assignedPerson' => 'anna'], actor: 'bram');

	}//end testAssertActsOnRefusesSomebodyElse()

	public function testAssertActsOnLetsTheNamedPersonAndCandidatesThrough(): void {
		$this->rules->assertActsOn(step: ['assignedPerson' => 'anna'], actor: 'anna');
		$this->rules->assertActsOn(step: ['candidates' => ['bram']], actor: 'bram');

		$this->addToAssertionCount(1);

	}//end testAssertActsOnLetsTheNamedPersonAndCandidatesThrough()

	public function testAssertActsOnLeavesGroupStepsToOpenRegister(): void {
		$this->rules->assertActsOn(step: ['assignedGroup' => 'finance'], actor: 'anybody');

		$this->addToAssertionCount(1);

	}//end testAssertActsOnLeavesGroupStepsToOpenRegister()

	public function testAssertOutcomeRefusesAVerbTheStepDoesNotOffer(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This step completes with approved, rejected, not with postponed.');

		$this->rules->assertOutcome(step: ['outcomes' => ['approved', 'rejected']], action: ['action' => 'postponed']);

	}//end testAssertOutcomeRefusesAVerbTheStepDoesNotOffer()

	public function testAssertOutcomeAcceptsAnOfferedVerbAndAnyVerbWhenNoneAreListed(): void {
		$this->rules->assertOutcome(step: ['outcomes' => ['approved']], action: ['action' => 'approved']);
		$this->rules->assertOutcome(step: [], action: ['action' => 'whatever']);

		$this->addToAssertionCount(1);

	}//end testAssertOutcomeAcceptsAnOfferedVerbAndAnyVerbWhenNoneAreListed()

	public function testAnAdviceWithoutTextIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('An advice needs its text.');

		$this->rules->assertOutcome(
			step: [],
			action: ['action' => ApprovalRouteFlowCompiler::OUTCOME_ADVISED, 'advice' => '  ', 'comment' => '']
		);

	}//end testAnAdviceWithoutTextIsRefused()

	public function testAnAdviceWithAdviceOrCommentTextIsAccepted(): void {
		$advised = ApprovalRouteFlowCompiler::OUTCOME_ADVISED;
		$this->rules->assertOutcome(step: [], action: ['action' => $advised, 'advice' => 'Go ahead']);
		$this->rules->assertOutcome(step: [], action: ['action' => $advised, 'comment' => 'Fine by me']);

		$this->addToAssertionCount(1);

	}//end testAnAdviceWithAdviceOrCommentTextIsAccepted()
}//end class
