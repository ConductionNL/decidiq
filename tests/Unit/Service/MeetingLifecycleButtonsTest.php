<?php

/**
 * The lifecycle steps a meeting offers in each state: a draft can be scheduled
 * or cancelled, an opened meeting can be paused, adjourned or closed.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Lifecycle\MeetingTransitionGuard;
use OCA\Decidiq\Service\GovernanceScopeGuard;
use OCA\Decidiq\Service\MeetingCostService;
use OCA\Decidiq\Service\MeetingService;
use OCA\Decidiq\Service\WorkflowService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Scenario tests for the lifecycle buttons of meeting-detail-view.
 */
class MeetingLifecycleButtonsTest extends TestCase {

	/**
	 * The service over stubs; the available steps read no collaborator.
	 *
	 * @return MeetingService
	 */
	private function service(): MeetingService {
		return new MeetingService(
			container: $this->createStub(ContainerInterface::class),
			logger: $this->createStub(LoggerInterface::class),
			workflowService: $this->createStub(WorkflowService::class),
			transitionGuard: $this->createStub(MeetingTransitionGuard::class),
			meetingCostService: $this->createStub(MeetingCostService::class),
			scopeGuard: $this->createStub(GovernanceScopeGuard::class),
			objectService: $this->createStub(ObjectServiceInterface::class),
		);

	}//end service()

	/**
	 * A draft is scheduled or cancelled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-detail-view/spec.md
	 */
	public function testADraftOffersScheduleAndCancel(): void {
		self::assertSame(expected: ['schedule', 'cancel'], actual: $this->service()->getAvailableActions('draft'));

	}//end testADraftOffersScheduleAndCancel()

	/**
	 * An opened meeting is paused, adjourned or closed, and not cancelled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-detail-view/spec.md
	 */
	public function testAnOpenedMeetingOffersPauseAdjournAndClose(): void {
		self::assertSame(expected: ['pause', 'adjourn', 'close'], actual: $this->service()->getAvailableActions('opened'));

	}//end testAnOpenedMeetingOffersPauseAdjournAndClose()

	/**
	 * A closed or cancelled meeting offers no step.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-detail-view/spec.md
	 */
	public function testAFinishedMeetingOffersNothing(): void {
		self::assertSame(expected: [], actual: $this->service()->getAvailableActions('closed'));
		self::assertSame(expected: [], actual: $this->service()->getAvailableActions('cancelled'));

	}//end testAFinishedMeetingOffersNothing()
}//end class
