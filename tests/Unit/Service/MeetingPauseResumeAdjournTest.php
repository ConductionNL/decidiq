<?php

/**
 * The chair pauses, resumes and adjourns a meeting.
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
 * @spec openspec/specs/p2-meeting-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Lifecycle\MeetingTransitionGuard;
use OCA\Decidiq\Service\GovernanceScopeGuard;
use OCA\Decidiq\Service\MeetingCostService;
use OCA\Decidiq\Service\MeetingService;
use OCA\Decidiq\Service\WorkflowService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * REQ-ML-001 scenarios Pause an open meeting, Resume a paused meeting and
 * Adjourn a meeting, run through MeetingService::transition().
 *
 * @spec openspec/specs/p2-meeting-management/spec.md
 */
class MeetingPauseResumeAdjournTest extends TestCase {

	/**
	 * OpenRegister's object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * The lifecycle each save wrote, in order.
	 *
	 * @var list<string>
	 */
	private array $saved = [];

	/**
	 * Build the service over a meeting in the given state.
	 *
	 * @param string $lifecycle The meeting's current lifecycle.
	 *
	 * @return MeetingService
	 */
	private function serviceFor(string $lifecycle): MeetingService {
		$this->saved = [];
		$this->objectService = $this->createMock(ObjectServiceInterface::class);

		$meeting = ['lifecycle' => $lifecycle, 'domain' => 'operations'];
		$entity  = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($meeting);
		$this->objectService->method('find')->willReturn($entity);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (...$args): ObjectEntity {
				$object        = ($args['object'] ?? $args[0]);
				$this->saved[] = $object['lifecycle'];
				$updated       = $this->createMock(ObjectEntity::class);
				$updated->method('jsonSerialize')->willReturn($object);
				return $updated;
			}
		);

		$workflow = $this->createMock(WorkflowService::class);
		$workflow->method('isTransitionAllowed')->willReturn(true);
		$workflow->method('requiresChairAuthorization')->willReturn(false);
		$workflow->method('isQuorumRequired')->willReturn(false);

		return new MeetingService(
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			workflowService: $workflow,
			transitionGuard: $this->createMock(MeetingTransitionGuard::class),
			meetingCostService: $this->createMock(MeetingCostService::class),
			scopeGuard: $this->createMock(GovernanceScopeGuard::class),
			objectService: $this->objectService,
		);

	}//end serviceFor()

	/**
	 * Scenario: Pause an open meeting. An opened meeting moves to paused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-meeting-management/spec.md
	 */
	public function testPauseAnOpenMeeting(): void {
		$result = $this->serviceFor(lifecycle: 'opened')->transition(meetingId: 'm-1', action: 'pause');

		self::assertTrue($result['success'], $result['message']);
		self::assertSame(['paused'], $this->saved);
		self::assertSame('paused', $result['meeting']['lifecycle']);

	}//end testPauseAnOpenMeeting()

	/**
	 * Scenario: Resume a paused meeting. A paused meeting moves back to opened.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-meeting-management/spec.md
	 */
	public function testResumeAPausedMeeting(): void {
		$result = $this->serviceFor(lifecycle: 'paused')->transition(meetingId: 'm-1', action: 'resume');

		self::assertTrue($result['success'], $result['message']);
		self::assertSame(['opened'], $this->saved);
		self::assertSame('opened', $result['meeting']['lifecycle']);

	}//end testResumeAPausedMeeting()

	/**
	 * Scenario: Adjourn a meeting. Both an opened and a paused meeting move to adjourned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-meeting-management/spec.md
	 */
	public function testAdjournAMeeting(): void {
		foreach (['opened', 'paused'] as $from) {
			$result = $this->serviceFor(lifecycle: $from)->transition(meetingId: 'm-1', action: 'adjourn');

			self::assertTrue($result['success'], $from . ': ' . $result['message']);
			self::assertSame(['adjourned'], $this->saved, 'adjourn from ' . $from);
		}

	}//end testAdjournAMeeting()

	/**
	 * The three steps are refused from a state they do not start from, and nothing is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-meeting-management/spec.md
	 */
	public function testPauseResumeAndAdjournAreRefusedFromTheWrongState(): void {
		foreach ([['scheduled', 'pause'], ['opened', 'resume'], ['scheduled', 'adjourn']] as [$from, $action]) {
			$result = $this->serviceFor(lifecycle: $from)->transition(meetingId: 'm-1', action: $action);

			self::assertFalse($result['success'], $action . ' from ' . $from);
			self::assertSame([], $this->saved, $action . ' from ' . $from . ' must not save');
		}

	}//end testPauseResumeAndAdjournAreRefusedFromTheWrongState()

}//end class
