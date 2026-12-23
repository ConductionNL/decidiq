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

}//end class
