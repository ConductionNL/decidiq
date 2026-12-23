<?php

/**
 * Edge-case tests for SubjectClearanceService.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\SubjectClearanceService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Malformed routes and stages, and a waiting step with no actor.
 */
#[CoversClass(\OCA\Decidiq\Service\SubjectClearanceService::class)]
class SubjectClearanceServiceCoverageTest extends TestCase {

	/**
	 * A route or stage that is not an array is skipped, not counted as waiting.
	 *
	 * @return void
	 */
	public function testNonArrayRoutesAndStagesAreSkipped(): void {
		$service = new SubjectClearanceService();

		$clearance = $service->clearanceFor(routes: [
			'garbage',
			['id' => 'r-1', 'name' => 'Juridisch', 'stages' => ['garbage', ['status' => 'pending', 'sequence' => 2, 'assignedPerson' => 'jurist', 'label' => 'Toets']]],
			['id' => 'r-2', 'name' => 'Financieel', 'stages' => [42, ['status' => 'approved']]],
		]);

		self::assertSame(
			[
				'cleared' => false,
				'waitingOn' => [[
					'route' => 'r-1', 'routeName' => 'Juridisch', 'stage' => 2, 'stageName' => 'Toets', 'actor' => 'jurist', 'dueAt' => '',
				]],
			],
			$clearance
		);
	}//end testNonArrayRoutesAndStagesAreSkipped()

	/**
	 * A waiting step without an actor is described as such.
	 *
	 * @return void
	 */
	public function testAStepWithNoActorIsDescribed(): void {
		$service = new SubjectClearanceService();

		$sentence = $service->describe(clearance: [
			'cleared' => false,
			'waitingOn' => [
				['routeName' => 'Juridisch', 'actor' => ''],
				['routeName' => '', 'actor' => 'griffier'],
			],
		]);

		self::assertSame('Still waiting on Juridisch, at a step with no actor assigned; a route, waiting on griffier.', $sentence);
	}//end testAStepWithNoActorIsDescribed()
}//end class
