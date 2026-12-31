<?php

/**
 * The meeting stage endpoint: who may move a meeting, and what a refusal answers.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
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

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\MeetingController;
use OCA\Decidiq\Kernel\Contracts\MeetingPackageServiceInterface;
use OCA\Decidiq\Kernel\Contracts\MeetingRoleGateInterface;
use OCA\Decidiq\Kernel\Contracts\MeetingSeriesServiceInterface;
use OCA\Decidiq\Kernel\Contracts\MeetingServiceInterface;
use OCA\Decidiq\Kernel\Contracts\ProofPackageServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * POST /api/meetings/{id}/lifecycle (MeetingController::lifecycle).
 *
 * @spec openspec/specs/p2-meeting-management/spec.md
 */
class MeetingControllerLifecycleTest extends TestCase {

	/**
	 * The meeting service.
	 *
	 * @var MeetingServiceInterface&MockObject
	 */
	private MeetingServiceInterface&MockObject $meetingService;

	/**
	 * The chair-or-secretary gate.
	 *
	 * @var MeetingRoleGateInterface&MockObject
	 */
	private MeetingRoleGateInterface&MockObject $roleGate;

	/**
	 * Build the controller for a request carrying the action, signed in as $uid.
	 *
	 * @param string      $action The requested action.
	 * @param string|null $uid    The signed-in user, null for none.
	 *
	 * @return MeetingController
	 */
	private function controller(string $action, ?string $uid='member-1'): MeetingController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default=null) => ($key === 'action' ? $action : $default)
		);

		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$this->meetingService = $this->createMock(MeetingServiceInterface::class);
		$this->roleGate       = $this->createMock(MeetingRoleGateInterface::class);

		return new MeetingController(
			request: $request,
			meetingService: $this->meetingService,
			meetingSeriesService: $this->createMock(MeetingSeriesServiceInterface::class),
			packageService: $this->createMock(MeetingPackageServiceInterface::class),
			userSession: $session,
			roleGate: $this->roleGate,
			proofPackageService: $this->createMock(ProofPackageServiceInterface::class),
		);

	}//end controller()

	/**
	 * Scenario: Non-chair attempts to open meeting. A member who is not chair or
	 * secretary gets 403 and the meeting is not moved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-meeting-management/spec.md
	 */
	public function testNonChairAttemptsToOpenMeeting(): void {
		$controller = $this->controller(action: 'open', uid: 'member-1');
		$this->roleGate->expects($this->once())->method('isChairOrSecretary')
			->with('m-1', 'member-1')->willReturn(false);
		$this->meetingService->expects($this->never())->method('transition');

		$response = $controller->lifecycle(id: 'm-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('Only the chair or secretary of the meeting may change its stage.', $response->getData()['message']);

	}//end testNonChairAttemptsToOpenMeeting()

	/**
	 * The chair's step reaches the service with the chair as the actor, and its answer is relayed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-meeting-management/spec.md
	 */
	public function testTheChairsStepIsRelayed(): void {
		$controller = $this->controller(action: 'pause', uid: 'chair-1');
		$this->roleGate->method('isChairOrSecretary')->willReturn(true);
		$answer = ['success' => true, 'meeting' => ['lifecycle' => 'paused'], 'message' => "Meeting transitioned to 'paused'."];
		$this->meetingService->expects($this->once())->method('transition')
			->with('m-1', 'pause', 'chair-1')->willReturn($answer);

		$response = $controller->lifecycle(id: 'm-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame($answer, $response->getData());

	}//end testTheChairsStepIsRelayed()

	/**
	 * A step the service refuses (wrong state, quorum not met) answers 422 with the service's reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-meeting-management/spec.md
	 */
	public function testARefusedStepAnswers422(): void {
		$controller = $this->controller(action: 'open', uid: 'chair-1');
		$this->roleGate->method('isChairOrSecretary')->willReturn(true);
		$this->meetingService->method('transition')
			->willReturn(['success' => false, 'meeting' => null, 'message' => 'Quorum is not met. Cannot open meeting.']);

		$response = $controller->lifecycle(id: 'm-1');

		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		self::assertSame(['message' => 'Quorum is not met. Cannot open meeting.'], $response->getData());

	}//end testARefusedStepAnswers422()

	/**
	 * No session answers 401 and a missing action 422, both before the gate or the service run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p2-meeting-management/spec.md
	 */
	public function testAnonymousAndActionlessRequestsAreRefusedFirst(): void {
		$controller = $this->controller(action: 'open', uid: null);
		$this->roleGate->expects($this->never())->method('isChairOrSecretary');
		$this->meetingService->expects($this->never())->method('transition');
		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->lifecycle(id: 'm-1')->getStatus());

		$controller = $this->controller(action: '', uid: 'chair-1');
		$this->roleGate->expects($this->never())->method('isChairOrSecretary');
		$this->meetingService->expects($this->never())->method('transition');
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $controller->lifecycle(id: 'm-1')->getStatus());

	}//end testAnonymousAndActionlessRequestsAreRefusedFirst()

}//end class
