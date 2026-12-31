<?php

/**
 * Unit tests for DecisionStageLabelRepair: stages stored without a label get
 * the derived one, labelled stages are left alone.
 *
 * @spec openspec/specs/parafering-route-runtime/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalRouteStepMapper;
use OCA\Decidiq\Service\DecisionStageLabelRepair;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\DecisionStageLabelRepair::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteStepMapper::class)]
class DecisionStageLabelRepairTest extends TestCase {

	public function testOnlyUnlabelledStagesAreRepairedWithTheDerivedLabel(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->expects($this->once())->method('findAll')->with('decision-stage', [])->willReturn([
			['id' => 's-1', 'label' => 'Juridisch', 'stageType' => 'review', 'sequence' => 1],
			['id' => 's-2', 'label' => null, 'stageType' => 'approval', 'sequence' => 2],
			['id' => 's-3', 'label' => '   ', 'stageType' => 'sign', 'sequence' => '3'],
			['id' => 's-4'],
		]);
		$patches = [];
		$store->expects($this->exactly(3))->method('patch')->willReturnCallback(static function (string $schema, array $data, string $uuid) use (&$patches): array {
			$patches[] = [$schema, $uuid, $data['label']];
			return $data;
		});

		$repaired = (new DecisionStageLabelRepair($store, new ApprovalRouteStepMapper()))->repair();

		$this->assertSame(3, $repaired);
		$this->assertSame([
			['decision-stage', 's-2', 'Approval (step 2)'],
			['decision-stage', 's-3', 'Sign (step 3)'],
			['decision-stage', 's-4', ' (step 0)'],
		], $patches);
	}//end testOnlyUnlabelledStagesAreRepairedWithTheDerivedLabel()

	public function testARerunOverLabelledStagesRepairsNothing(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturn([['id' => 's-1', 'label' => 'Approval (step 1)']]);
		$store->expects($this->never())->method('patch');

		$this->assertSame(0, (new DecisionStageLabelRepair($store, new ApprovalRouteStepMapper()))->repair());
	}//end testARerunOverLabelledStagesRepairsNothing()
}//end class
