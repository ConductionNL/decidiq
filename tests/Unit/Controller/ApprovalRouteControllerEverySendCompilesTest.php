<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\ApprovalRouteController;
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteConclusionAnnouncerInterface;
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteServiceInterface;
use OCA\Decidiq\Kernel\Contracts\SubjectClearanceServiceInterface;
use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalFlowSubject;
use OCA\Decidiq\Service\ApprovalRouteFlowCapabilities;
use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every send compiles: an ad-hoc route on a decision and on an agenda item each start one run and write no stage.
 *
 * The controller, the starter and the compiler are real; OpenRegister (the gateway) and the object store are not.
 *
 * @covers \OCA\Decidiq\Controller\ApprovalRouteController
 * @covers \OCA\Decidiq\Service\ApprovalFlowRoute
 * @uses   \OCA\Decidiq\Service\ApprovalRouteFlowStarter
 * @uses   \OCA\Decidiq\Service\ApprovalRouteFlowCompiler
 * @uses   \OCA\Decidiq\Service\ApprovalRouteFlowCapabilities
 * @uses   \OCA\Decidiq\Service\ApprovalFlowSubject
 * @uses   \OCA\Decidiq\Service\ApprovalFlowOrder
 * @uses   \OCA\Decidiq\Service\ApprovalIntakeStep
 *
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
 */
class ApprovalRouteControllerEverySendCompilesTest extends TestCase {

	/**
	 * The runs OpenRegister was asked to start: [subject uuid, register.schema].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $runs = [];

	/**
	 * The flow documents OpenRegister was handed.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $documents = [];

	/**
	 * A controller over a real starter and compiler, for one request.
	 *
	 * @param array<string, mixed>             $params The request.
	 * @param RegisterObjectStore              $store  The object store.
	 * @param ApprovalRouteServiceInterface    $engine The old engine.
	 *
	 * @return ApprovalRouteController The controller.
	 */
	private function controller(array $params, RegisterObjectStore $store, ApprovalRouteServiceInterface $engine): ApprovalRouteController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('secretaris');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$gateway = $this->createMock(originalClassName: ApprovalFlowGateway::class);
		$gateway->method('subjectOf')->willReturnCallback(
			static fn (string $register, string $schema): ApprovalFlowSubject => new ApprovalFlowSubject(
				register: $register,
				schema: $schema,
				properties: ['title', 'meeting']
			)
		);
		$gateway->method('publishedFlowFor')->willReturnCallback(function (array $document): string {
			$this->documents[] = $document;
			return 'flow-'.count($this->documents);
		});
		$gateway->method('startRun')->willReturnCallback(function (string $flowId, string $subject, ApprovalFlowSubject $on): string {
			$this->runs[] = [$subject, $on->register.'.'.$on->schema];
			return 'run-'.count($this->runs);
		});

		$starter = new ApprovalRouteFlowStarter(
			compiler: new ApprovalRouteFlowCompiler(capabilities: new ApprovalRouteFlowCapabilities(offered: [ApprovalRouteFlowCapabilities::RETURN_EDGE])),
			gateway: $gateway,
			store: $store
		);

		return new ApprovalRouteController(
			request: $request,
			service: $engine,
			announcer: $this->createMock(originalClassName: ApprovalRouteConclusionAnnouncerInterface::class),
			clearanceService: $this->createMock(originalClassName: SubjectClearanceServiceInterface::class),
			userSession: $session,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			flows: $starter
		);
	}//end controller()

	/**
	 * Acceptance 1.1: an ad-hoc route sent for a decision and for an agenda item starts one run each and no stage row.
	 *
	 * @return void
	 */
	public function testAnAdhocRouteOnADecisionAndOnAnAgendaItemStartsOneRunEachAndNoStage(): void {
		$route = [
			'origin' => 'adhoc',
			'name'   => 'Collegiale toets',
			'steps'  => [['actor' => 'sanne'], ['actor' => 'wouter'], ['actor' => 'sanne']],
		];

		$store = $this->createMock(originalClassName: RegisterObjectStore::class);
		$store->method('findSubject')->willReturnCallback(static fn (string $uuid): array => ['id' => $uuid]);
		$store->expects($this->never())->method('save');
		$store->expects($this->never())->method('createInState');
		$store->expects($this->once())->method('patch')->with('decision', $this->anything(), 'd-1')->willReturn([]);

		$engine = $this->createMock(originalClassName: ApprovalRouteServiceInterface::class);
		$engine->method('stagesFor')->willReturn([]);
		$engine->expects($this->never())->method('instantiate');
		$engine->expects($this->never())->method('holdFor');

		$decision   = ['route' => $route, 'subject' => 'd-1', 'subjectSchema' => 'decision'];
		$agenda     = ['route' => $route, 'subject' => 'ai-1', 'subjectSchema' => 'agenda-item'];
		$onDecision = $this->controller(params: $decision, store: $store, engine: $engine)->instantiate();
		$onAgenda   = $this->controller(params: $agenda, store: $store, engine: $engine)->instantiate();

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $onDecision->getStatus());
		$this->assertSame(expected: ['stages' => [], 'run' => 'run-1'], actual: $onDecision->getData());
		$this->assertSame(expected: ['stages' => [], 'run' => 'run-2'], actual: $onAgenda->getData());
		$this->assertSame(expected: [['d-1', 'decidiq.decision'], ['ai-1', 'decidiq.agenda-item']], actual: $this->runs);

		// Each named person once, in the order named, as an endorsement task.
		$isTask    = static fn (array $n): bool => $n['type'] === ApprovalRouteFlowCompiler::TYPE_TASK;
		$assignees = array_map(static fn (array $n): string => (string)$n['config']['assignee'], array_filter($this->documents[0]['nodes'], $isTask));
		$this->assertSame(expected: ['sanne', 'wouter'], actual: array_values($assignees));
		$writes = array_filter($this->documents[1]['nodes'], static fn (array $n): bool => $n['type'] === ApprovalRouteFlowCompiler::TYPE_WRITE);
		$this->assertSame(expected: [], actual: $writes, message: 'an agenda item gets no route-field write');
	}//end testAnAdhocRouteOnADecisionAndOnAnAgendaItemStartsOneRunEachAndNoStage()

	/**
	 * An ad-hoc route that names nobody is refused, and nothing runs.
	 *
	 * @return void
	 */
	public function testAnAdhocRouteNamingNobodyIsRefused(): void {
		$store  = $this->createMock(originalClassName: RegisterObjectStore::class);
		$engine = $this->createMock(originalClassName: ApprovalRouteServiceInterface::class);
		$engine->method('stagesFor')->willReturn([]);

		$response = $this->controller(
			params: ['route' => ['origin' => 'adhoc', 'steps' => []], 'subject' => 'd-1', 'subjectSchema' => 'decision'],
			store: $store,
			engine: $engine
		)->instantiate();

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'A route held from named people needs at least one person.', actual: $response->getData()['message']);
		$this->assertSame(expected: [], actual: $this->runs);
	}//end testAnAdhocRouteNamingNobodyIsRefused()
}//end class
