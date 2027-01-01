<?php

/**
 * Tests: sending a proposal starts one flow run with the decision as its subject.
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

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalFlowRoute;
use OCA\Decidiq\Service\ApprovalFlowSubject;
use OCA\Decidiq\Service\ApprovalRouteFlowCapabilities;
use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCA\Decidiq\Service\ApprovalAbsences;
use OCA\Decidiq\Service\NotificationPreferenceService;
use DateTimeImmutable;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */
#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteFlowStarter::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteFlowCompiler::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteTaskConfig::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteFlowCapabilities::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowOrder::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowSubject::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowRoute::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalIntakeStep::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalAbsences::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalCommitteeStep::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalNomination::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteRefusals::class)]
#[UsesClass(\OCA\Decidiq\Service\CommitteeMeetingAgenda::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRef::class)]
class ApprovalRouteFlowStarterTest extends TestCase {

	private const DECISION = 'b1a7c0de-0000-4000-8000-000000000001';

	/**
	 * @var ApprovalFlowGateway&MockObject
	 */
	private $gateway;

	/**
	 * @var RegisterObjectStore&MockObject
	 */
	private $store;

	private ApprovalRouteFlowStarter $starter;

	/**
	 * @var NotificationPreferenceService&MockObject
	 */
	private $preferences;

	protected function setUp(): void {
		$this->gateway = $this->createMock(ApprovalFlowGateway::class);
		$this->store   = $this->createMock(RegisterObjectStore::class);
		$this->starter = new ApprovalRouteFlowStarter(
			new ApprovalRouteFlowCompiler(new ApprovalRouteFlowCapabilities([ApprovalRouteFlowCapabilities::RETURN_EDGE])),
			$this->gateway,
			$this->store
		);
		$this->preferences = $this->createMock(NotificationPreferenceService::class);
	}//end setUp()

	/**
	 * A starter that reads absences.
	 *
	 * @return ApprovalRouteFlowStarter
	 */
	private function starterWithAbsences(): ApprovalRouteFlowStarter {
		return new ApprovalRouteFlowStarter(
			new ApprovalRouteFlowCompiler(new ApprovalRouteFlowCapabilities([ApprovalRouteFlowCapabilities::RETURN_EDGE])),
			$this->gateway,
			$this->store,
			new ApprovalFlowRoute(
				absences: new ApprovalAbsences(preferences: $this->preferences)
			)
		);
	}//end starterWithAbsences()

	/**
	 * A route whose last step is Wouter Bakker himself.
	 *
	 * @return array<string, mixed>
	 */
	private static function routeWithPerson(): array {
		$route = self::route();
		$route['steps'][] = ['order' => 3, 'stageType' => 'decisive', 'actorType' => 'person', 'actor' => 'wouter', 'label' => 'Wouter Bakker'];

		return $route;
	}//end routeWithPerson()

	/**
	 * The task node of one step in a published document.
	 *
	 * @param array<string, mixed> $doc The flow document.
	 * @param string               $id  The node id.
	 *
	 * @return array<string, mixed> The node's config.
	 */
	private static function configOf(array $doc, string $id): array {
		foreach ($doc['nodes'] as $node) {
			if ($node['id'] === $id) {
				return $node['config'];
			}
		}

		self::fail('No node ' . $id);
	}//end configOf()

