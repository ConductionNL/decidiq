<?php

/**
 * Unit tests for LiveDecisionService's draft-minutes step: minutes of other
 * meetings are not reused, an existing link is, and a meeting that vanishes
 * before its minutes are drafted fails the recording.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\LiveDecisionService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Decidiq\Service\LiveDecisionService::class)]
class LiveDecisionServiceCoverageTest extends TestCase {

	/**
	 * A serialisable entity.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	public function testMinutesOfOtherMeetingsAreNotReusedAndALinkedOneIs(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->entity(['id' => 'meeting-1', 'lifecycle' => 'opened']));
		$objects->method('findAll')->willReturn([
			$this->entity(['id' => 'min-0']),
			$this->entity(['id' => 'min-1', 'relations' => ['Meeting' => ['meeting-2', ['id' => 'meeting-3']]]]),
			$this->entity(['id' => 'min-2', 'relations' => ['Meeting' => [['id' => 'meeting-1']]]]),
		]);
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(function (array $object, ObjectSaveOptions $options) use (&$saved): ObjectEntity {
			$saved[] = $options->target->schema;
			return $this->entity(['id' => 'dec-1']);
		});

		$slug = (new LiveDecisionService($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class), $objects))
			->recordDecision('meeting-1', ['title' => 'Besluit']);

		$this->assertSame('dec-1', $slug);
		$this->assertSame(['decision'], $saved);
	}//end testMinutesOfOtherMeetingsAreNotReusedAndALinkedOneIs()

	public function testAMeetingThatVanishesBeforeItsMinutesAreDraftedFailsTheRecording(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnOnConsecutiveCalls($this->entity(['id' => 'meeting-1', 'lifecycle' => 'opened']), null);
		$objects->method('findAll')->willReturn([$this->entity(['id' => 'min-0', 'relations' => ['Meeting' => []]]), $this->entity(['id' => 'min-1', 'relations' => ['Meeting' => ['meeting-2']]])]);
		$objects->expects($this->never())->method('saveObject');
		$errors = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(static function (string $message) use (&$errors): void {
			$errors[] = $message;
		});

		try {
			(new LiveDecisionService($this->createMock(ContainerInterface::class), $logger, $objects))->recordDecision('meeting-1', ['title' => 'Besluit']);
			$this->fail('Expected the recording to fail.');
		} catch (MissingObjectException $e) {
			$this->assertSame('Meeting not found.', $e->getMessage());
		}

		$this->assertSame([
			'LiveDecisionService::ensureDraftMinutes failed: Meeting not found.',
			'LiveDecisionService::recordDecision failed: Meeting not found.',
		], $errors);
	}//end testAMeetingThatVanishesBeforeItsMinutesAreDraftedFailsTheRecording()
}//end class
