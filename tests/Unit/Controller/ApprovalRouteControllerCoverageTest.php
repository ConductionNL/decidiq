<?php

/**
 * ApprovalRouteController paths the other controller tests leave out: an
 * installation without flows, malformed nominations, a requester that is no
 * longer signed in, and the steps route without its subject.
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
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteServiceInterface;
use OCA\Decidiq\Kernel\Contracts\SubjectClearanceServiceInterface;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Decidiq\Controller\ApprovalRouteController::class)]
class ApprovalRouteControllerCoverageTest extends TestCase {

	private const ROUTE = ['id' => 'route-1', 'steps' => [['order' => 1, 'actorType' => 'person', 'actor' => 'wouter']]];

	/**
	 * A request answering the given parameters.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		return $request;
	}//end request()

	/**
	 * Without OpenRegister flows a route cannot be sent, and the reason is answered.
	 *
	 * @return void
	 */
	public function testWithoutFlowsARouteIsRefused(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$engine = $this->createMock(ApprovalRouteServiceInterface::class);
		$engine->expects($this->once())->method('assertSubjectAccessible');

		$controller = new ApprovalRouteController(
			$this->request(['route' => self::ROUTE, 'subject' => 'd-1', 'subjectSchema' => 'decision']),
			$engine,
			$this->createMock(SubjectClearanceServiceInterface::class),
			$session,
			$this->createMock(LoggerInterface::class),
		);
		$response = $controller->instantiate();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Approval routes run on OpenRegister flows, which this installation does not offer.'], $response->getData());
	}//end testWithoutFlowsARouteIsRefused()

	/**
	 * Malformed nominations are sent as none, and a session that lapsed mid-request names no requester.
	 *
	 * @return void
	 */
	public function testMalformedNominationsAndALapsedSession(): void {
		$user    = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$engine = $this->createMock(ApprovalRouteServiceInterface::class);
		$engine->method('stagesFor')->willReturn([]);
		$flows = $this->createMock(ApprovalRouteFlowStarter::class);
		$flows->expects($this->once())->method('send')->with(
			self::ROUTE,
			$this->callback(static fn (array $request): bool => $request['nominations'] === [] && $request['requester'] === '')
		)->willReturn(['run' => 'run-1']);

		$controller = new ApprovalRouteController(
			$this->request(['route' => self::ROUTE, 'subject' => 'd-1', 'subjectSchema' => 'decision', 'nominations' => 'sanne']),
			$engine,
			$this->createMock(SubjectClearanceServiceInterface::class),
			$session,
			$this->createMock(LoggerInterface::class),
			$flows,
		);

		$this->assertSame(Http::STATUS_CREATED, $controller->instantiate()->getStatus());
	}//end testMalformedNominationsAndALapsedSession()

	/**
	 * The steps route needs both the subject and its schema.
	 *
	 * @return void
	 */
	public function testStepsNeedTheSubject(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$engine = $this->createMock(ApprovalRouteServiceInterface::class);
		$engine->expects($this->never())->method('assertSubjectAccessible');

		foreach ([['subject' => 'd-1'], ['subjectSchema' => 'decision']] as $params) {
			$controller = new ApprovalRouteController(
				$this->request($params),
				$engine,
				$this->createMock(SubjectClearanceServiceInterface::class),
				$session,
				$this->createMock(LoggerInterface::class),
			);
			$response = $controller->steps();

			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
			$this->assertSame(['message' => 'subject and subjectSchema are required'], $response->getData());
		}
	}//end testStepsNeedTheSubject()
}//end class