	/**
	 * Scenario: Lisa signs for Wouter. Wouter is away when the proposal is sent,
	 * so his step's task is offered to him and to Lisa, in a flow of its own.
	 */
	public function testAnAbsenceInForceMakesTheSubstituteACandidate(): void {
		$now = new DateTimeImmutable('2026-10-07T09:00:00+02:00');
		$this->store->method('findSubject')->willReturn(['id' => self::DECISION]);
		$this->store->method('patch')->willReturn([]);
		$this->preferences->expects($this->once())->method('getActiveDelegate')->with('wouter', $now)->willReturn('lisa');

		$published = [];
		$this->gateway->method('publishedFlowFor')->willReturnCallback(static function (array $doc) use (&$published): string {
			$published[] = $doc;
			return 'flow-' . count($published);
		});
		$this->gateway->method('startRun')->willReturn('run-1');

		$this->starterWithAbsences()->start(self::routeWithPerson(), self::DECISION, $now);
		$this->starter->start(self::routeWithPerson(), self::DECISION);

		$this->assertSame(['wouter', 'lisa'], self::configOf($published[0], 'step-3-1')['candidateUsers']);
		$this->assertSame('wouter', self::configOf($published[1], 'step-3-1')['assignee']);
		$this->assertNotSame($published[0]['name'], $published[1]['name'], 'a send during an absence is its own flow version');
	}//end testAnAbsenceInForceMakesTheSubstituteACandidate()

	/**
	 * Nobody away, or an unreadable absence: the step stays with the person.
	 */
	public function testNoAbsenceOrAnUnreadableOneLeavesTheStepWithThePerson(): void {
		$this->store->method('findSubject')->willReturn(['id' => self::DECISION]);
		$this->store->method('patch')->willReturn([]);
		$this->preferences->method('getActiveDelegate')->willReturnOnConsecutiveCalls(null, $this->throwException(new RuntimeException('store down')));

		$published = [];
		$this->gateway->method('publishedFlowFor')->willReturnCallback(static function (array $doc) use (&$published): string {
			$published[] = $doc;
			return 'flow-x';
		});
		$this->gateway->method('startRun')->willReturn('run-1');

		$starter = $this->starterWithAbsences();
		$starter->start(self::routeWithPerson(), self::DECISION);
		$starter->start(self::routeWithPerson(), self::DECISION);

		foreach ($published as $doc) {
			$this->assertSame('wouter', self::configOf($doc, 'step-3-1')['assignee']);
			$this->assertArrayNotHasKey('candidateUsers', self::configOf($doc, 'step-3-1'));
		}

		$this->assertCount(2, $published);
	}//end testNoAbsenceOrAnUnreadableOneLeavesTheStepWithThePerson()

	/**
	 * "Raadscyclus Zuiddrecht".
	 *
	 * @return array<string, mixed>
	 */
	private static function route(): array {
		return [
			'id' => 'route-1',
			'name' => 'Raadscyclus Zuiddrecht',
			'steps' => [
				['order' => 1, 'stageType' => 'advisory', 'actorType' => 'role', 'actor' => 'team-mobiliteit', 'label' => 'Team Mobiliteit'],
				['order' => 2, 'stageType' => 'decisive', 'actorType' => 'body', 'actor' => 'college', 'label' => 'College van B&W'],
			],
		];
	}//end route()

	/**
	 * Scenario: a proposal is sent. One run, the decision as subject, the run recorded on the decision.
	 */
	public function testSendingStartsExactlyOneRunWithTheDecisionAsSubject(): void {
		$decision = ['id' => self::DECISION, 'title' => 'Verordening parkeren binnenstad 2027'];
		$this->store->method('findSubject')->with(self::DECISION, 'decision', '')->willReturn($decision);

		$this->gateway->expects($this->once())
			->method('publishedFlowFor')
			->with($this->callback(static fn (array $doc): bool => str_starts_with($doc['name'], 'decidiq-approval-route:route-1:') && count($doc['nodes']) > 2))
			->willReturn('flow-9');
		$this->gateway->expects($this->once())->method('startRun')->with('flow-9', self::DECISION, new ApprovalFlowSubject())->willReturn('run-42');
		$this->store->expects($this->once())->method('patch')->with(
			'decision',
			['approvalRun' => 'run-42', 'approvalRoute' => 'route-1', 'approvalEngine' => 'flow', 'approvalRouteStatus' => 'running', 'approvalCurrentOrder' => 1],
			self::DECISION
		)->willReturn([]);

		$this->assertSame(['run' => 'run-42', 'flow' => 'flow-9'], $this->starter->start(self::route(), self::DECISION));
	}//end testSendingStartsExactlyOneRunWithTheDecisionAsSubject()

