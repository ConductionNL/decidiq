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
 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowGateway;
use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\ApprovalRouteStepMapper;
use OCA\Decidiq\Service\ApprovalStageGuard;
use OCA\Decidiq\Service\MandateDirectory;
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
		$flows->expects($this->once())->method('openRouteTasksOn')->with('item-1')->willReturn(self::openTasks());

		$service = new ApprovalRouteService(
			store: $store,
			guard: new ApprovalStageGuard(new MandateDirectory($store)),
			mapper: new ApprovalRouteStepMapper(),
			flows: $flows,
		);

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
		$flows->method('openRouteTasksOn')->willReturn(self::openTasks());

		$service = new ApprovalRouteService(
			store: $store,
			guard: new ApprovalStageGuard(new MandateDirectory($store)),
			mapper: new ApprovalRouteStepMapper(),
			flows: $flows,
		);

		$clearance = (new SubjectClearanceService())->clearanceFor(routes: $service->routesWithStagesFor(subject: 'item-1'));

		$this->assertTrue($clearance['cleared']);
	}
}
