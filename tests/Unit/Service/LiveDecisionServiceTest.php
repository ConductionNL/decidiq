<?php

/**
 * Test Suite for LiveDecisionService
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.5
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\LiveDecisionService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for LiveDecisionService.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.5
 */
class LiveDecisionServiceTest extends TestCase {
	private ContainerInterface|\PHPUnit\Framework\MockObject\MockObject $container;
	private LoggerInterface|\PHPUnit\Framework\MockObject\MockObject $logger;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.5
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * Build the service under test around the given injected ObjectService.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service double
	 *
	 * @return LiveDecisionService
	 */
	private function makeService(ObjectServiceInterface $objectService): LiveDecisionService {
		return new LiveDecisionService(
			container: $this->container,
			logger: $this->logger,
			objectService: $objectService,
		);
	}

	/**
	 * Build a mock entity that returns $data from jsonSerialize().
	 *
	 * @param array<string,mixed> $data
	 *
	 * @return object
	 */
	private function makeEntity(array $data): object {
		$entity = $this->createMock(\OCA\OpenRegister\Db\ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}

	/**
	 * Test that recordDecision creates Decision and links to Meeting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.5
	 */
	public function testRecordDecisionCreatesDecisionAndLinksToMeeting(): void {
		$meetingEntity = $this->makeEntity([
			'id' => 'meeting-1',
			'title' => 'Council Meeting',
			'lifecycle' => 'opened',
		]);

		$savedDecisionEntity = $this->makeEntity([
			'id' => 'decision-1',
			'@self' => ['slug' => 'council-decision-1'],
		]);

		$mockObjectService = $this->createMock(ObjectServiceInterface::class);

		$mockObjectService->method('setRegister')->willReturnSelf();
		$mockObjectService->method('setSchema')->willReturnSelf();

		$mockObjectService->expects($this->any())
			->method('find')
			->willReturn($meetingEntity);

		$mockObjectService->expects($this->any())
			->method('findAll')
			->willReturn([]);

		$mockObjectService->expects($this->any())
			->method('saveObject')
			->willReturn($savedDecisionEntity);

		$decisionData = [
			'title' => 'Budget Approved',
			'text' => 'The budget was approved unanimously',
			'outcome' => 'adopted',
		];

		$result = $this->makeService($mockObjectService)->recordDecision('meeting-1', $decisionData);

		$this->assertEquals('council-decision-1', $result);
	}

	/**
	 * A recorded decision is announced in the activity feed with its title,
	 * outcome and id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	public function testRecordDecisionAnnouncesTheDecisionInTheActivityFeed(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturn($this->makeEntity(['id' => 'meeting-1', 'lifecycle' => 'opened']));
		$objectService->method('findAll')->willReturn([]);
		$objectService->method('saveObject')->willReturn(
			$this->makeEntity(['id' => 'decision-1', 'title' => 'Budget Approved', 'outcome' => 'adopted', '@self' => ['slug' => 'budget']])
		);
		$publisher = $this->createMock(\OCA\Decidiq\Service\ActivityPublisherService::class);
		$publisher->expects($this->once())->method('publishGovernanceEvent')->with(
			[
				'subject' => \OCA\Decidiq\Activity\DecidiqProvider::SUBJECT_DECISION_RECORDED,
				'title' => 'Budget Approved',
				'status' => 'adopted',
				'objectType' => 'decision',
				'objectUuid' => 'decision-1',
				'segment' => 'decisions',
			]
		);
		$this->container->method('get')->willReturn($publisher);

		$this->assertSame('budget', $this->makeService($objectService)->recordDecision('meeting-1', ['title' => 'Budget Approved']));
	}

	/**
	 * Test that recordDecision throws 409 when Meeting not opened.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.5
	 */
	public function testRecordDecisionThrows409ForNonOpenedMeeting(): void {
		$meetingEntity = $this->makeEntity([
			'id' => 'meeting-1',
			'title' => 'Council Meeting',
			'lifecycle' => 'scheduled',
		]);

		$mockObjectService = $this->createMock(ObjectServiceInterface::class);

		$mockObjectService->method('setRegister')->willReturnSelf();
		$mockObjectService->method('setSchema')->willReturnSelf();

		$mockObjectService->expects($this->once())
			->method('find')
			->willReturn($meetingEntity);

		$decisionData = [
			'title' => 'Budget Approved',
			'text' => 'The budget was approved unanimously',
			'outcome' => 'adopted',
		];

		$this->expectException(\Exception::class);
		$this->expectExceptionCode(409);
		$this->expectExceptionMessage(message: 'A decision can only be recorded while the meeting is in session.');

		$this->makeService($mockObjectService)->recordDecision('meeting-1', $decisionData);
	}

	/**
	 * An unknown meeting is refused with the catalogue sentence, without its id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.2
	 */
	public function testRecordDecisionUnknownMeetingNamesNoId(): void {
		$mockObjectService = $this->createMock(type: ObjectServiceInterface::class);
		$mockObjectService->method('find')->willReturn(null);

		$this->expectException(exception: \OCA\Decidiq\Exception\MissingObjectException::class);
		$this->expectExceptionMessage(message: 'Meeting not found.');

		$this->makeService(objectService: $mockObjectService)->recordDecision('ghost-42', ['title' => 't', 'text' => 'x', 'outcome' => 'adopted']);
	}

}