	/**
	 * Scenario: the same proposal is not sent twice; the refusal names the open step.
	 */
	public function testASecondSendWhileTheRouteIsOpenIsRefusedNamingTheOpenStep(): void {
		$this->store->method('findSubject')->willReturn(['id' => self::DECISION, 'approvalRouteStatus' => 'running', 'approvalCurrentOrder' => 2]);
		$this->gateway->expects($this->never())->method('startRun');
		$this->gateway->expects($this->never())->method('publishedFlowFor');
		$this->store->expects($this->never())->method('patch');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This proposal is already on its route: step 2 (College van B&W) is still open.');
		$this->starter->start(self::route(), self::DECISION);
	}//end testASecondSendWhileTheRouteIsOpenIsRefusedNamingTheOpenStep()

	/**
	 * A concluded route can be sent again: a returned proposal goes back on its route.
	 */
	public function testAReturnedProposalCanBeSentAgain(): void {
		$this->store->method('findSubject')->willReturn(['id' => self::DECISION, 'approvalRouteStatus' => 'returned']);
		$this->gateway->method('publishedFlowFor')->willReturn('flow-9');
		$this->gateway->expects($this->once())->method('startRun')->willReturn('run-43');
		$this->store->method('patch')->willReturn([]);

		$this->assertSame('run-43', $this->starter->start(self::route(), self::DECISION)['run']);
	}//end testAReturnedProposalCanBeSentAgain()

	/**
	 * A route that cannot compile is refused before anything is stored or run.
	 */
	public function testARouteThatCannotCompileStoresAndRunsNothing(): void {
		$route = self::route();
		$route['steps'][1]['actor'] = '';
		$this->store->method('findSubject')->willReturn(['id' => self::DECISION]);
		$this->gateway->expects($this->never())->method('publishedFlowFor');
		$this->gateway->expects($this->never())->method('startRun');
		$this->store->expects($this->never())->method('patch');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Step 2 names nobody who acts on it');
		$this->starter->start($route, self::DECISION);
	}//end testARouteThatCannotCompileStoresAndRunsNothing()

