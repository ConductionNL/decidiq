<?php

/**
 * A subject sent along a route as a flow is held up by its run's open step tasks.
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
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\OpenApprovalGuard;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\Decidiq\Service\SubjectClearanceService;
use PHPUnit\Framework\TestCase;

/**
 * Task 5.2 of retire-the-stage-approval-engine: open approvals come from the run.
 */
class ApprovalClearanceFromRunTasksTest extends TestCase {
	private const FLOW = 'decidiq-approval-route:route-1:v3abc:agenda-item';

	/**
	 * Two open step tasks of one run, plus a task that is not a step.
	 *
	 * @return list<array<string, string>>
	 */
	private static function openTasks(): array {
		return [
			['run' => 'run-1', 'flow' => self::FLOW, 'node' => 'step-2-1', 'title' => 'Legal advice', 'assignee' => 'd.devries', 'dueAt' => '2026-12-10T00:00:00+00:00'],
			['run' => 'run-1', 'flow' => self::FLOW, 'node' => 'step-1-1', 'title' => 'Endorse', 'assignee' => 'j.jansen', 'dueAt' => ''],
			['run' => 'run-1', 'flow' => self::FLOW, 'node' => 'record-verdict', 'title' => 'Bookkeeping', 'assignee' => '', 'dueAt' => ''],
		];
	}

	/**
	 * The guard turns a run's open step tasks into one route with live stages, step order first.
	 *
	 * @return void
	 */
	public function testOpenStepTasksBecomeTheRouteLiveStages(): void {
		$routes = (new OpenApprovalGuard())->routesFromOpenTasks(tasks: self::openTasks());

		$this->assertCount(1, $routes);
		$this->assertSame('route-1', $routes[0]['id']);
		$this->assertSame('run-1', $routes[0]['run']);
		$this->assertSame([1, 2], array_column($routes[0]['stages'], 'sequence'));
		$this->assertSame(['j.jansen', 'd.devries'], array_column($routes[0]['stages'], 'assignedPerson'));
		$this->assertSame(['active', 'active'], array_column($routes[0]['stages'], 'status'));
	}

	/**
	 * No open step task, no route: a finished run holds nothing up.
	 *
	 * @return void
	 */
	public function testNoOpenStepTaskIsNoRoute(): void {
		$tasks = [['run' => 'run-1', 'flow' => self::FLOW, 'node' => 'end', 'title' => '', 'assignee' => '', 'dueAt' => '']];

		$this->assertSame([], (new OpenApprovalGuard())->routesFromOpenTasks(tasks: $tasks));
	}

	/**
	 * A subject with no stage rows but an open run step is not cleared, and the answer names the step's person.
	 *
	 * @return void
	 */
	public function testAnOpenRunStepBlocksClearance(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturn([]);
		$store->method('find')->willReturnCallback(
			static fn (string $schema, string $uuid): ?array => ($schema === 'approval-route' && $uuid === 'route-1')
				? ['id' => 'route-1', 'name' => 'Agenda sign-off', 'required' => true]
				: null
		);

		$flows = $this->createMock(ApprovalFlowGateway::class);
		$flows->expects($this->once())->method('routeTasksOn')->with('item-1')->willReturn(self::openTasks());

		$service = new ApprovalRouteService(store: $store, flows: $flows);

		$clearance = (new SubjectClearanceService())->clearanceFor(routes: $service->routesWithStagesFor(subject: 'item-1'));

		$this->assertFalse($clearance['cleared']);
		$this->assertCount(1, $clearance['waitingOn']);
		$this->assertSame('Agenda sign-off', $clearance['waitingOn'][0]['routeName']);
		$this->assertSame(1, $clearance['waitingOn'][0]['stage']);
		$this->assertSame('j.jansen', $clearance['waitingOn'][0]['actor']);
	}

	/**
	 * An optional route's open run step does not hold the subject up.
	 *
	 * @return void
	 */
	public function testAnOptionalRouteRunDoesNotBlock(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturn([]);
		$store->method('find')->willReturn(['id' => 'route-1', 'name' => 'Courtesy copy', 'required' => false]);

		$flows = $this->createMock(ApprovalFlowGateway::class);
		$flows->method('routeTasksOn')->willReturn(self::openTasks());

		$service = new ApprovalRouteService(store: $store, flows: $flows);

		$clearance = (new SubjectClearanceService())->clearanceFor(routes: $service->routesWithStagesFor(subject: 'item-1'));

		$this->assertTrue($clearance['cleared']);
	}

