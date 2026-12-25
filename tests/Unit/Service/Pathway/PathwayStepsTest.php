<?php

/**
 * Unit tests for PathwaySteps: reading, finding, completing and annotating the
 * checklist steps of an onboarding or offboarding.
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-004-structured-checklist-steps-with-per-step-status
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Pathway;

use OCA\Decidiq\Service\Pathway\PathwaySteps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\Pathway\PathwaySteps::class)]
class PathwayStepsTest extends TestCase {

	/**
	 * Two steps, the second already completed with a reference.
	 *
	 * @return list<array<string, mixed>> The steps.
	 */
	private static function steps(): array {
		return [
			['stepType' => 'installation', 'status' => 'open', 'note' => ''],
			['stepType' => 'assign-groups', 'status' => 'completed', 'note' => 'Done', 'reference' => 'grp-1'],
		];
	}//end steps()

	public function testListOfKeepsOnlyTheArrayStepsInOrder(): void {
		$steps = new PathwaySteps();

		$this->assertSame([['stepType' => 'a'], ['stepType' => 'b']], $steps->listOf(['steps' => ['k' => ['stepType' => 'a'], 'junk', ['stepType' => 'b'], 7]]));
		$this->assertSame([], $steps->listOf(['steps' => 'not-a-list']));
		$this->assertSame([], $steps->listOf([]));
	}//end testListOfKeepsOnlyTheArrayStepsInOrder()

	public function testIndexOfFindsTheFirstStepOfAType(): void {
		$steps = new PathwaySteps();
		$list  = [['stepType' => 'x'], ['note' => 'untyped'], ['stepType' => 'y'], ['stepType' => 'y']];

		$this->assertSame(2, $steps->indexOf($list, 'y'));
		$this->assertSame(0, $steps->indexOf($list, 'x'));
		$this->assertNull($steps->indexOf($list, 'z'));
	}//end testIndexOfFindsTheFirstStepOfAType()

	public function testIsCompletedReadsTheStepStatus(): void {
		$steps = new PathwaySteps();

		$this->assertFalse($steps->isCompleted(self::steps(), 0));
		$this->assertTrue($steps->isCompleted(self::steps(), 1));
		$this->assertFalse($steps->isCompleted(self::steps(), 5));
	}//end testIsCompletedReadsTheStepStatus()

	public function testCompletingAStepRecordsWhoWhenAndWhatAndLeavesTheOthers(): void {
		$result = (new PathwaySteps())->complete(self::steps(), 0, ['by' => 'griffier', 'at' => '2026-12-08T10:00:00+00:00', 'note' => 'Sworn in', 'reference' => 'inst-1']);

		$this->assertSame(
			['stepType' => 'installation', 'status' => 'completed', 'note' => 'Sworn in', 'completedBy' => 'griffier', 'completedAt' => '2026-12-08T10:00:00+00:00', 'reference' => 'inst-1'],
			$result[0]
		);
		$this->assertSame(self::steps()[1], $result[1]);
	}//end testCompletingAStepRecordsWhoWhenAndWhatAndLeavesTheOthers()

	public function testCompletingWithoutAReferenceKeepsTheOldOne(): void {
		$result = (new PathwaySteps())->complete(self::steps(), 1, ['by' => 'griffier', 'at' => '2026-12-08', 'note' => 'Again']);

		$this->assertSame('grp-1', $result[1]['reference']);
		$this->assertSame('Again', $result[1]['note']);
		$this->assertArrayNotHasKey('reference', (new PathwaySteps())->complete(self::steps(), 0, ['by' => 'g', 'at' => 'd', 'note' => 'n'])[0]);
	}//end testCompletingWithoutAReferenceKeepsTheOldOne()

	public function testAnnotatingChangesOnlyTheNote(): void {
		$result = (new PathwaySteps())->annotate([5 => ['status' => 'open', 'note' => ''], 9 => ['status' => 'open']], 5, 'Waiting on IT');

		$this->assertSame([['status' => 'open', 'note' => 'Waiting on IT'], ['status' => 'open']], $result);
	}//end testAnnotatingChangesOnlyTheNote()

	public function testRelationIdReadsAStringOrAnObjectsIdOrUuid(): void {
		$steps = new PathwaySteps();

		$this->assertSame('p-1', $steps->relationId('  p-1 '));
		$this->assertSame('p-2', $steps->relationId(['id' => ' p-2', 'uuid' => 'other']));
		$this->assertSame('p-3', $steps->relationId(['id' => 3, 'uuid' => 'p-3 ']));
		$this->assertSame('', $steps->relationId(['name' => 'Anna']));
		$this->assertSame('', $steps->relationId(42));
		$this->assertSame('', $steps->relationId(null));
	}//end testRelationIdReadsAStringOrAnObjectsIdOrUuid()
}//end class
