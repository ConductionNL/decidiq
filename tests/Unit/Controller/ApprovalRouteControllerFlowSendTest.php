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
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteConclusionAnnouncerInterface;
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteServiceInterface;
use OCA\Decidiq\Kernel\Contracts\SubjectClearanceServiceInterface;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCA\Decidiq\Service\HeldRouteRequest;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Decidiq\Controller\ApprovalRouteController
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-008-routes-that-run-on-the-old-engine-finish-there
 */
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

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		$this->engine = $this->createMock(ApprovalRouteServiceInterface::class);
		$this->flows  = $this->createMock(ApprovalRouteFlowStarter::class);

		return new ApprovalRouteController(
			$request,
			$this->engine,
			$this->createMock(ApprovalRouteConclusionAnnouncerInterface::class),
			$this->createMock(SubjectClearanceServiceInterface::class),
			$session,
			$this->createMock(IGroupManager::class),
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
		$this->engine->expects($this->never())->method('instantiate');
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
	 * Scenario: a half-way route is not restarted: the subject's old-engine stages travel with the send, so the
	 * starter can refuse it, and the old engine writes nothing.
	 *
	 * @return void
	 */
	public function testTheOldEnginesStagesTravelWithTheSendAndItWritesNothing(): void {
		$stages     = [['id' => 'stage-3', 'status' => 'active']];
		$controller = $this->controller(params: ['route' => self::ROUTE, 'subject' => 'd-1', 'subjectSchema' => 'decision']);
		$this->engine->method('stagesFor')->willReturn($stages);
		$this->engine->expects($this->never())->method('instantiate');
		$this->flows->expects($this->once())
			->method('send')
			->with(self::ROUTE, $this->callback(callback: static fn (array $sent): bool => $sent['stages'] === $stages))
			->willThrowException(new RuntimeException(message: 'This subject is still on a route that started before routes ran as flows.'));

		$response = $controller->instantiate();

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertStringContainsString(needle: 'started before routes ran as flows', haystack: $response->getData()['message']);
	}//end testTheOldEnginesStagesTravelWithTheSendAndItWritesNothing()

	/**
	 * Until the leaf, the clearance answer and the route tab read the run, an ad-hoc route stays on the old engine.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function testAnAdhocRouteStaysOnTheEngineForNow(): void {
		$route      = ['origin' => 'adhoc', 'steps' => [['actor' => 'sanne']]];
		$controller = $this->controller(params: ['route' => $route, 'subject' => 'd-1', 'subjectSchema' => 'decision']);
		$held = new HeldRouteRequest(subject: 'd-1', subjectSchema: 'decision', actors: ['sanne'], name: 'Review');
		$this->engine->method('heldRouteFrom')->willReturn($held);
		$this->engine->expects($this->once())->method('holdFor')->willReturn([['id' => 'stage-1']]);
		$this->flows->expects($this->never())->method('send');

		$this->assertSame(expected: ['stages' => [['id' => 'stage-1']]], actual: $controller->instantiate()->getData());
	}//end testAnAdhocRouteStaysOnTheEngineForNow()

	/**
	 * Until then a template route on anything but a decision stays on the old engine too.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	public function testARouteOnAnAgendaItemStaysOnTheEngineForNow(): void {
		$controller = $this->controller(params: ['route' => self::ROUTE, 'subject' => 'ai-1', 'subjectSchema' => 'agenda-item']);
		$this->engine->expects($this->once())->method('instantiate')->willReturn([['id' => 'stage-2']]);
		$this->flows->expects($this->never())->method('send');

		$this->assertSame(expected: ['stages' => [['id' => 'stage-2']]], actual: $controller->instantiate()->getData());
	}//end testARouteOnAnAgendaItemStaysOnTheEngineForNow()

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
}//end class
