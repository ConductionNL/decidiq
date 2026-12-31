<?php

/**
 * Unit tests for WorkflowService: domain workflow flags and policy overrides.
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

use OCA\Decidiq\Service\WorkflowService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for WorkflowService.
 */
#[CoversClass(\OCA\Decidiq\Service\WorkflowService::class)]
class WorkflowServiceCoverageTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var WorkflowService
	 */
	private WorkflowService $service;

	/**
	 * Build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->service = new WorkflowService();
	}//end setUp()

	/**
	 * A known domain answers its own workflow; an unknown one the restricted fallback.
	 *
	 * @return void
	 */
	public function testGetDomainWorkflow(): void {
		$this->assertSame(['opened:adjourned'], $this->service->getDomainWorkflow('legislative')['chairOnlyTransitions']);
		$this->assertSame(
			['allowPause' => false, 'allowAdjourn' => false, 'quorumEnforced' => true, 'chairOnlyTransitions' => []],
			$this->service->getDomainWorkflow('martian')
		);
	}//end testGetDomainWorkflow()

	/**
	 * A policy override replaces the domain workflow outright.
	 *
	 * @return void
	 */
	public function testPolicyOverrideWins(): void {
		$override = ['allowPause' => true];

		$this->assertSame($override, $this->service->getDomainWorkflow('corporate', $override));
		$this->assertTrue($this->service->isTransitionAllowed('corporate', 'opened', 'paused', $override));
		$this->assertFalse($this->service->isQuorumRequired('legislative', ['quorumEnforced' => false]));
	}//end testPolicyOverrideWins()

	/**
	 * Pause and adjourn follow the domain flags; other transitions are allowed.
	 *
	 * @return void
	 */
	public function testIsTransitionAllowed(): void {
		$this->assertTrue($this->service->isTransitionAllowed('legislative', 'opened', 'paused'));
		$this->assertFalse($this->service->isTransitionAllowed('association', 'opened', 'paused'));
		$this->assertTrue($this->service->isTransitionAllowed('association', 'opened', 'adjourned'));
		$this->assertFalse($this->service->isTransitionAllowed('corporate', 'opened', 'adjourned'));
		$this->assertTrue($this->service->isTransitionAllowed('corporate', 'scheduled', 'opened'));
		$this->assertTrue($this->service->isTransitionAllowed('corporate', 'paused', 'adjourned'));
		$this->assertTrue($this->service->isTransitionAllowed('x', 'opened', 'paused', []));
	}//end testIsTransitionAllowed()

	/**
	 * Quorum follows the domain, defaulting to not required when undeclared.
	 *
	 * @return void
	 */
	public function testIsQuorumRequired(): void {
		$this->assertTrue($this->service->isQuorumRequired('corporate'));
		$this->assertFalse($this->service->isQuorumRequired('operations'));
		$this->assertTrue($this->service->isQuorumRequired('unknown'));
		$this->assertFalse($this->service->isQuorumRequired('x', []));
	}//end testIsQuorumRequired()

	/**
	 * Only the declared chair-only transitions need the chair.
	 *
	 * @return void
	 */
	public function testRequiresChairAuthorization(): void {
		$this->assertTrue($this->service->requiresChairAuthorization('legislative', 'opened', 'adjourned'));
		$this->assertFalse($this->service->requiresChairAuthorization('legislative', 'opened', 'paused'));
		$this->assertFalse($this->service->requiresChairAuthorization('citizen', 'opened', 'adjourned'));
		$this->assertTrue($this->service->requiresChairAuthorization('x', 'a', 'b', ['chairOnlyTransitions' => ['a:b']]));
		$this->assertFalse($this->service->requiresChairAuthorization('x', 'a', 'b', []));
	}//end testRequiresChairAuthorization()

}//end class