	/**
	 * Every step task of every run becomes a step row: open is active, a concluded task carries its outcome.
	 *
	 * @return void
	 */
	public function testRunTasksBecomeRouteStepsWithTheirOutcome(): void {
		$tasks = [
			['uuid' => 't1', 'run' => 'run-1', 'flow' => self::FLOW, 'node' => 'step-1-1', 'title' => 'Endorse', 'assignee' => 'j.jansen', 'dueAt' => '', 'terminal' => true, 'outcome' => 'returned', 'decidedBy' => 'j.jansen', 'decidedAt' => '2026-12-01T10:00:00+00:00'],
			['uuid' => 't2', 'run' => 'run-1', 'flow' => self::FLOW, 'node' => 'step-2-1', 'title' => 'Advice', 'assignee' => 'd.devries', 'dueAt' => '', 'terminal' => true, 'outcome' => '', 'decidedBy' => '', 'decidedAt' => ''],
			['uuid' => 't3', 'run' => 'run-2', 'flow' => self::FLOW, 'node' => 'step-1-1', 'title' => 'Endorse', 'assignee' => 'j.jansen', 'dueAt' => '', 'terminal' => true, 'outcome' => 'approved', 'decidedBy' => 'j.jansen', 'decidedAt' => '2026-12-02T10:00:00+00:00'],
			['uuid' => 't5', 'run' => 'run-1', 'flow' => self::FLOW, 'node' => 'end', 'title' => '', 'assignee' => '', 'dueAt' => '', 'terminal' => true, 'outcome' => '', 'decidedBy' => '', 'decidedAt' => ''],
			['uuid' => 't4', 'run' => 'run-2', 'flow' => self::FLOW, 'node' => 'step-2-1', 'title' => 'Advice', 'assignee' => 'd.devries', 'dueAt' => '', 'terminal' => false, 'outcome' => '', 'decidedBy' => '', 'decidedAt' => ''],
		];

		$steps = (new OpenApprovalGuard())->stepsFromRunTasks(tasks: $tasks);

		$this->assertSame(['t1', 't2', 't3', 't4'], array_column($steps, 'task'));
		$this->assertSame(['returned', 'cancelled', 'approved', 'active'], array_column($steps, 'status'));
		$this->assertSame(['route-1', 'route-1', 'route-1', 'route-1'], array_column($steps, 'route'));
		$this->assertSame([1, 2, 1, 2], array_column($steps, 'sequence'));
	}

	/**
	 * The service answers the run steps through the gateway, and none without one.
	 *
	 * @return void
	 */
	public function testRunStepsComeThroughTheGateway(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$flows = $this->createMock(ApprovalFlowGateway::class);
		$flows->expects($this->once())->method('routeTasksOn')->with('item-1')->willReturn(
			[['uuid' => 't1', 'run' => 'run-1', 'flow' => self::FLOW, 'node' => 'step-1-1', 'title' => 'Endorse', 'assignee' => 'j.jansen', 'dueAt' => '', 'terminal' => false]]
		);

		$with = new ApprovalRouteService(store: $store, flows: $flows);
		$without = new ApprovalRouteService(store: $store);

		$this->assertSame('t1', $with->runStepsFor(subject: 'item-1')[0]['task']);
		$this->assertSame([], $without->runStepsFor(subject: 'item-1'));
	}

	/**
	 * An ad-hoc route has no name; the reason says "a route" rather than a blank.
	 *
	 * @return void
	 */
	public function testAnUnnamedRouteReadsAsARoute(): void {
		$service = new SubjectClearanceService();
		$clearance = ['cleared' => false, 'waitingOn' => [['route' => '', 'routeName' => '', 'actor' => 'lid']]];

		$this->assertSame('Still waiting on a route, waiting on lid.', $service->describe(clearance: $clearance));
	}

	/**
	 * Stage rows of the retired stage engine hold a subject that was never sent as a flow, and are history once it was.
	 *
	 * @return void
	 */
	public function testStageRowsHoldOnlyASubjectWithoutARun(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturn([['sequence' => 1, 'status' => 'active', 'assignedPerson' => 'old', 'route' => '']]);
		$store->method('find')->willReturn(['id' => 'route-1', 'name' => 'Agenda sign-off', 'required' => true]);

		$noRun = $this->createMock(ApprovalFlowGateway::class);
		$noRun->method('routeTasksOn')->willReturn([]);
		$stuck = (new SubjectClearanceService())->clearanceFor(routes: (new ApprovalRouteService(store: $store, flows: $noRun))->routesWithStagesFor(subject: 'item-1'));
		$this->assertFalse($stuck['cleared']);
		$this->assertSame('old', $stuck['waitingOn'][0]['actor']);

		$resent = $this->createMock(ApprovalFlowGateway::class);
		$resent->method('routeTasksOn')->willReturn([['run' => 'run-2', 'flow' => self::FLOW, 'node' => 'step-1-1', 'terminal' => true, 'outcome' => 'approved']]);
		$cleared = (new SubjectClearanceService())->clearanceFor(routes: (new ApprovalRouteService(store: $store, flows: $resent))->routesWithStagesFor(subject: 'item-1'));
		$this->assertTrue($cleared['cleared']);
	}
}