	/**
	 * A decision that does not exist is refused.
	 */
	public function testAMissingDecisionIsRefused(): void {
		$this->store->method('findSubject')->willReturn(null);
		$this->gateway->expects($this->never())->method('startRun');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage(message: 'The subject to send for approval was not found.');
		$this->starter->start(self::route(), self::DECISION);
	}//end testAMissingDecisionIsRefused()
	/**
	 * An agenda item declares no route fields: it is the run's subject, nothing is written onto it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAnAgendaItemIsTheRunsSubjectAndGetsNoWrite(): void {
		$agenda = new ApprovalFlowSubject(register: 'decidiq', schema: 'agenda-item', properties: ['title']);
		$this->gateway->expects($this->once())->method('subjectOf')->with('decidiq', 'agenda-item')->willReturn($agenda);
		$this->store->expects($this->once())->method('findSubject')->with('ai-1', 'agenda-item', '')->willReturn(['id' => 'ai-1']);
		$this->gateway->expects($this->once())
			->method('publishedFlowFor')
			->with(
				$this->callback(
					callback: static fn (array $doc): bool => str_ends_with($doc['name'], ':decidiq.agenda-item:')
						&& array_filter($doc['nodes'], static fn (array $n): bool => $n['type'] === 'openregister.object-write') === []
				)
			)
			->willReturn('flow-7');
		$this->gateway->expects($this->once())->method('startRun')->with('flow-7', 'ai-1', $agenda)->willReturn('run-7');
		$this->store->expects($this->never())->method('patch');

		$started = $this->starter->send(route: self::route(), request: ['subject' => 'ai-1', 'subjectSchema' => 'agenda-item']);

		$this->assertSame(expected: ['run' => 'run-7', 'flow' => 'flow-7'], actual: $started);
	}//end testAnAgendaItemIsTheRunsSubjectAndGetsNoWrite()

	/**
	 * A subject that declares some of the fields gets only those recorded by the send.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testASubjectGetsOnlyTheFieldsItsSchemaDeclaresRecorded(): void {
		$motion = new ApprovalFlowSubject(register: 'decidiq', schema: 'motion', properties: ['approvalRun', 'approvalRouteStatus']);
		$this->gateway->method('subjectOf')->willReturn($motion);
		$this->store->method('findSubject')->willReturn(['id' => 'm-1']);
		$this->gateway->method('publishedFlowFor')->willReturn('flow-8');
		$this->gateway->method('startRun')->willReturn('run-8');
		$recorded = ['approvalRun' => 'run-8', 'approvalRouteStatus' => 'running'];
		$this->store->expects($this->once())->method('patch')->with('motion', $recorded, 'm-1')->willReturn([]);

		$this->starter->send(route: self::route(), request: ['subject' => 'm-1', 'subjectSchema' => 'motion']);
	}//end testASubjectGetsOnlyTheFieldsItsSchemaDeclaresRecorded()

	/**
	 * Another app's object is found in its own register and run there; decidiq's store does not write it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAnotherAppsSubjectRunsInItsOwnRegister(): void {
		$case = new ApprovalFlowSubject(register: 'dossiq', schema: 'case', properties: ['approvalRouteStatus']);
		$this->gateway->expects($this->once())->method('subjectOf')->with('dossiq', 'case')->willReturn($case);
		$this->store->expects($this->once())->method('findSubject')->with('c-1', 'case', 'dossiq')->willReturn(['id' => 'c-1']);
		$this->gateway->method('publishedFlowFor')->willReturn('flow-5');
		$this->gateway->expects($this->once())->method('startRun')->with('flow-5', 'c-1', $case)->willReturn('run-5');
		$this->store->expects($this->never())->method('patch');

		$this->starter->send(route: self::route(), request: ['subject' => 'c-1', 'subjectSchema' => 'case', 'subjectRegister' => 'dossiq']);
	}//end testAnotherAppsSubjectRunsInItsOwnRegister()

	/**
	 * The refusal names an unknown open step generically, and a step without a label by its number.
	 */
	public function testTheRefusalNamesStepsWithoutALabel(): void {
		$route = self::route();
		$messages = [];
		foreach ([0, 3] as $order) {
			try {
				$this->starter->refuseWhileOpen(['approvalRouteStatus' => 'running', 'approvalCurrentOrder' => $order], $route);
				$this->fail('Expected a refusal');
			} catch (RuntimeException $e) {
				$messages[] = $e->getMessage();
			}
		}

		$this->assertSame(
			[
				'This proposal is already on its route: a step is still open. It can be sent again once the route has concluded.',
				'This proposal is already on its route: step 3 is still open. It can be sent again once the route has concluded.',
			],
			$messages
		);
	}//end testTheRefusalNamesStepsWithoutALabel()

	/**
	 * A first step without an order is recorded as step one.
	 */
	public function testAStepWithoutAnOrderCountsByPosition(): void {
		$route = self::route();
		unset($route['steps'][0]['order'], $route['steps'][1]['order']);
		$this->store->method('findSubject')->willReturn(['id' => self::DECISION]);
		$this->gateway->method('publishedFlowFor')->willReturn('flow-9');
		$this->gateway->method('startRun')->willReturn('run-44');
		$this->store->expects($this->once())->method('patch')->with(
			'decision',
			$this->callback(static fn (array $data): bool => $data['approvalCurrentOrder'] === 1),
			self::DECISION
		)->willReturn([]);

		$this->assertSame('run-44', $this->starter->start($route, self::DECISION)['run']);
	}//end testAStepWithoutAnOrderCountsByPosition()
}//end class
