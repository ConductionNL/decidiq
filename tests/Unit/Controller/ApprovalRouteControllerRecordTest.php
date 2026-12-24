<?php

/**
 * Unit tests for ApprovalRouteController — recording actions, refused
 * clearance questions and the caller-principal fallback.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\ApprovalRouteController;
use OCA\Decidiq\Service\ApprovalPrincipal;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\SubjectClearanceService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Recording an approval action, and the refusals around it.
 */
#[CoversClass(\OCA\Decidiq\Controller\ApprovalRouteController::class)]
#[UsesClass(\OCA\Decidiq\Service\SubjectClearanceService::class)]
class ApprovalRouteControllerRecordTest extends TestCase {

	/**
	 * Mock request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock route engine.
	 *
	 * @var ApprovalRouteService&MockObject
	 */
	private ApprovalRouteService&MockObject $service;

	/**
	 * Mock seam that records an action on a run step.
	 *
	 * @var \OCA\Decidiq\Kernel\Contracts\ApprovalRouteCommandServiceInterface&MockObject
	 */
	private \OCA\Decidiq\Kernel\Contracts\ApprovalRouteCommandServiceInterface&MockObject $runActions;

	/**
	 * Mock session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;


	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->service = $this->createMock(ApprovalRouteService::class);
		$this->runActions = $this->createMock(\OCA\Decidiq\Kernel\Contracts\ApprovalRouteCommandServiceInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * Build the controller.
	 *
	 * @return ApprovalRouteController
	 */
	private function controller(): ApprovalRouteController {
		return new ApprovalRouteController(
			request: $this->request,
			service: $this->service,
			clearanceService: new SubjectClearanceService(),
			userSession: $this->session,
			logger: $this->logger,
			runActions: $this->runActions,
		);

	}//end controller()

	/**
	 * A user with the given uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser&MockObject
	 */
	private function user(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;

	}//end user()

