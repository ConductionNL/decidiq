<?php

/**
 * The route steps endpoint reads the run only after the subject is reachable.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\ApprovalRouteController;
use OCA\Decidiq\Service\ApprovalRouteConclusionAnnouncer;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\SubjectClearanceService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Task 7.1 of retire-the-stage-approval-engine: the surfaces read the run through one endpoint.
 */
class ApprovalRouteControllerStepsTest extends TestCase {
	/**
	 * @var ApprovalRouteService&MockObject
	 */
	private ApprovalRouteService&MockObject $service;

	/**
	 * Build the controller for a request and a signed-in (or not) user.
	 *
	 * @param array<string, string> $params The request parameters.
	 * @param bool                  $signedIn Whether somebody is signed in.
	 *
	 * @return ApprovalRouteController
	 */
	private function controller(array $params, bool $signedIn = true): ApprovalRouteController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn ? $this->createMock(IUser::class) : null);

		$this->service = $this->createMock(ApprovalRouteService::class);

		return new ApprovalRouteController(
			request: $request,
			service: $this->service,
			announcer: $this->createMock(ApprovalRouteConclusionAnnouncer::class),
			clearanceService: new SubjectClearanceService(),
			userSession: $session,
			groupManager: $this->createMock(IGroupManager::class),
			logger: $this->createMock(LoggerInterface::class),
		);
	}

	/**
	 * A reachable subject answers its run steps.
	 *
	 * @return void
	 */
	public function testAReachableSubjectAnswersItsRunSteps(): void {
		$controller = $this->controller(params: ['subject' => 'item-1', 'subjectSchema' => 'agenda-item']);
		$this->service->expects($this->once())->method('assertSubjectAccessible');
		$this->service->method('runStepsFor')->with('item-1')->willReturn([['task' => 't1', 'status' => 'active']]);

		$response = $controller->steps();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['task' => 't1', 'status' => 'active']], $response->getData()['steps']);
	}

	/**
	 * An unreachable subject is refused before any task is read.
	 *
	 * @return void
	 */
	public function testAnUnreachableSubjectReadsNoTask(): void {
		$controller = $this->controller(params: ['subject' => 'item-1', 'subjectSchema' => 'agenda-item']);
		$this->service->method('assertSubjectAccessible')->willThrowException(new RuntimeException('The subject was not found.'));
		$this->service->expects($this->never())->method('runStepsFor');

		$this->assertSame(400, $controller->steps()->getStatus());
	}

	/**
	 * Nobody signed in, nothing read.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsUnauthorised(): void {
		$controller = $this->controller(params: ['subject' => 'item-1', 'subjectSchema' => 'agenda-item'], signedIn: false);
		$this->service->expects($this->never())->method('runStepsFor');

		$this->assertSame(401, $controller->steps()->getStatus());
	}
}
