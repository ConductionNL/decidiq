<?php

/**
 * The cross-app seam on the flow: a held route travels as one run, an action completes its step task.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalRouteCommandService;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Task 2.1 of retire-the-stage-approval-engine.
 */
class ApprovalRouteCommandOnFlowTest extends TestCase {
	/** @var ApprovalRouteService&MockObject */
	private ApprovalRouteService&MockObject $engine;

	/** @var ApprovalRouteFlowStarter&MockObject */
	private ApprovalRouteFlowStarter&MockObject $flows;

	/** @var ApprovalFlowGateway&MockObject */
	private ApprovalFlowGateway&MockObject $gateway;

	/**
	 * The command service on the flow, over a store that holds one route.
	 *
	 * @return ApprovalRouteCommandService
	 */
	private function service(): ApprovalRouteCommandService {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturn([]);
		$store->method('save')->willReturnCallback(static fn (string $schema, array $object, ?string $uuid = null): array => (['id' => 'route-7'] + $object));

		$this->engine  = $this->createMock(ApprovalRouteService::class);
		$this->flows   = $this->createMock(ApprovalRouteFlowStarter::class);
		$this->gateway = $this->createMock(ApprovalFlowGateway::class);
		$this->engine->method('stagesFor')->willReturn([]);

		return new ApprovalRouteCommandService(store: $store, engine: $this->engine, flows: $this->flows, gateway: $this->gateway);
	}

	/**
	 * A template with two steps.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return ['name' => 'Parafering', 'steps' => [['order' => 1, 'actorType' => 'person', 'actor' => 'sanne'], ['order' => 2, 'actorType' => 'person', 'actor' => 'pieter']]];
	}

	/**
	 * Holding a route with a subject sends it as one run, and the engine writes no stage.
	 *
	 * @return void
	 */
	public function testAHeldRouteWithASubjectTravelsAsOneRun(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturn([]);
		$this->engine->expects($this->never())->method('instantiate');
		$this->flows->expects($this->once())->method('send')
			->with($this->callback(static fn (array $route): bool => $route['id'] === 'route-7' && $route['sourceApp'] === 'dossiq'), $this->callback(static fn (array $request): bool => $request['subject'] === 'doc-1' && $request['subjectSchema'] === 'document'))
			->willReturn(['run' => 'run-1', 'flow' => 'flow-1']);

		$answer = $service->holdRoute(sourceApp: 'dossiq', externalReference: 'voorstel-12', template: self::template(), subject: 'doc-1', subjectSchema: 'document');

		$this->assertSame(['id' => 'route-7', 'created' => true, 'stageCount' => 2], $answer);
	}

	/**
	 * Holding the same route again while its run is open starts nothing.
	 *
	 * @return void
	 */
	public function testAReRunWhileTheRunIsOpenStartsNothing(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturn([['run' => 'run-1', 'route' => 'route-7', 'status' => 'active', 'task' => 't1']]);
		$this->flows->expects($this->never())->method('send');

		$answer = $service->holdRoute(sourceApp: 'dossiq', externalReference: 'voorstel-12', template: self::template(), subject: 'doc-1', subjectSchema: 'document');

		$this->assertSame(2, $answer['stageCount']);
	}

	/**
	 * An action completes the actor's own open step task, and the answer says whether the run still waits.
	 *
	 * @return void
	 */
	public function testAnActionCompletesTheActorsStepTask(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturnOnConsecutiveCalls(
			[
				['run' => 'run-1', 'route' => 'route-7', 'status' => 'active', 'task' => 't-sanne', 'assignedPerson' => 'sanne'],
				['run' => 'run-1', 'route' => 'route-7', 'status' => 'active', 'task' => 't-pieter', 'assignedPerson' => 'pieter'],
			],
			[['run' => 'run-1', 'route' => 'route-7', 'status' => 'active', 'task' => 't-sanne', 'assignedPerson' => 'sanne']],
		);
		$this->engine->expects($this->never())->method('record');
		$this->gateway->expects($this->once())->method('completeTask')->with('t-pieter', 'rejected', 'Bijlage ontbreekt', ['returnToStep' => 1], 'pieter');

		$answer = $service->recordAction(action: ['subject' => 'doc-1', 'actor' => 'pieter', 'action' => 'rejected', 'comment' => 'Bijlage ontbreekt', 'returnToStep' => 1]);

		$this->assertSame(['recorded' => true, 'completed' => false], $answer);
	}