	/**
	 * Request parameters answered from a map, falling back to the default.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return void
	 */
	private function params(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => array_key_exists($key, $params) ? $params[$key] : $default
		);

	}//end params()

	/**
	 * Recording without a session is refused before anything is read or written.
	 *
	 * @return void
	 */
	public function testRecordAnonymousIs401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->runActions->expects($this->never())->method('recordAction');

		$result = $this->controller()->record();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());
		self::assertSame(['message' => 'Unauthorized'], $result->getData());

	}//end testRecordAnonymousIs401()

	/**
	 * The actor is the session user, never the body; defaults fill missing fields.
	 *
	 * @return void
	 */
	public function testRecordTakesTheActorFromTheSessionAndCompletesTheRunStep(): void {
		$this->session->method('getUser')->willReturn($this->user('alice'));
		$this->params([
			'subject' => 'subj-1',
			'subjectSchema' => 'decision',
			'step' => 2,
			'actor' => 'mallory',
			'action' => 'approve',
			'comment' => 'fine',
		]);

		$expected = [
			'subject' => 'subj-1',
			'subjectSchema' => 'decision',
			'step' => 2,
			'actor' => 'alice',
			'actorType' => 'user',
			'onBehalfOf' => '',
			'mandate' => '',
			'action' => 'approve',
			'returnToStep' => null,
			'comment' => 'fine',
			'advice' => '',
		];
		$this->service->method('runStepsFor')->with('subj-1')->willReturn([['status' => 'active', 'task' => 't1']]);
		$this->runActions->expects($this->once())->method('recordAction')->with($expected)->willReturn(['recorded' => true, 'completed' => false]);

		$result = $this->controller()->record();

		self::assertSame(Http::STATUS_CREATED, $result->getStatus());
		self::assertSame(['recorded' => true, 'completed' => false], $result->getData());

	}//end testRecordTakesTheActorFromTheSessionAndCompletesTheRunStep()

	/**
	 * A subject with no step waiting on a person (stage rows of the retired engine only) has nothing to act on.
	 *
	 * @return void
	 */
	public function testRecordOnASubjectWithoutAnOpenRunStepIsRefused(): void {
		$this->session->method('getUser')->willReturn($this->user('alice'));
		$this->params(['subject' => 'subj-1', 'subjectSchema' => 'decision', 'action' => 'approve']);
		$this->service->method('runStepsFor')->willReturn([]);
		$this->runActions->expects($this->never())->method('recordAction');

		$result = $this->controller()->record();

		self::assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());
		self::assertSame('This subject has no step waiting on a person; there is nothing to act on.', $result->getData()['message']);
	}//end testRecordOnASubjectWithoutAnOpenRunStepIsRefused()

	/**
	 * An engine refusal is a 400 carrying the reason, logged, and nothing is announced.
	 *
	 * @return void
	 */
	public function testRecordRefusedIs400WithReason(): void {
		$this->session->method('getUser')->willReturn($this->user('alice'));
		$this->params(['subject' => 'subj-1', 'subjectSchema' => 'decision', 'action' => 'approve']);
		$this->service->method('runStepsFor')->willReturn([['status' => 'active', 'task' => 't1']]);
		$this->runActions->method('recordAction')->willThrowException(new \DomainException('You are not the approver of this step.'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: an approval action was refused',
			['app' => 'decidiq', 'subject' => 'subj-1', 'reason' => 'You are not the approver of this step.']
		);

		$result = $this->controller()->record();

		self::assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());
		self::assertSame(['message' => 'You are not the approver of this step.'], $result->getData());

	}//end testRecordRefusedIs400WithReason()

	/**
	 * A subject the caller cannot reach gets a 400 with the reason, not the clearance.
	 *
	 * @return void
	 */
	public function testClearanceForAnUnreachableSubjectIs400(): void {
		$this->session->method('getUser')->willReturn($this->user('alice'));
		$this->params(['subject' => 'subj-1', 'subjectSchema' => 'decision']);
		$this->service->expects($this->once())->method('assertSubjectAccessible')->with('subj-1', 'decision')
			->willThrowException(new \RuntimeException('Subject not found'));
		$this->service->expects($this->never())->method('routesWithStagesFor');
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: could not answer a clearance question',
			['app' => 'decidiq', 'subject' => 'subj-1', 'reason' => 'Subject not found']
		);

		$result = $this->controller()->clearance();

		self::assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());
		self::assertSame(['message' => 'Subject not found'], $result->getData());

	}//end testClearanceForAnUnreachableSubjectIs400()

	/**
	 * A subject in another app's register is checked in that register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-008)
	 */
	public function testClearancePassesTheSubjectsRegister(): void {
		$this->session->method('getUser')->willReturn($this->user(uid: 'alice'));
		$this->params(params: ['subject' => 'doc-1', 'subjectSchema' => 'informatieobject', 'subjectRegister' => 'dossiq']);
		$this->service->expects($this->once())->method('assertSubjectAccessible')
			->with('doc-1', 'informatieobject', 'dossiq')
			->willThrowException(new \RuntimeException('Subject not found'));

		$result = $this->controller()->clearance();

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $result->getStatus());

	}//end testClearancePassesTheSubjectsRegister()

	/**
	 * Instantiating without a session is refused before the engine is touched.
	 *
	 * @return void
	 */
	public function testInstantiateAnonymousIs401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->service->expects($this->never())->method('assertSubjectAccessible');
		$this->runActions->expects($this->never())->method('holdRoute');

		$result = $this->controller()->instantiate();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());
		self::assertSame(['message' => 'Unauthorized'], $result->getData());

	}//end testInstantiateAnonymousIs401()

	/**
	 * Requests missing the route, subject or schema are a 400.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function incompleteInstantiateRequests(): array {
		return [
			'route not an array' => [['route' => 'x', 'subject' => 's', 'subjectSchema' => 'd']],
			'no subject' => [['route' => [], 'subjectSchema' => 'd']],
			'no schema' => [['route' => [], 'subject' => 's']],
		];

	}//end incompleteInstantiateRequests()

	/**
	 * Requests missing the route, subject or schema are a 400 and write nothing.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('incompleteInstantiateRequests')]
	public function testInstantiateIncompleteRequestIs400(array $params): void {
		$this->session->method('getUser')->willReturn($this->user('alice'));
		$this->params($params);
		$this->service->expects($this->never())->method('assertSubjectAccessible');
		$this->runActions->expects($this->never())->method('holdRoute');

		$result = $this->controller()->instantiate();

		self::assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());
		self::assertSame(['message' => 'route, subject and subjectSchema are required'], $result->getData());

	}//end testInstantiateIncompleteRequestIs400()

}//end class
