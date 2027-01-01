<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalFlowSubject;
use OCA\Decidiq\Service\ApprovalRouteFlowCapabilities;
use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Every send compiles: an ad-hoc route on a decision and on an agenda item each start one run and write no stage.
 *
 * The starter, the route preparation and the compiler are real; OpenRegister (the gateway) and the object store are not.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteFlowStarter::class)]
#[CoversClass(\OCA\Decidiq\Service\ApprovalFlowRoute::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteFlowCompiler::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteTaskConfig::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteFlowCapabilities::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowSubject::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowOrder::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalIntakeStep::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalCommitteeStep::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteRefusals::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteStepMapper::class)]
#[UsesClass(\OCA\Decidiq\Service\CommitteeMeetingAgenda::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRef::class)]
class ApprovalRouteFlowStarterSendTest extends TestCase {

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
	 * A real starter and compiler over a fake OpenRegister.
	 *
	 * @param RegisterObjectStore $store The object store.
	 *
	 * @return ApprovalRouteFlowStarter The starter.
	 */
	private function starter(RegisterObjectStore $store): ApprovalRouteFlowStarter {
		$gateway = $this->createMock(type: ApprovalFlowGateway::class);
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
		$gateway->method('startRun')->willReturnCallback(function (string $flowId, string $subject, ApprovalFlowSubject $home): string {
			$this->runs[] = [$subject, $home->register.'.'.$home->schema];
			return 'run-'.count($this->runs);
		});

		return new ApprovalRouteFlowStarter(
			compiler: new ApprovalRouteFlowCompiler(capabilities: new ApprovalRouteFlowCapabilities(offered: [ApprovalRouteFlowCapabilities::RETURN_EDGE])),
			gateway: $gateway,
			store: $store
		);
	}//end starter()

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

		$store = $this->createMock(type: RegisterObjectStore::class);
		$store->method('findSubject')->willReturnCallback(static fn (string $uuid): array => ['id' => $uuid]);
		$store->expects($this->never())->method('save');
		$store->expects($this->once())->method('patch')->with('decision', $this->anything(), 'd-1')->willReturn([]);

		$starter    = $this->starter(store: $store);
		$onDecision = $starter->send(route: $route, request: ['subject' => 'd-1', 'subjectSchema' => 'decision']);
		$onAgenda   = $starter->send(route: $route, request: ['subject' => 'ai-1', 'subjectSchema' => 'agenda-item']);

		$this->assertSame(expected: ['run' => 'run-1', 'flow' => 'flow-1'], actual: $onDecision);
		$this->assertSame(expected: ['run' => 'run-2', 'flow' => 'flow-2'], actual: $onAgenda);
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
		$store = $this->createMock(type: RegisterObjectStore::class);
		$store->expects($this->never())->method('findSubject');

		try {
			$this->starter(store: $store)->send(route: ['origin' => 'adhoc', 'steps' => []], request: ['subject' => 'd-1']);
			$this->fail(message: 'a route naming nobody must be refused');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'A route held from named people needs at least one person.', actual: $e->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->runs);
	}//end testAnAdhocRouteNamingNobodyIsRefused()
}//end class
