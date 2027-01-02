<?php

/**
 * Tests: Send for approval starts a flow run, and a route already under way on the old engine stays there.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-008-routes-that-run-on-the-old-engine-finish-there
 */
#[CoversClass(\OCA\Decidiq\Controller\ApprovalRouteController::class)]
class ApprovalRouteControllerFlowSendTest extends TestCase {

	private const ROUTE = [
		'id' => 'route-1',
		'steps' => [['order' => 1, 'stageType' => 'decisive', 'actorType' => 'person', 'actor' => 'wouter']],
	];

	/**
	 * @var ApprovalRouteServiceInterface&MockObject
	 */
	private $engine;

	/**
	 * @var ApprovalRouteFlowStarter&MockObject
	 */
	private $flows;

	/**
	 * @param array<string, mixed> $params The request.
	 *
	 * @return ApprovalRouteController The controller.
	 */
	private function controller(array $params): ApprovalRouteController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));

		// The server's IUser::getUID() declares no return type, so an unconfigured
		// mock answers null there and requester() throws a TypeError; name the user.
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->engine = $this->createMock(ApprovalRouteServiceInterface::class);
		$this->flows  = $this->createMock(ApprovalRouteFlowStarter::class);

		return new ApprovalRouteController(
			$request,
			$this->engine,
			$this->createMock(SubjectClearanceServiceInterface::class),
			$session,
			$this->createMock(LoggerInterface::class),
			$this->flows
		);
	}//end controller()

	/**
	 * A template route sent for a decision starts a run and writes no decidiq stage.
	 */
	public function testATemplateRouteForADecisionStartsAFlowRun(): void {
		$controller = $this->controller(['route' => self::ROUTE, 'subject' => 'd-1', 'subjectSchema' => 'decision']);
		$this->engine->expects($this->once())->method('assertSubjectAccessible')->with('d-1', 'decision');
		$this->engine->method('stagesFor')->willReturn([]);
		$this->flows->expects($this->once())
			->method('send')
			->with(
				self::ROUTE,
				$this->callback(
					callback: static fn (array $sent): bool => $sent['subject'] === 'd-1' && $sent['subjectSchema'] === 'decision' && $sent['stages'] === []
				)
			)
			->willReturn(['run' => 'run-42', 'flow' => 'flow-9']);

		$response = $controller->instantiate();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['stages' => [], 'run' => 'run-42'], $response->getData());
	}//end testATemplateRouteForADecisionStartsAFlowRun()

	/**
	 * Every send runs as a flow: an ad-hoc route on a decision and on an agenda
	 * item each start one run, and no stage row is written (task 1.1).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAnAdhocRouteOnADecisionAndOnAnAgendaItemEachStartOneRun(): void {
		$route = ['origin' => 'adhoc', 'steps' => [['order' => 1, 'actorType' => 'person', 'actor' => 'sanne']]];

		foreach ([['d-1', 'decision', 'run-1'], ['ai-1', 'agenda-item', 'run-2']] as [$subject, $schema, $run]) {
			$controller = $this->controller(params: ['route' => $route, 'subject' => $subject, 'subjectSchema' => $schema]);
			$this->engine->method('stagesFor')->willReturn([]);
			$this->flows->expects($this->once())->method('send')
				->with(
					$this->callback(static fn (array $sent): bool => ($sent['origin'] === 'adhoc')),
					$this->callback(static fn (array $request): bool => ($request['subject'] === $subject && $request['subjectSchema'] === $schema))
				)
				->willReturn(['run' => $run, 'flow' => 'flow-1']);

			$this->assertSame(expected: ['stages' => [], 'run' => $run], actual: $controller->instantiate()->getData());
		}
	}//end testAnAdhocRouteOnADecisionAndOnAnAgendaItemEachStartOneRun()

	/**
	 * The starter's refusal reaches the caller as a 400 with its reason.
	 */
	public function testARefusedSendAnswers400WithTheReason(): void {
		$controller = $this->controller(['route' => self::ROUTE, 'subject' => 'd-1', 'subjectSchema' => 'decision']);
		$this->engine->method('stagesFor')->willReturn([]);
		$refusal = 'This proposal is already on its route: step 1 is still open. It can be sent again once the route has concluded.';
		$this->flows->method('send')->willThrowException(new RuntimeException(message: $refusal));

		$response = $controller->instantiate();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('step 1 is still open', $response->getData()['message']);
	}//end testARefusedSendAnswers400WithTheReason()
	/**
	 * The requester's message reaches the flow starter trimmed; no message sends ''.
	 *
	 * @spec openspec/changes/approval-request-message/specs/approval-routes/spec.md#requirement-an-approval-walk-carries-the-requesters-message-req-arm-001
	 */
	public function testTheRequestersMessageReachesTheRun(): void {
		foreach ([['  Graag voor vrijdag.  ', 'Graag voor vrijdag.'], [null, ''], [['not', 'text'], '']] as [$given, $expected]) {
			$params = ['route' => self::ROUTE, 'subject' => 'd-1', 'subjectSchema' => 'decision'];
			if ($given !== null) {
				$params['message'] = $given;
			}

			$controller = $this->controller(params: $params);
			$this->engine->method('stagesFor')->willReturn([]);
			$this->flows->expects($this->once())->method('send')
				->with(
					self::ROUTE,
					$this->callback(static fn (array $sent): bool => ($sent['message'] === $expected && $sent['requester'] === 'alice'))
				)
				->willReturn(['run' => 'run-1', 'flow' => 'flow-1']);

			$this->assertSame(expected: Http::STATUS_CREATED, actual: $controller->instantiate()->getStatus());
		}
	}//end testTheRequestersMessageReachesTheRun()

	/**
	 * A message above the limit is refused before anything is started, naming the limit.
	 *
	 * @spec openspec/changes/approval-request-message/specs/approval-routes/spec.md#requirement-an-approval-walk-carries-the-requesters-message-req-arm-001
	 */
	public function testATooLongMessageIsRefusedWithTheLimit(): void {
		$controller = $this->controller(
			params: ['route' => self::ROUTE, 'subject' => 'd-1', 'subjectSchema' => 'decision', 'message' => str_repeat('a', 4001)]
		);
		$this->engine->expects($this->never())->method('assertSubjectAccessible');
		$this->flows->expects($this->never())->method('send');

		$response = $controller->instantiate();

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertStringContainsString(needle: '4000 characters', haystack: $response->getData()['message']);
	}//end testATooLongMessageIsRefusedWithTheLimit()
}//end class
