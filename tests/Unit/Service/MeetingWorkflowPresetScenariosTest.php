<?php

/**
 * Meeting-workflow scenarios against the real domain presets.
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
 * @spec openspec/specs/meeting-workflow/spec.md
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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * MeetingService over the shipped WorkflowService presets, not a mock of them.
 *
 * @spec openspec/specs/meeting-workflow/spec.md
 */
class MeetingWorkflowPresetScenariosTest extends TestCase {

	/**
	 * What the store was asked to save.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The service over one stored meeting.
	 *
	 * @param array<string, mixed> $meeting The stored meeting.
	 *
	 * @return MeetingService
	 */
	private function service(array $meeting): MeetingService {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($meeting);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);
		$objects->method('saveObject')->willReturnCallback(
			function (...$args) use ($meeting): ObjectEntity {
				$object = ($args['object'] ?? $args[0]);
				$this->saved[] = $object;
				$saved = $this->createMock(ObjectEntity::class);
				$saved->method('jsonSerialize')->willReturn(array_merge($meeting, $object));
				return $saved;
			}
		);

		return new MeetingService(
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			workflowService: new WorkflowService(),
			transitionGuard: $this->createMock(MeetingTransitionGuard::class),
			meetingCostService: $this->createMock(MeetingCostService::class),
			scopeGuard: $this->createMock(GovernanceScopeGuard::class),
			objectService: $objects,
		);
	}//end service()

	/**
	 * Scenario REQ-MWF-002-S1: Legislative domain allows pause. An opened
	 * legislative meeting is paused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-mwf-002-domain-specific-workflow-presets
	 */
	public function testALegislativeMeetingMayPause(): void {
		$result = $this->service(['lifecycle' => 'opened', 'domain' => 'legislative'])
			->transition(meetingId: 'meeting-raad', action: 'pause', currentUserId: 'griffier');

		self::assertTrue($result['success'], $result['message']);
		self::assertSame('paused', $result['meeting']['lifecycle']);
		self::assertSame('paused', $this->saved[0]['lifecycle']);
	}//end testALegislativeMeetingMayPause()

	/**
	 * The other presets refuse what legislative allows: no pause in operations,
	 * no adjourn in corporate, and nothing is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-mwf-002-domain-specific-workflow-presets
	 */
	public function testOperationsMayNotPauseAndCorporateMayNotAdjourn(): void {
		$pause = $this->service(['lifecycle' => 'opened', 'domain' => 'operations'])
			->transition(meetingId: 'meeting-mt', action: 'pause', currentUserId: 'secretaris');
		$adjourn = $this->service(['lifecycle' => 'opened', 'domain' => 'corporate'])
			->transition(meetingId: 'meeting-rvb', action: 'adjourn', currentUserId: 'secretaris');

		self::assertFalse($pause['success']);
		self::assertStringContainsString("not permitted in 'operations' domain", $pause['message']);
		self::assertFalse($adjourn['success']);
		self::assertStringContainsString("not permitted in 'corporate' domain", $adjourn['message']);
		self::assertSame([], $this->saved);
	}//end testOperationsMayNotPauseAndCorporateMayNotAdjourn()

	/**
	 * Scenario REQ-MWF-001-S2: Invalid transition rejected. A draft meeting
	 * cannot be closed, and nothing is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md
	 */
	public function testADraftMeetingCannotBeClosed(): void {
		$result = $this->service(['lifecycle' => 'draft', 'domain' => 'legislative'])
			->transition(meetingId: 'meeting-raad', action: 'close', currentUserId: 'griffier');

		self::assertFalse($result['success']);
		self::assertNull($result['meeting']);
		self::assertStringContainsString('draft', $result['message']);
		self::assertSame([], $this->saved);
	}//end testADraftMeetingCannotBeClosed()

	/**
	 * Scenario REQ-MWF-001-S4: Closed meetings are immutable. No action moves a
	 * closed meeting, and nothing is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md
	 */
	public function testAClosedMeetingAcceptsNoAction(): void {
		foreach (['schedule', 'open', 'pause', 'resume', 'adjourn', 'close'] as $action) {
			$result = $this->service(['lifecycle' => 'closed', 'domain' => 'legislative'])
				->transition(meetingId: 'meeting-raad', action: $action, currentUserId: 'griffier');

			self::assertFalse($result['success'], $action);
			self::assertStringContainsString('closed', $result['message'], $action);
		}

		self::assertSame([], $this->saved);
	}//end testAClosedMeetingAcceptsNoAction()

	/**
	 * Scenario REQ-MWF-003-S5: Invalid action name. An action the service does
	 * not know is refused, naming the valid ones, before the meeting is read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md
	 */
	public function testAnUnknownActionIsRefusedWithTheValidOnes(): void {
		$result = $this->service(['lifecycle' => 'opened', 'domain' => 'legislative'])
			->transition(meetingId: 'abc-123', action: 'invalid', currentUserId: 'griffier');

		self::assertFalse($result['success']);
		self::assertStringContainsString('Unknown action', $result['message']);
		self::assertStringContainsString('schedule, open, pause, resume, adjourn, close', $result['message']);
		self::assertSame([], $this->saved);
	}//end testAnUnknownActionIsRefusedWithTheValidOnes()
}//end class
