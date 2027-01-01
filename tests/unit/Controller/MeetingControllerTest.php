<?php

/**
 * Unit tests for MeetingController.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management/tasks.md#task-3.2
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\MeetingController;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\MeetingPackageService;
use OCA\Decidiq\Service\MeetingRoleGate;
use OCA\Decidiq\Service\MeetingSeriesService;
use OCA\Decidiq\Service\MeetingService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\ProofPackageService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MeetingController lifecycle endpoint.
 *
 * Meeting CRUD is delegated to OpenRegister's object API; only the
 * guarded lifecycle transition endpoint lives in this controller.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-meeting-management/tasks.md#task-3.2
 */
class MeetingControllerTest extends TestCase {

	/**
	 * The controller under test.
	 *
	 * @var MeetingController
	 */
	private MeetingController $controller;

	/**
	 * Mock IRequest.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock MeetingService.
	 *
	 * @var MeetingService&MockObject
	 */
	private MeetingService&MockObject $meetingService;

	/**
	 * Mock IUserSession.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock IGroupManager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * Mock ParticipantResolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $participantResolver;

	/**
	 * Mock ProofPackageService.
	 *
	 * @var ProofPackageService&MockObject
	 */
	private ProofPackageService&MockObject $proofPackageService;

	/**
	 * Mock MeetingSeriesService.
	 *
	 * @var MeetingSeriesService&MockObject
	 */
	private MeetingSeriesService&MockObject $seriesService;

	/**
	 * Mock MeetingPackageService.
	 *
	 * @var MeetingPackageService&MockObject
	 */
	private MeetingPackageService&MockObject $packageService;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(type: IRequest::class);
		$this->meetingService = $this->createMock(type: MeetingService::class);
		$this->seriesService = $this->createMock(type: MeetingSeriesService::class);
		$this->packageService = $this->createMock(type: MeetingPackageService::class);
		$this->userSession = $this->createMock(type: IUserSession::class);
		$this->groupManager = $this->createMock(type: IGroupManager::class);
		$this->participantResolver = $this->createMock(type: ParticipantResolver::class);
		$this->proofPackageService = $this->createMock(type: ProofPackageService::class);

		// Default: authenticated user present.
		$mockUser = $this->createMock(type: IUser::class);
		$mockUser->method('getUID')->willReturn('testuser');
		$mockUser->method('getDisplayName')->willReturn('Test User');
		$this->userSession->method('getUser')->willReturn($mockUser);

