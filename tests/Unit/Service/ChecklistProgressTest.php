<?php

/**
 * Unit tests for ChecklistProgress.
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
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-003-declarative-traject-lifecycle
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ChecklistProgress;
use PHPUnit\Framework\TestCase;

final class ChecklistProgressTest extends TestCase {

	private ChecklistProgress $progress;

	protected function setUp(): void {
		$this->progress = new ChecklistProgress();

	}//end setUp()

	public function testCompletedRecordCannotLeaveItsState(): void {
		$refusal = $this->progress->refusal(record: ['lifecycle' => 'open'], stored: ['lifecycle' => 'completed']);

		$this->assertSame('This record is completed and its state no longer changes.', $refusal);

	}//end testCompletedRecordCannotLeaveItsState()

	public function testLapsedRecordCannotLeaveItsState(): void {
		$refusal = $this->progress->refusal(record: ['lifecycle' => 'completed'], stored: ['lifecycle' => 'lapsed']);

		$this->assertSame('This record is lapsed and its state no longer changes.', $refusal);

	}//end testLapsedRecordCannotLeaveItsState()

	public function testFinalRecordSavedInTheSameStateIsAllowed(): void {
		$refusal = $this->progress->refusal(record: ['lifecycle' => 'completed'], stored: ['lifecycle' => 'completed']);

		$this->assertNull($refusal);

	}//end testFinalRecordSavedInTheSameStateIsAllowed()

	public function testCompletingWithOpenMandatoryStepsIsRefusedAndNamesThem(): void {
		$record = [
			'lifecycle' => 'completed',
			'steps'     => [
				['title' => 'Sign contract', 'status' => 'completed'],
				['title' => 'Hand in laptop', 'status' => 'open'],
				['title' => 'Return badge', 'status' => 'in-execution', 'mandatory' => true],
			],
		];

		$this->assertSame(
			'This record cannot be completed while mandatory steps are open: Hand in laptop, Return badge.',
			$this->progress->refusal(record: $record, stored: ['lifecycle' => 'open'])
		);

	}//end testCompletingWithOpenMandatoryStepsIsRefusedAndNamesThem()

	public function testCompletingOnCreateChecksTheStepsToo(): void {
		$record = ['lifecycle' => 'completed', 'steps' => [['title' => 'Intake']]];

		$this->assertNotNull($this->progress->refusal(record: $record, stored: null));

	}//end testCompletingOnCreateChecksTheStepsToo()

	public function testCompletingWithOnlyOptionalOpenStepsIsAllowed(): void {
		$record = [
			'lifecycle' => 'completed',
			'steps'     => [
				['title' => 'Coffee with the team', 'status' => 'open', 'mandatory' => false],
				['title' => 'Intake', 'status' => 'completed'],
			],
		];

		$this->assertNull($this->progress->refusal(record: $record, stored: ['lifecycle' => 'open']));

	}//end testCompletingWithOnlyOptionalOpenStepsIsAllowed()

	public function testOpenStepsDoNotBlockAStateOtherThanCompleted(): void {
		$record = ['lifecycle' => 'in-execution', 'steps' => [['title' => 'Intake', 'status' => 'open']]];

		$this->assertNull($this->progress->refusal(record: $record, stored: ['lifecycle' => 'open']));

	}//end testOpenStepsDoNotBlockAStateOtherThanCompleted()

	public function testRevokeGroupsStepIsMandatoryEvenWhenMarkedOptional(): void {
		$record = ['steps' => [['title' => 'Remove from groups', 'stepType' => 'revoke-groups', 'mandatory' => false, 'status' => 'open']]];

		$this->assertSame(['Remove from groups'], $this->progress->openMandatory(record: $record));

	}//end testRevokeGroupsStepIsMandatoryEvenWhenMarkedOptional()

	public function testOpenMandatoryFallsBackToStepTypeThenGenericName(): void {
		$record = ['steps' => [['stepType' => 'send-mail'], [], 'not a step']];

		$this->assertSame(['send-mail', 'step'], $this->progress->openMandatory(record: $record));

	}//end testOpenMandatoryFallsBackToStepTypeThenGenericName()

	public function testNextDueIsEmptyWithoutOpenDatedSteps(): void {
		$record = ['steps' => [
			['title' => 'Done', 'status' => 'completed', 'dueDate' => '2027-01-01'],
			['title' => 'No date', 'status' => 'open'],
			['title' => 'Blank date', 'status' => 'open', 'dueDate' => '  '],
		]];

		$this->assertSame(['nextStepDueDate' => null, 'nextStepTitle' => null], $this->progress->nextDue(record: $record));

	}//end testNextDueIsEmptyWithoutOpenDatedSteps()

	public function testNextDuePicksTheEarliestOpenStep(): void {
		$record = ['steps' => [
			['title' => 'Later', 'status' => 'open', 'dueDate' => '2027-03-01'],
			['title' => 'Earliest done', 'status' => 'completed', 'dueDate' => '2027-01-01'],
			['title' => 'Soonest', 'status' => 'in-execution', 'dueDate' => ' 2027-02-01 '],
		]];

		$this->assertSame(
			['nextStepDueDate' => '2027-02-01', 'nextStepTitle' => 'Soonest'],
			$this->progress->nextDue(record: $record)
		);

	}//end testNextDuePicksTheEarliestOpenStep()

	public function testFinalStatesAreCompletedAndLapsed(): void {
		$this->assertSame(['completed', 'lapsed'], ChecklistProgress::FINAL_STATES);

	}//end testFinalStatesAreCompletedAndLapsed()
}//end class
