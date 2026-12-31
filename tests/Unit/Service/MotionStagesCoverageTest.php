<?php

/**
 * Unit tests for MotionStages without a meeting: the chair group or, without
 * one, an admin manages; and for unknown motions, other decisions, an
 * anonymous caller and a recorded outcome.
 *
 * @spec openspec/specs/motion-management/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MotionService;
use OCA\Decidiq\Service\MotionStages;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\MotionStages::class)]
class MotionStagesCoverageTest extends TestCase {

	/**
	 * Motion stages over one stored decision 'd-1' with no meeting.
	 *
	 * @param array<string, mixed> $object     The stored decision.
	 * @param string               $chairGroup The configured chair group.
	 * @param MotionService|null   $motions    The motion service, or one resolving no meeting.
	 *
	 * @return MotionStages The stages.
	 */
	private function stages(array $object, string $chairGroup = '', ?MotionService $motions = null): MotionStages {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(static function (int|string $id) use ($object): ?ObjectEntity {
			if ($id !== 'd-1') {
				return null;
			}

			$entity = new ObjectEntity();
			$entity->setUuid('d-1');
			$entity->setOwner('anna');
			$entity->setObject($object);
			return $entity;
		});

		if ($motions === null) {
			$motions = $this->createMock(MotionService::class);
			$motions->method('resolveMeetingId')->willReturn(null);
		}

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $group): bool => $uid === 'piet' && $group === 'raadsgriffie');

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('decidiq', 'chair_group', '')->willReturn($chairGroup);

		return new MotionStages($objects, $motions, $this->createMock(ParticipantResolver::class), $groups, $config);
	}//end stages()

	public function testWithoutAMeetingOrChairGroupAnAdminManages(): void {
		$stages = $this->stages(['decisionType' => 'motion', 'lifecycle' => 'proposed']);

		$this->assertNotSame([], $stages->forCaller('d-1', 'admin')['actions']);
		$this->assertSame([], $stages->forCaller('d-1', 'piet')['actions']);
	}//end testWithoutAMeetingOrChairGroupAnAdminManages()

	public function testWithoutAMeetingTheChairGroupManages(): void {
		$stages = $this->stages(['decisionType' => 'motion', 'lifecycle' => 'proposed'], chairGroup: 'raadsgriffie');

		$this->assertSame(
			MotionStages::actionsFor(lifecycle: 'proposed', canManage: true, isSubmitter: false),
			$stages->forCaller('d-1', 'piet')['actions']
		);
		$this->assertSame([], $stages->forCaller('d-1', 'admin')['actions']);
	}//end testWithoutAMeetingTheChairGroupManages()

	public function testAnAnonymousCallerManagesNothingAndIsNoSubmitter(): void {
		$motions = $this->createMock(MotionService::class);
		$motions->expects($this->never())->method('resolveMeetingId');

		$stages = $this->stages(['decisionType' => 'motion', 'lifecycle' => 'proposed'], motions: $motions)->forCaller('d-1', '');

		$this->assertSame([], $stages['actions']);
	}//end testAnAnonymousCallerManagesNothingAndIsNoSubmitter()

	public function testARecordedOutcomeIsReportedAndAnEmptyOneIsNot(): void {
		$this->assertSame('adopted', $this->stages(['decisionType' => 'motion', 'lifecycle' => 'decided', 'outcome' => 'adopted'])->forCaller('d-1', 'admin')['outcome']);
		$this->assertNull($this->stages(['decisionType' => 'motion', 'lifecycle' => 'decided', 'outcome' => ''])->forCaller('d-1', 'admin')['outcome']);
	}//end testARecordedOutcomeIsReportedAndAnEmptyOneIsNot()

	public function testUnknownMotionsAndOtherDecisionsHaveNoStagesAndCannotBeWithdrawn(): void {
		$this->assertNull($this->stages(['decisionType' => 'besluit'])->forCaller('d-1', 'admin'));
		$this->assertFalse($this->stages(['decisionType' => 'motion'])->mayWithdraw('d-9', 'anna'));
		$this->assertFalse($this->stages(['decisionType' => 'besluit', 'lifecycle' => 'proposed'])->mayWithdraw('d-1', 'anna'));
	}//end testUnknownMotionsAndOtherDecisionsHaveNoStagesAndCannotBeWithdrawn()
}//end class
