<?php

/**
 * Unit tests for ApprovalRouteRefusals: route features the installed OpenRegister lacks.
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

use OCA\Decidiq\Service\ApprovalRouteFlowCapabilities;
use OCA\Decidiq\Service\ApprovalRouteRefusals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ApprovalRouteRefusals.
 */
#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteRefusals::class)]
class ApprovalRouteRefusalsTest extends TestCase {

	/**
	 * Refusals over a capabilities double offering only the given features.
	 *
	 * @param list<string> $offered The offered features.
	 *
	 * @return ApprovalRouteRefusals
	 */
	private function refusals(array $offered): ApprovalRouteRefusals {
		$capabilities = $this->createMock(ApprovalRouteFlowCapabilities::class);
		$capabilities->method('offers')->willReturnCallback(static fn (string $feature): bool => in_array($feature, $offered, true));
		return new ApprovalRouteRefusals(capabilities: $capabilities);
	}//end refusals()

	/**
	 * The refusal text for a feature.
	 *
	 * @param string $where   Where the feature is used.
	 * @param string $feature The feature.
	 *
	 * @return string
	 */
	private static function missing(string $where, string $feature): string {
		return $where . ' uses ' . $feature . ', which the installed OpenRegister does not offer, so the route cannot be saved.';
	}//end missing()

	/**
	 * A route deadline and exclusion list are refused when not offered.
	 *
	 * @return void
	 */
	public function testOfRouteRefusesUnofferedRouteFeatures(): void {
		$route = ['deadline' => '2026-12-31', 'excluded' => ['bob']];

		$this->assertSame(
			[
				self::missing('The route', ApprovalRouteFlowCapabilities::DEADLINE_SPLIT),
				self::missing('The route', ApprovalRouteFlowCapabilities::EXCLUSION_LIST),
			],
			$this->refusals([])->ofRoute($route)
		);
		$this->assertSame([], $this->refusals(ApprovalRouteFlowCapabilities::ALL)->ofRoute($route));
		$this->assertSame([], $this->refusals([])->ofRoute(['deadline' => ' ', 'excluded' => []]));
	}//end testOfRouteRefusesUnofferedRouteFeatures()

	/**
	 * Every step feature is refused when not offered.
	 *
	 * @return void
	 */
	public function testOfStepRefusesUnofferedStepFeatures(): void {
		$step = [
			'actorRule'          => 'chair',
			'onSilence'          => 'hold',
			'askSubstituteAfter' => 3,
			'thresholdKind'      => 'count',
			'nominationGroup'    => 'raad',
		];

		$this->assertSame(
			[
				self::missing('Step 2', ApprovalRouteFlowCapabilities::PERFORMER_RULE),
				self::missing('Step 2', ApprovalRouteFlowCapabilities::HOLD),
				self::missing('Step 2', ApprovalRouteFlowCapabilities::REMINDER),
				self::missing('Step 2', ApprovalRouteFlowCapabilities::PARTIAL_THRESHOLD),
				self::missing('Step 2', ApprovalRouteFlowCapabilities::NOMINATION),
			],
			$this->refusals([])->ofStep($step, 2)
		);
		$this->assertSame([], $this->refusals(ApprovalRouteFlowCapabilities::ALL)->ofStep($step, 2));
	}//end testOfStepRefusesUnofferedStepFeatures()

	/**
	 * A step naming nobody is refused; a declared lapse outcome needs its feature.
	 *
	 * @return void
	 */
	public function testOfStepWithoutActorAndWithLapseOutcome(): void {
		$this->assertSame(
			[
				'Step 1 names nobody who acts on it; a step that runs as a task needs a person, a body or a role.',
				self::missing('Step 1', ApprovalRouteFlowCapabilities::LAPSE_OUTCOME),
			],
			$this->refusals([])->ofStep(['actor' => ' ', 'onSilence' => 'approve', 'thresholdKind' => 'all'], 1)
		);
		$this->assertSame([], $this->refusals([])->ofStep(['actor' => 'alice'], 1));
	}//end testOfStepWithoutActorAndWithLapseOutcome()

}//end class
