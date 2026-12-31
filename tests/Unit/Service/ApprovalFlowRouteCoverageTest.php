<?php

/**
 * Unit tests for ApprovalFlowRoute: substitutes and nominations off the main path.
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

use DateTimeImmutable;
use OCA\Decidiq\Service\ApprovalAbsences;
use OCA\Decidiq\Service\ApprovalFlowRoute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ApprovalFlowRoute.
 */
#[CoversClass(\OCA\Decidiq\Service\ApprovalFlowRoute::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalNomination::class)]
class ApprovalFlowRouteCoverageTest extends TestCase {

	/**
	 * Only person steps whose actor is away get the delegate as substitute.
	 *
	 * @return void
	 */
	public function testWithSubstitutesNamesTheDelegateOfAnAbsentPerson(): void {
		$now      = new DateTimeImmutable('2026-12-08T10:00:00+00:00');
		$absences = $this->createMock(ApprovalAbsences::class);
		$absences->expects($this->exactly(2))
			->method('absenceDelegateOf')
			->willReturnCallback(
				static fn (string $person, DateTimeImmutable $at): ?string => ($person === 'alice' && $at === $now) ? 'bob' : null
			);
		$route = [
			'steps' => [
				['actorType' => 'person', 'actor' => 'alice'],
				'junk',
				['actorType' => 'role', 'actor' => 'griffier'],
				['actorType' => 'person', 'actor' => 'carol'],
			],
		];

		$out = (new ApprovalFlowRoute(absences: $absences))->withSubstitutes($route, $now);

		$this->assertSame(
			[
				['actorType' => 'person', 'actor' => 'alice', 'substitute' => 'bob'],
				'junk',
				['actorType' => 'role', 'actor' => 'griffier'],
				['actorType' => 'person', 'actor' => 'carol'],
			],
			$out['steps']
		);
	}//end testWithSubstitutesNamesTheDelegateOfAnAbsentPerson()

	/**
	 * Non-array nominations are ignored; a route without step list comes back as is.
	 *
	 * @return void
	 */
	public function testNominatedRouteWithoutStepsIsReturnedAsIs(): void {
		$out = (new ApprovalFlowRoute())->forFlow(
			['name' => 'R', 'steps' => 'not-a-list', 'nominations' => ['x'], 'nominatedBy' => 'alice'],
			['nominations' => 'not-a-list', 'requester' => 'alice']
		);

		$this->assertSame(['name' => 'R', 'steps' => 'not-a-list'], $out);
	}//end testNominatedRouteWithoutStepsIsReturnedAsIs()

}//end class
