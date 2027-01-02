<?php

/**
 * Unit tests for PlanningCycleGenerator.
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
 * @spec openspec/specs/planning-cycle/spec.md#requirement-req-pcg-001-a-cycle-made-from-a-template-gets-its-steps
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PlanningCycleGenerator;
use PHPUnit\Framework\TestCase;

final class PlanningCycleGeneratorTest extends TestCase {

	private PlanningCycleGenerator $generator;

	protected function setUp(): void {
		$this->generator = new PlanningCycleGenerator();

	}//end setUp()

	public function testAStepCarriesItsPlaceInTheCycle(): void {
		$steps = $this->generator->stepsFor(cycleId: 'c-1', year: 2027, template: ['steps' => [['label' => 'Intake']]]);

		$this->assertSame(
			[['cycle' => 'c-1', 'sequence' => 1, 'label' => 'Intake', 'status' => 'planned', 'concernsYear' => 2027]],
			$steps
		);

	}//end testAStepCarriesItsPlaceInTheCycle()

	public function testStepsKeepTemplateOrderAndSequenceCountsSkippedEntries(): void {
		$template = ['steps' => [['label' => 'First'], ['label' => ''], 'not a step', ['label' => 'Last']]];

		$steps = $this->generator->stepsFor(cycleId: 'c-1', year: 2027, template: $template);

		$this->assertSame(['First', 'Last'], array_column($steps, 'label'));
		$this->assertSame([1, 4], array_column($steps, 'sequence'));

	}//end testStepsKeepTemplateOrderAndSequenceCountsSkippedEntries()

	public function testTheLabelFallsBackToTheStepType(): void {
		$steps = $this->generator->stepsFor(cycleId: 'c-1', year: 2027, template: ['steps' => [['stepType' => ' review ']]]);

		$this->assertSame('review', $steps[0]['label']);
		$this->assertSame('review', $steps[0]['stepType']);

	}//end testTheLabelFallsBackToTheStepType()

	public function testAnEmptyTemplateGivesNoSteps(): void {
		$this->assertSame([], $this->generator->stepsFor(cycleId: 'c-1', year: 2027, template: []));

	}//end testAnEmptyTemplateGivesNoSteps()

	public function testTheSubjectYearOffsetShiftsConcernsYear(): void {
		$template = ['steps' => [['label' => 'Look back', 'subjectYearOffset' => -1]]];

		$steps = $this->generator->stepsFor(cycleId: 'c-1', year: 2027, template: $template);

		$this->assertSame(2026, $steps[0]['concernsYear']);

	}//end testTheSubjectYearOffsetShiftsConcernsYear()

	public function testMonthDayDefaultsResolveInTheCycleYearAndBadOnesAreLeftOut(): void {
		$template = ['steps' => [[
			'label'            => 'Tender',
			'deliveryDeadline' => '3-9',
			'committeeDate'    => '02-30',
			'handlingDate'     => 'soon',
		]]];

		$steps = $this->generator->stepsFor(cycleId: 'c-1', year: 2027, template: $template);

		$this->assertSame('2027-03-09', $steps[0]['deliveryDeadline']);
		$this->assertArrayNotHasKey('committeeDate', $steps[0]);
		$this->assertArrayNotHasKey('handlingDate', $steps[0]);

	}//end testMonthDayDefaultsResolveInTheCycleYearAndBadOnesAreLeftOut()

	public function testResolveDateHonoursLeapYears(): void {
		$this->assertSame('2028-02-29', $this->generator->resolveDate(monthDay: '02-29', year: 2028));
		$this->assertNull($this->generator->resolveDate(monthDay: '02-29', year: 2027));
		$this->assertNull($this->generator->resolveDate(monthDay: null, year: 2027));
		$this->assertNull($this->generator->resolveDate(monthDay: 1225, year: 2027));

	}//end testResolveDateHonoursLeapYears()

	public function testDocumentSlotsKeepOnlyNamedSlotsWithTheirRequiredFlag(): void {
		$template = ['steps' => [['label' => 'Bid', 'documentSlots' => [
			['name' => ' Plan ', 'required' => true],
			['name' => 'Annex'],
			['name' => '  '],
			'junk',
		]]]];

		$steps = $this->generator->stepsFor(cycleId: 'c-1', year: 2027, template: $template);

		$this->assertSame(
			[['name' => 'Plan', 'required' => true], ['name' => 'Annex', 'required' => false]],
			$steps[0]['documentSlots']
		);

	}//end testDocumentSlotsKeepOnlyNamedSlotsWithTheirRequiredFlag()

	public function testAStepWithoutSlotsCarriesNoSlotField(): void {
		$steps = $this->generator->stepsFor(cycleId: 'c-1', year: 2027, template: ['steps' => [['label' => 'Bid', 'documentSlots' => []]]]);

		$this->assertArrayNotHasKey('documentSlots', $steps[0]);

	}//end testAStepWithoutSlotsCarriesNoSlotField()
}//end class
