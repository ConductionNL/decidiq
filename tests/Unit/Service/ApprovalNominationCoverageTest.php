<?php

/**
 * Unit tests for ApprovalNomination's edge routes: no steps, steps without
 * order or label, a non-text nomination and a non-text bound.
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalNomination;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\ApprovalNomination::class)]
class ApprovalNominationCoverageTest extends TestCase {

	/**
	 * A nomination over a group manager where only 'anna' is in 'wethouders'.
	 *
	 * @return ApprovalNomination The nomination.
	 */
	private function nomination(): ApprovalNomination {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => $uid === 'anna' && $gid === 'wethouders');
		return new ApprovalNomination(groups: $groups);
	}//end nomination()

	public function testARouteWithoutStepsIsReturnedAsIs(): void {
		foreach ([[], ['steps' => []], ['steps' => 'not json'], ['steps' => '[]']] as $route) {
			$this->assertSame($route, $this->nomination()->applyTo($route, [1 => 'anna'], 'bert'));
		}
	}//end testARouteWithoutStepsIsReturnedAsIs()

	public function testAStepWithoutOrderTakesTheNominationForItsPosition(): void {
		$route = ['steps' => ['skip', ['nominationGroup' => 'wethouders', 'actorRule' => 'x']]];

		$applied = $this->nomination()->applyTo($route, ['2' => 'anna'], 'bert');

		$this->assertSame(['nominationGroup' => 'wethouders', 'actorType' => 'person', 'actor' => 'anna', 'nominatedBy' => 'bert'], $applied['steps'][1]);
		$this->assertSame('skip', $applied['steps'][0]);
	}//end testAStepWithoutOrderTakesTheNominationForItsPosition()

	public function testANonTextNominationIsNobodyAndAnUnlabelledStepIsNamedByOrder(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Step 3 asks you to name its approver from the group wethouders, and nobody was named.');

		$this->nomination()->applyTo(['steps' => [['order' => 3, 'nominationGroup' => 'wethouders']]], [3 => ['anna']], 'bert');
	}//end testANonTextNominationIsNobodyAndAnUnlabelledStepIsNamedByOrder()

	public function testANonTextBoundTakesNoNomination(): void {
		$route = ['steps' => [['order' => 1, 'nominationGroup' => ['wethouders']]]];

		$this->assertSame($route, $this->nomination()->applyTo($route, [1 => 'anna'], 'bert'));
	}//end testANonTextBoundTakesNoNomination()
}//end class
