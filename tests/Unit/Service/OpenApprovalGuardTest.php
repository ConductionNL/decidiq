<?php

/**
 * Unit tests for OpenApprovalGuard: verb states and routes read off flow tasks.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use OCA\Decidiq\Service\OpenApprovalGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for OpenApprovalGuard.
 */
#[CoversClass(\OCA\Decidiq\Service\OpenApprovalGuard::class)]
class OpenApprovalGuardTest extends TestCase {

	/**
	 * Each verb maps to its state; an unknown verb to none.
	 *
	 * @return void
	 */
	public function testStateForVerb(): void {
		$guard = new OpenApprovalGuard();

		$this->assertSame(OpenApprovalGuard::STATE_GRANTED, $guard->stateForVerb('approved'));
		$this->assertSame(OpenApprovalGuard::STATE_REFUSED, $guard->stateForVerb('niet-ontvankelijk'));
		$this->assertSame('', $guard->stateForVerb('pondered'));
	}//end testStateForVerb()

	/**
	 * A task of a flow that no route compiled carries no route id; a route flow carries its id.
	 *
	 * @return void
	 */
	public function testRouteIdComesOnlyFromRouteFlows(): void {
		$routes = (new OpenApprovalGuard())->routesFromOpenTasks(
			[
				['node' => 'step-1-1', 'run' => 'r1', 'flow' => 'someone-elses-flow'],
				['node' => 'step-1-1', 'run' => 'r2', 'flow' => ApprovalRouteFlowCompiler::FLOW_NAME_PREFIX . 'route-7:decision-1'],
			]
		);

		$this->assertSame(['', 'route-7'], array_column($routes, 'id'));
	}//end testRouteIdComesOnlyFromRouteFlows()

	/**
	 * Run tasks become step rows: status from the outcome, every field carried, runs and steps in display order.
	 *
	 * @return void
	 */
	public function testRunTasksBecomeOrderedStepRows(): void {
		$flow  = 'decidiq-approval-route:r-1:1';
		$tasks = [
			['uuid' => 't-late', 'node' => 'step-2-1', 'run' => 'run-a', 'flow' => $flow, 'title' => 'Second', 'terminal' => true, 'outcome' => ' approved ', 'decidedBy' => 'u1', 'decidedAt' => '2026-12-02', 'comment' => 'fine', 'lapsed' => true, 'createdAt' => '2026-12-01', 'candidates' => ['x' => 'u1'], 'outcomes' => ['approved'], 'waitingOn' => 'w', 'agendaItem' => 'ai-1'],
			'not-a-task',
			['uuid' => 't-bookkeeping', 'node' => 'start', 'run' => 'run-a', 'flow' => $flow],
			['uuid' => 't-first', 'node' => 'step-1-2', 'run' => 'run-a', 'flow' => $flow, 'title' => 'First b', 'assignee' => 'u2', 'dueAt' => '2026-12-09'],
			['uuid' => 't-first-a', 'node' => 'step-1-1', 'run' => 'run-a', 'flow' => $flow, 'terminal' => true],
			['uuid' => 't-other-run', 'node' => 'step-1-1', 'run' => 'run-b', 'flow' => $flow],
		];

		$steps = (new OpenApprovalGuard())->stepsFromRunTasks($tasks);

		$this->assertSame(['t-first-a', 't-first', 't-late', 't-other-run'], array_column($steps, 'task'));
		$this->assertSame(['cancelled', 'active', 'approved', 'active'], array_column($steps, 'status'));
		$this->assertSame([1, 2, 1, 1], array_column($steps, 'slot'));
		$this->assertSame(
			[
				'task' => 't-late', 'run' => 'run-a', 'route' => 'r-1', 'sequence' => 2, 'slot' => 1, 'label' => 'Second',
				'assignedPerson' => '', 'dueAt' => '', 'status' => 'approved', 'decidedBy' => 'u1', 'decidedAt' => '2026-12-02',
				'comment' => 'fine', 'lapsed' => true, 'createdAt' => '2026-12-01', 'candidates' => ['u1'], 'outcomes' => ['approved'],
				'waitingOn' => 'w', 'agendaItem' => 'ai-1',
			],
			$steps[2]
		);
		$this->assertSame('u2', $steps[1]['assignedPerson']);
		$this->assertSame('2026-12-09', $steps[1]['dueAt']);
	}//end testRunTasksBecomeOrderedStepRows()

	/**
	 * Open step tasks become one route per run, its stages in sequence order, bookkeeping tasks left out.
	 *
	 * @return void
	 */
	public function testOpenStepTasksBecomeOneRoutePerRunInSequenceOrder(): void {
		$flow   = 'decidiq-approval-route:r-9:1';
		$routes = (new OpenApprovalGuard())->routesFromOpenTasks(
			[
				['node' => 'step-2-1', 'run' => 'a', 'flow' => $flow, 'title' => 'Two', 'assignee' => 'u2', 'dueAt' => '2026-12-02'],
				'junk',
				['node' => 'bookkeeping', 'run' => 'a', 'flow' => $flow],
				['node' => 'step-1-1', 'run' => 'a', 'flow' => $flow, 'title' => 'One'],
				['node' => 'step-1-1', 'run' => 'b', 'flow' => $flow],
			]
		);

		$this->assertSame(['a', 'b'], array_column($routes, 'run'));
		$this->assertSame(['r-9', 'r-9'], array_column($routes, 'id'));
		$this->assertSame(
			[
				['sequence' => 1, 'label' => 'One', 'assignedPerson' => '', 'dueAt' => '', 'status' => 'active'],
				['sequence' => 2, 'label' => 'Two', 'assignedPerson' => 'u2', 'dueAt' => '2026-12-02', 'status' => 'active'],
			],
			$routes[0]['stages']
		);
		$this->assertCount(1, $routes[1]['stages']);
	}//end testOpenStepTasksBecomeOneRoutePerRunInSequenceOrder()
}//end class