	/**
	 * The last open step completed: the run no longer waits, and its outcome is the final one.
	 *
	 * @return void
	 */
	public function testTheLastStepCompletesTheRouteAndNamesItsOutcome(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturnOnConsecutiveCalls(
			[['run' => 'run-1', 'route' => 'route-7', 'status' => 'active', 'task' => 't1', 'assignedPerson' => 'sanne']],
			[],
			[['run' => 'run-1', 'route' => 'route-7', 'status' => 'approved', 'task' => 't1', 'decidedAt' => '2026-12-07T10:00:00+00:00']],
		);
		$this->gateway->expects($this->once())->method('completeTask')->with('t1', 'endorsed');

		$this->assertSame(['recorded' => true, 'completed' => true], $service->recordAction(action: ['subject' => 'doc-1', 'actor' => 'sanne', 'action' => 'endorsed']));
		$this->assertSame('approved', $service->finalOutcomeOf(subject: 'doc-1'));
	}

	/**
	 * Signing on behalf of somebody is refused on a flow step until task 3.2.
	 *
	 * @return void
	 */
	public function testAMandatedActionIsRefusedOnAFlowStep(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturn([['run' => 'run-1', 'status' => 'active', 'task' => 't1', 'assignedPerson' => 'sanne']]);
		$this->gateway->expects($this->never())->method('completeTask');
		$this->expectException(RuntimeException::class);

		$service->recordAction(action: ['subject' => 'doc-1', 'actor' => 'lisa', 'action' => 'approved', 'onBehalfOf' => 'sanne', 'mandate' => 'm-1']);
	}

	/**
	 * Somebody the step does not name, an administrator included, is refused before OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testSomebodyTheStepDoesNotNameIsRefused(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturn([['run' => 'run-1', 'status' => 'active', 'task' => 't1', 'assignedPerson' => 'sanne', 'candidates' => ['lisa']]]);
		$this->gateway->expects($this->never())->method('completeTask');
		$this->expectExceptionMessage('admin is not the person this step waits on.');

		$service->recordAction(action: ['subject' => 'doc-1', 'actor' => 'admin', 'action' => 'approved']);
	}

	/**
	 * A candidate the step names may act on it.
	 *
	 * @return void
	 */
	public function testACandidateTheStepNamesMayAct(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturn([['run' => 'run-1', 'status' => 'active', 'task' => 't1', 'assignedPerson' => 'sanne', 'candidates' => ['lisa']]]);
		$this->gateway->expects($this->once())->method('completeTask')->with('t1', 'approved', '', [], 'lisa');

		$service->recordAction(action: ['subject' => 'doc-1', 'actor' => 'lisa', 'action' => 'approved']);
	}

	/**
	 * A verb the step's stage type does not offer, or an advice without text, is refused before OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testAVerbTheStepDoesNotOfferIsRefused(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturn(
			[['run' => 'run-1', 'status' => 'active', 'task' => 't1', 'assignedPerson' => 'sanne', 'outcomes' => ['endorsed', 'rejected', 'returned']]]
		);
		$this->gateway->expects($this->never())->method('completeTask');

		try {
			$service->recordAction(action: ['subject' => 'doc-1', 'actor' => 'sanne', 'action' => 'approved']);
			$this->fail('approved on an endorsement step was not refused');
		} catch (RuntimeException $e) {
			$this->assertSame('This step completes with endorsed, rejected, returned, not with approved.', $e->getMessage());
		}
	}

	/**
	 * An advice without its text is refused.
	 *
	 * @return void
	 */
	public function testAnAdviceWithoutTextIsRefused(): void {
		$service = $this->service();
		$this->engine->method('runStepsFor')->willReturn(
			[['run' => 'run-1', 'status' => 'active', 'task' => 't1', 'assignedPerson' => 'sanne', 'outcomes' => ['advised', 'rejected', 'returned']]]
		);
		$this->gateway->expects($this->never())->method('completeTask');
		$this->expectExceptionMessage('An advice needs its text.');

		$service->recordAction(action: ['subject' => 'doc-1', 'actor' => 'sanne', 'action' => 'advised']);
	}
}
