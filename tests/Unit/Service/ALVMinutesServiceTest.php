<?php

/**
 * Test Suite for ALVMinutesService
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-3.5
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ALVMinutesService;
use OCA\Decidiq\Service\MinutesContextResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ALVMinutesService.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-3.5
 */
class ALVMinutesServiceTest extends TestCase {
	private ALVMinutesService $service;
	private ContainerInterface|\PHPUnit\Framework\MockObject\MockObject $container;
	private LoggerInterface|\PHPUnit\Framework\MockObject\MockObject $logger;
	private ObjectServiceInterface|\PHPUnit\Framework\MockObject\MockObject $objectService;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-3.5
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		// ADR-083/084: the lookup collaborator takes the injected OpenRegister
		// contract, so every ObjectService expectation below is set on the SAME
		// double and still exercises the identical OpenRegister calls it always
		// did. The notifier keeps the container for its own lookups.
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();

		$this->service = new ALVMinutesService(
			$this->logger,
			new MinutesContextResolver(objectService: $this->objectService),
			$this->createMock(\OCA\Decidiq\Service\ParticipantResolver::class),
			$this->createMock(\OCA\Decidiq\Service\NotificationPreferenceService::class),
			$this->createMock(\OCP\L10N\IFactory::class),
		);
	}

	/**
	 * Build a mock ObjectEntity that returns $data from jsonSerialize().
	 *
	 * @param array<string,mixed> $data Object data
	 *
	 * @return object
	 */
	private function makeEntity(array $data): object {
		$entity = $this->createMock(\OCA\OpenRegister\Db\ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}

	/**
	 * Test that generateALVDraft produces correct quorum statement for quorum met.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-3.5
	 */
	public function testGenerateALVDraftProducesCorrectQuorumStatement(): void {
		$minutesData = [
			'id' => 'minutes-1',
			'title' => 'ALV 2025',
			'relations' => ['Meeting' => ['meeting-1']],
		];
		$meetingData = [
			'id' => 'meeting-1',
			'meetingType' => 'alv',
			'title' => 'Algemene Ledenvergadering',
			'scheduledDate' => '2025-04-15',
			'location' => 'Amsterdam',
			'quorumRequired' => 0,
			'relations' => ['GovernanceBody' => ['body-1']],
		];

		$minutesEntity = $this->makeEntity($minutesData);
		$meetingEntity = $this->makeEntity($meetingData);

		$this->objectService->expects($this->any())
			->method('find')
			->willReturnCallback(function (int|string $id) use ($minutesEntity, $meetingEntity): ?object {
				if ($id === 'minutes-1') {
					return $minutesEntity;
				}
				if ($id === 'meeting-1') {
					return $meetingEntity;
				}
				return null;
			});

		$this->objectService->expects($this->any())
			->method('findAll')
			->willReturn([]);

		$result = $this->service->generateALVDraft('minutes-1');

		$this->assertIsArray($result);
		$this->assertNotEmpty($result['content']);
		$this->assertStringContainsString('Quorum bereikt', $result['content']);
	}

	/**
	 * Test that generateALVDraft returns validation error for non-ALV meeting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-3.5
	 */
	public function testGenerateALVDraftReturnsValidationErrorForNonALVMeeting(): void {
		$minutesData = [
			'id' => 'minutes-1',
			'relations' => ['Meeting' => ['meeting-1']],
		];
		$meetingData = [
			'id' => 'meeting-1',
			'meetingType' => 'council',
		];

		$minutesEntity = $this->makeEntity($minutesData);
		$meetingEntity = $this->makeEntity($meetingData);

		$this->objectService->expects($this->any())
			->method('find')
			->willReturnCallback(function (int|string $id) use ($minutesEntity, $meetingEntity): ?object {
				if ($id === 'minutes-1') {
					return $minutesEntity;
				}
				if ($id === 'meeting-1') {
					return $meetingEntity;
				}
				return null;
			});

		$this->expectException(\Exception::class);
		$this->expectExceptionCode(422);

		$this->service->generateALVDraft('minutes-1');
	}

	/**
	 * Minutes without a linked meeting are refused, and the failure is logged.
	 *
	 * @return void
	 */
	public function testGenerateALVDraftRefusesMinutesWithoutAMeeting(): void {
		$minutesEntity = $this->makeEntity(['id' => 'minutes-1', 'title' => 'ALV 2025']);
		$this->objectService->method('find')->willReturnCallback(
			static fn (int|string $id): ?object => ($id === 'minutes-1' ? $minutesEntity : null)
		);
		$this->logger->expects($this->once())->method('error')
			->with('ALVMinutesService::generateALVDraft failed: No Meeting linked to Minutes');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('No Meeting linked to Minutes');

		$this->service->generateALVDraft('minutes-1');
	}

	/**
	 * Test that distribute returns 0 when no active participants.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-3.5
	 */
	public function testDistributeReturns0ForNoParticipants(): void {
		$minutesData = [
			'id' => 'minutes-1',
			'lifecycle' => 'approved',
			'relations' => ['Meeting' => ['meeting-1']],
		];
		$meetingData = [
			'id' => 'meeting-1',
			'relations' => ['GovernanceBody' => ['body-1']],
		];

		$minutesEntity = $this->makeEntity($minutesData);
		$meetingEntity = $this->makeEntity($meetingData);

		$this->objectService->expects($this->any())
			->method('find')
			->willReturnCallback(function (int|string $id) use ($minutesEntity, $meetingEntity): ?object {
				if ($id === 'minutes-1') {
					return $minutesEntity;
				}
				if ($id === 'meeting-1') {
					return $meetingEntity;
				}
				return null;
			});

		$this->objectService->expects($this->any())
			->method('findAll')
			->willReturn([]);

		$result = $this->service->distribute('minutes-1');

		$this->assertEquals(0, $result);
	}

	/**
	 * Test that distribute throws 403 when lifecycle is draft.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-3.5
	 */
	public function testDistributeThrows403ForDraftLifecycle(): void {
		$minutesData = [
			'id' => 'minutes-1',
			'lifecycle' => 'draft',
		];
		$minutesEntity = $this->makeEntity($minutesData);

		$this->objectService->expects($this->any())
			->method('find')
			->willReturn($minutesEntity);

		$this->expectException(\Exception::class);
		$this->expectExceptionCode(403);

		$this->service->distribute('minutes-1');
	}
}