		$this->controller = new MeetingController(
			request: $this->request,
			meetingService: $this->meetingService,
			meetingSeriesService: $this->seriesService,
			packageService: $this->packageService,
			userSession: $this->userSession,
			roleGate: new MeetingRoleGate(
				groupManager: $this->groupManager,
				participantResolver: $this->participantResolver
			),
			proofPackageService: $this->proofPackageService,
		);

	}//end setUp()

	/**
	 * Test that a valid action returns HTTP 200 with the updated meeting.
	 *
	 * @return void
	 */
	public function testLifecycleReturnsOkOnSuccess(): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-000000000001';
		$meeting = ['lifecycle' => 'opened', 'id' => $uuid];

		$this->request->method('getParam')
			->with('action', '')
			->willReturn('open');

		$this->meetingService->expects($this->once())
			->method('transition')
			->with(meetingId: $uuid, action: 'open')
			->willReturn(['success' => true, 'meeting' => $meeting, 'message' => "Meeting transitioned to 'opened'."]);

		$result = $this->chairController()->lifecycle(id: $uuid);

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertTrue(condition: $result->getData()['success']);

	}//end testLifecycleReturnsOkOnSuccess()

	/**
	 * Test that an invalid transition returns HTTP 422.
	 *
	 * @return void
	 */
	public function testLifecycleReturnsUnprocessableOnInvalidTransition(): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-000000000002';

		$this->request->method('getParam')
			->with('action', '')
			->willReturn('pause');

		$this->meetingService->expects($this->once())
			->method('transition')
			->with(meetingId: $uuid, action: 'pause')
			->willReturn([
				'success' => false,
				'meeting' => null,
				'message' => "Cannot 'pause' a meeting in 'draft' state.",
			]);

		$result = $this->chairController()->lifecycle(id: $uuid);

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'message', array: $result->getData());

	}//end testLifecycleReturnsUnprocessableOnInvalidTransition()

	/**
	 * Test that a missing action parameter returns HTTP 422.
	 *
	 * @return void
	 */
	public function testLifecycleReturnsBadRequestWhenActionMissing(): void {
		$this->request->method('getParam')
			->with('action', '')
			->willReturn('');

		$this->meetingService->expects($this->never())
			->method('transition');

		$result = $this->chairController()->lifecycle(id: 'some-uuid');

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'message', array: $result->getData());

	}//end testLifecycleReturnsBadRequestWhenActionMissing()

	/**
	 * Test that meeting-not-found returns HTTP 422 (service returns failure).
	 *
	 * @return void
	 */
	public function testLifecycleReturnsUnprocessableWhenMeetingNotFound(): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-000099999999';

		$this->request->method('getParam')
			->with('action', '')
			->willReturn('open');

		$this->meetingService->expects($this->once())
			->method('transition')
			->willReturn([
				'success' => false,
				'meeting' => null,
				'message' => "Meeting '$uuid' not found.",
			]);

		$result = $this->chairController()->lifecycle(id: $uuid);

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $result->getStatus());
		self::assertStringContainsString(
			needle: 'not found',
			haystack: $result->getData()['message']
		);

	}//end testLifecycleReturnsUnprocessableWhenMeetingNotFound()

	/**
	 * Test that an unauthenticated request returns HTTP 401.
	 *
	 * @return void
	 */
	public function testLifecycleReturnsUnauthorizedWhenNotAuthenticated(): void {
		// Override the default mock to return null (unauthenticated).
		$unauthSession = $this->createMock(type: IUserSession::class);
		$unauthSession->method('getUser')->willReturn(null);

		$controller = new MeetingController(
			request: $this->request,
			meetingService: $this->meetingService,
			meetingSeriesService: $this->seriesService,
			packageService: $this->packageService,
			userSession: $unauthSession,
			roleGate: new MeetingRoleGate(
				groupManager: $this->groupManager,
				participantResolver: $this->participantResolver
			),
			proofPackageService: $this->proofPackageService,
		);

		$this->request->method('getParam')
			->with('action', '')
			->willReturn('open');

		$this->meetingService->expects($this->never())
			->method('transition');

		$result = $controller->lifecycle(id: 'some-uuid');

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());

	}//end testLifecycleReturnsUnauthorizedWhenNotAuthenticated()

	/**
	 * Proof package: chair/secretary role yields 200 with the package summary.
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 *
	 * @return void
	 */
	public function testProofPackageReturnsOkForChair(): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-000000000010';

		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->participantResolver->method('hasRole')
			->with(meetingId: $uuid, nextcloudUid: 'testuser', roles: ['chair', 'secretary'])
			->willReturn(true);

		$this->proofPackageService->expects($this->once())
			->method('assemble')
			->with(meetingId: $uuid, generatedBy: 'Test User')
			->willReturn(
				[
					'files' => ['Decidesk/Raad/2026-06-12 Raadsvergadering/Minutes/Proof package 2026-06-12 1000.json'],
					'sha256' => str_repeat('a', 64),
					'generatedAt' => '2026-06-12T10:00:00+00:00',
				]
			);

		$result = $this->controller->proofPackage(id: $uuid);

		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertSame(expected: str_repeat('a', 64), actual: $result->getData()['sha256']);

	}//end testProofPackageReturnsOkForChair()

	/**
	 * Proof package: NC admin passes without a meeting role (fallback).
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 *
	 * @return void
	 */
	public function testProofPackageAllowsNcAdminFallback(): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-000000000011';

		$this->groupManager->method('isAdmin')->with('testuser')->willReturn(true);
		$this->participantResolver->expects($this->never())->method('hasRole');

		$this->proofPackageService->method('assemble')
			->willReturn(['files' => [], 'sha256' => str_repeat('b', 64), 'generatedAt' => 'now']);

		$result = $this->controller->proofPackage(id: $uuid);

		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());

	}//end testProofPackageAllowsNcAdminFallback()

	/**
	 * Proof package: a participant without chair/secretary role gets 403
	 * (fail closed) and the service is never invoked.
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 *
	 * @return void
	 */
	public function testProofPackageReturnsForbiddenWithoutRole(): void {
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->participantResolver->method('hasRole')->willReturn(false);

		$this->proofPackageService->expects($this->never())->method('assemble');

		$result = $this->controller->proofPackage(id: 'some-uuid');

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $result->getStatus());

	}//end testProofPackageReturnsForbiddenWithoutRole()

	/**
	 * Proof package: unauthenticated request gets 401, no service call.
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 *
	 * @return void
	 */
	public function testProofPackageReturnsUnauthorizedWhenNotAuthenticated(): void {
		$unauthSession = $this->createMock(type: IUserSession::class);
		$unauthSession->method('getUser')->willReturn(null);

		$controller = new MeetingController(
			request: $this->request,
			meetingService: $this->meetingService,
			meetingSeriesService: $this->seriesService,
			packageService: $this->packageService,
			userSession: $unauthSession,
			roleGate: new MeetingRoleGate(
				groupManager: $this->groupManager,
				participantResolver: $this->participantResolver
			),
			proofPackageService: $this->proofPackageService,
		);

		$this->proofPackageService->expects($this->never())->method('assemble');

		$result = $controller->proofPackage(id: 'some-uuid');

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());

	}//end testProofPackageReturnsUnauthorizedWhenNotAuthenticated()

	/**
	 * Proof package: unknown meeting maps MissingObjectException to 404.
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 *
	 * @return void
	 */
	public function testProofPackageReturnsNotFoundForUnknownMeeting(): void {
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->proofPackageService->method('assemble')
			->willThrowException(new MissingObjectException(message: 'Meeting "x" not found.'));

		$result = $this->controller->proofPackage(id: 'x');

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $result->getStatus());

	}//end testProofPackageReturnsNotFoundForUnknownMeeting()

	/**
	 * Proof package: backend unavailability maps RuntimeException to 503.
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 *
	 * @return void
	 */
	public function testProofPackageReturnsServiceUnavailableOnRuntimeError(): void {
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->proofPackageService->method('assemble')
			->willThrowException(new \RuntimeException('Files backend unavailable.', 503));

		$result = $this->controller->proofPackage(id: 'some-uuid');

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $result->getStatus());

	}//end testProofPackageReturnsServiceUnavailableOnRuntimeError()

	/**
	 * Test that createSeries returns HTTP 200 with the generation result.
	 *
	 * @return void
	 */
	public function testCreateSeriesReturnsOkOnSuccess(): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-000000000010';
		$pattern = ['frequency' => 'monthly', 'interval' => 1, 'until' => '2026-12-31'];

		$this->request->method('getParam')
			->willReturnCallback(static fn (string $key, mixed $default = null): mixed => (($key === 'pattern') ? $pattern : $default));

		$this->seriesService->expects($this->once())
			->method('generateSeries')
			->with(meetingId: $uuid, pattern: $pattern + ['standingAgenda' => ''], actor: 'testuser')
			->willReturn([
				'success' => true,
				'series' => 'board-meeting-2026',
				'instances' => [['id' => 'i1'], ['id' => 'i2']],
				'truncated' => false,
				'message' => 'Generated 2 meeting instance(s) in series board-meeting-2026.',
			]);

		$result = $this->controller->createSeries(id: $uuid);

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertSame(expected: 'board-meeting-2026', actual: $result->getData()['series']);

	}//end testCreateSeriesReturnsOkOnSuccess()

	/**
	 * Test that createSeries rejects a missing pattern with HTTP 422.
	 *
	 * @return void
	 */
	public function testCreateSeriesRejectsMissingPattern(): void {
		$this->request->method('getParam')
			->with('pattern', null)
			->willReturn(null);

		$this->seriesService->expects($this->never())
			->method('generateSeries');

		$result = $this->controller->createSeries(id: 'some-uuid');

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $result->getStatus());

	}//end testCreateSeriesRejectsMissingPattern()

	/**
	 * Test that createSeries returns HTTP 401 for anonymous callers.
	 *
	 * @return void
	 */
	public function testCreateSeriesReturnsUnauthorizedWhenNotAuthenticated(): void {
		$unauthSession = $this->createMock(type: IUserSession::class);
		$unauthSession->method('getUser')->willReturn(null);

		$controller = new MeetingController(
			request: $this->request,
			meetingService: $this->meetingService,
			meetingSeriesService: $this->seriesService,
			packageService: $this->packageService,
			userSession: $unauthSession,
			roleGate: new MeetingRoleGate(
				groupManager: $this->groupManager,
				participantResolver: $this->participantResolver
			),
			proofPackageService: $this->proofPackageService,
		);

		$this->seriesService->expects($this->never())
			->method('generateSeries');

		$result = $controller->createSeries(id: 'some-uuid');

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());

	}//end testCreateSeriesReturnsUnauthorizedWhenNotAuthenticated()

	/**
	 * Test that createSeries passes the named standing agenda on to the service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	public function testCreateSeriesPassesTheStandingAgendaOn(): void {
		$pattern = ['frequency' => 'weekly', 'interval' => 1, 'until' => '2026-12-31'];
		$this->request->method('getParam')
			->willReturnCallback(static fn (string $key, mixed $default = null): mixed => (['pattern' => $pattern, 'standingAgenda' => ' tpl-weekly '][$key] ?? $default));

		$this->seriesService->expects($this->once())
			->method('generateSeries')
			->with(meetingId: 'some-uuid', pattern: $pattern + ['standingAgenda' => 'tpl-weekly'], actor: 'testuser')
			->willReturn(['success' => true, 'series' => 's', 'instances' => [], 'truncated' => false, 'message' => 'ok']);

		self::assertSame(expected: Http::STATUS_OK, actual: $this->controller->createSeries(id: 'some-uuid')->getStatus());
	}//end testCreateSeriesPassesTheStandingAgendaOn()

	/**
	 * Test that createSeries maps a service failure to HTTP 422.
	 *
	 * @return void
	 */
	public function testCreateSeriesReturnsUnprocessableOnServiceFailure(): void {
		$this->request->method('getParam')
			->willReturnCallback(static fn (string $key, mixed $default = null): mixed => (($key === 'pattern') ? ['frequency' => 'yearly'] : $default));

		$this->seriesService->expects($this->once())
			->method('generateSeries')
			->willReturn([
				'success' => false,
				'series' => null,
				'instances' => [],
				'truncated' => false,
				'message' => 'frequency must be one of: daily, weekly, monthly.',
			]);

		$result = $this->controller->createSeries(id: 'some-uuid');

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $result->getStatus());
		self::assertStringContainsString(needle: 'frequency', haystack: $result->getData()['message']);

	}//end testCreateSeriesReturnsUnprocessableOnServiceFailure()

	/**
	 * Test that assemblePackage returns HTTP 200 with the package result.
	 *
	 * @return void
	 */
	public function testAssemblePackageReturnsOkOnSuccess(): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-000000000020';

		$this->packageService->expects($this->once())
			->method('assemble')
			->with(meetingId: $uuid, userId: 'testuser')
			->willReturn([
				'success' => true,
				'path' => 'Decidesk/2026-06-12 Board meeting/Meeting package',
				'items' => 3,
				'files' => 2,
				'skipped' => [],
				'message' => 'Meeting package assembled: 3 agenda item(s), 2 document(s).',
			]);

		$result = $this->controller->assemblePackage(id: $uuid);

		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertSame(expected: 3, actual: $result->getData()['items']);

	}//end testAssemblePackageReturnsOkOnSuccess()

	/**
	 * Test that assemblePackage maps meeting-not-found to HTTP 422.
	 *
	 * @return void
	 */
	public function testAssemblePackageReturnsUnprocessableWhenMeetingNotFound(): void {
		$this->packageService->expects($this->once())
			->method('assemble')
			->willReturn([
				'success' => false,
				'path' => null,
				'items' => 0,
				'files' => 0,
				'skipped' => [],
				'message' => 'Meeting not found.',
			]);

		$result = $this->controller->assemblePackage(id: 'unknown-uuid');

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $result->getStatus());

	}//end testAssemblePackageReturnsUnprocessableWhenMeetingNotFound()

	/**
	 * Test that assemblePackage returns HTTP 401 for anonymous callers.
	 *
	 * @return void
	 */
	public function testAssemblePackageReturnsUnauthorizedWhenNotAuthenticated(): void {
		$unauthSession = $this->createMock(type: IUserSession::class);
		$unauthSession->method('getUser')->willReturn(null);

		$controller = new MeetingController(
			request: $this->request,
			meetingService: $this->meetingService,
			meetingSeriesService: $this->seriesService,
			packageService: $this->packageService,
			userSession: $unauthSession,
			roleGate: new MeetingRoleGate(
				groupManager: $this->groupManager,
				participantResolver: $this->participantResolver
			),
			proofPackageService: $this->proofPackageService,
		);

		$this->packageService->expects($this->never())
			->method('assemble');

		$result = $controller->assemblePackage(id: 'some-uuid');

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());

	}//end testAssemblePackageReturnsUnauthorizedWhenNotAuthenticated()

	/**
	 * Build a controller whose role gate runs the REAL ParticipantResolver::hasRole()
	 * over the given participant rows, so the answer comes from the same code the
	 * server guards use.
	 *
	 * @param array<int, array<string, mixed>> $participants Participant rows of the meeting
	 * @param bool                             $isAdmin      Whether the caller is an NC admin
	 * @param IUserSession|null                $session      Session override (null keeps the default)
	 *
	 * @return MeetingController
	 */
	private function controllerWithParticipants(array $participants, bool $isAdmin=false, ?IUserSession $session=null): MeetingController {
		$resolver = $this->getMockBuilder(className: ParticipantResolver::class)
			->disableOriginalConstructor()
			->onlyMethods(methods: ['resolveMeetingParticipants', 'resolveGovernanceBodyId'])
			->getMock();
		// Roles come from these participant rows only; the body's memberships are covered by ParticipantResolverMembershipRolesTest.
		$resolver->method('resolveGovernanceBodyId')->willReturn(null);
		$resolver->method('resolveMeetingParticipants')->willReturn($participants);

		$groupManager = $this->createMock(type: IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);

		return new MeetingController(
			request: $this->request,
			meetingService: $this->meetingService,
			meetingSeriesService: $this->seriesService,
			packageService: $this->packageService,
			userSession: ($session ?? $this->userSession),
			roleGate: new MeetingRoleGate(
				groupManager: $groupManager,
				participantResolver: $resolver
			),
			proofPackageService: $this->proofPackageService,
		);

	}//end controllerWithParticipants()

	/**
	 * My roles: a secretary of the meeting is answered as secretary, not chair.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
	 */
	public function testMyRolesAnswersSecretary(): void {
		$controller = $this->controllerWithParticipants(
			participants: [
				['nextcloudUserId' => 'someone-else', 'role' => 'chair'],
				['nextcloudUserId' => 'testuser', 'role' => 'secretary'],
			]
		);

		$result = $controller->myRoles(meetingId: 'meeting-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertSame(
			expected: ['chair' => false, 'secretary' => true, 'admin' => false],
			actual: $result->getData()
		);

	}//end testMyRolesAnswersSecretary()

	/**
	 * My roles: a plain member holds none of the roles.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
	 */
	public function testMyRolesAnswersNoRoleForAMember(): void {
		$controller = $this->controllerWithParticipants(
			participants: [
				['nextcloudUserId' => 'testuser', 'role' => 'member'],
			]
		);

		$result = $controller->myRoles(meetingId: 'meeting-1');

		self::assertSame(
			expected: ['chair' => false, 'secretary' => false, 'admin' => false],
			actual: $result->getData()
		);

	}//end testMyRolesAnswersNoRoleForAMember()

	/**
	 * My roles: an NC admin is answered as admin (the reorder endpoint accepts admins).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
	 */
	public function testMyRolesAnswersAdmin(): void {
		$controller = $this->controllerWithParticipants(participants: [], isAdmin: true);

		$result = $controller->myRoles(meetingId: 'meeting-1');

		self::assertSame(
			expected: ['chair' => false, 'secretary' => false, 'admin' => true],
			actual: $result->getData()
		);

	}//end testMyRolesAnswersAdmin()

	/**
	 * My roles: an anonymous request gets 401 and no roles.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
	 */
	public function testMyRolesReturnsUnauthorizedWhenNotAuthenticated(): void {
		$unauthSession = $this->createMock(type: IUserSession::class);
		$unauthSession->method('getUser')->willReturn(null);

		$controller = $this->controllerWithParticipants(
			participants: [['nextcloudUserId' => 'testuser', 'role' => 'chair']],
			session: $unauthSession
		);

		$result = $controller->myRoles(meetingId: 'meeting-1');

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());
		self::assertArrayNotHasKey(key: 'chair', array: $result->getData());

	}//end testMyRolesReturnsUnauthorizedWhenNotAuthenticated()

	/**
	 * A controller whose caller (testuser) chairs the meeting.
	 *
	 * @return MeetingController
	 */
	private function chairController(): MeetingController {
		return $this->controllerWithParticipants(participants: [['nextcloudUserId' => 'testuser', 'role' => 'chair']]);

	}//end chairController()

	/**
	 * Stage buttons: the chair is told the stage and the steps the server allows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-001-the-chair-moves-a-meeting-through-its-stages
	 */
	public function testTransitionsAnswersTheChairsSteps(): void {
		$this->meetingService->expects($this->once())
			->method('availableActionsFor')
			->with(meetingId: 'meeting-1', userId: 'testuser')
			->willReturn(['lifecycle' => 'scheduled', 'actions' => ['open', 'close']]);

		$result = $this->chairController()->transitions(id: 'meeting-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertSame(
			expected: ['lifecycle' => 'scheduled', 'actions' => ['open', 'close']],
			actual: $result->getData()
		);

	}//end testTransitionsAnswersTheChairsSteps()

	/**
	 * Stage buttons: a plain member is told the stage and no steps.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-001-the-chair-moves-a-meeting-through-its-stages
	 */
	public function testTransitionsAnswersNoStepsForAMember(): void {
		$this->meetingService->method('availableActionsFor')
			->willReturn(['lifecycle' => 'scheduled', 'actions' => ['open', 'close']]);

		$controller = $this->controllerWithParticipants(
			participants: [['nextcloudUserId' => 'testuser', 'role' => 'member']]
		);
		$result = $controller->transitions(id: 'meeting-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertSame(
			expected: ['lifecycle' => 'scheduled', 'actions' => []],
			actual: $result->getData()
		);

	}//end testTransitionsAnswersNoStepsForAMember()

	/**
	 * Stage buttons: a meeting the caller cannot read answers 404.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-001-the-chair-moves-a-meeting-through-its-stages
	 */
	public function testTransitionsAnswersNotFound(): void {
		$this->meetingService->method('availableActionsFor')->willReturn(null);

		$result = $this->chairController()->transitions(id: 'meeting-x');

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $result->getStatus());

	}//end testTransitionsAnswersNotFound()

	/**
	 * Stage buttons: an anonymous caller gets 401.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-001-the-chair-moves-a-meeting-through-its-stages
	 */
	public function testTransitionsReturnsUnauthorizedWhenNotAuthenticated(): void {
		$unauthSession = $this->createMock(type: IUserSession::class);
		$unauthSession->method('getUser')->willReturn(null);
		$this->meetingService->expects($this->never())->method('availableActionsFor');

		$controller = $this->controllerWithParticipants(participants: [], session: $unauthSession);

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $controller->transitions(id: 'meeting-1')->getStatus());

	}//end testTransitionsReturnsUnauthorizedWhenNotAuthenticated()

	/**
	 * Stage buttons: a member who posts a step anyway is refused, and the
	 * meeting is not touched.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-001-the-chair-moves-a-meeting-through-its-stages
	 */
	public function testLifecycleIsRefusedForAMember(): void {
		$this->request->method('getParam')->with('action', '')->willReturn('open');
		$this->meetingService->expects($this->never())->method('transition');

		$controller = $this->controllerWithParticipants(
			participants: [['nextcloudUserId' => 'testuser', 'role' => 'member']]
		);
		$result = $controller->lifecycle(id: 'meeting-1');

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $result->getStatus());

	}//end testLifecycleIsRefusedForAMember()

	/**
	 * Stage buttons: the transitions route is registered as a GET.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-msb-001-the-chair-moves-a-meeting-through-its-stages
	 */
	public function testTransitionsRouteIsRegistered(): void {
		$routes = (new \OCA\Decidiq\Middleware\Support\ApiPathAliases())->expanded(routes: require __DIR__ . '/../../../appinfo/routes.php');
		// The declared routes; their /api/v1/ aliases are pinned by ApiPathAliasesTest.
		$routes['routes'] = array_values(
			array_filter(
				$routes['routes'],
				static fn (array $route): bool => str_ends_with((string) ($route['postfix'] ?? ''), 'v1') === false
			)
		);
		$found = array_filter(
			$routes['routes'],
			static fn (array $r): bool => $r['name'] === 'meeting#transitions'
		);

		self::assertCount(1, $found);
		$route = array_values($found)[0];
		self::assertSame('/api/meetings/{id}/transitions', $route['url']);
		self::assertSame('GET', $route['verb']);

	}//end testTransitionsRouteIsRegistered()
}//end class
