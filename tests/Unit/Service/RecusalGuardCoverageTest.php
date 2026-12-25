<?php

/**
 * Unit tests for RecusalGuard edge paths: plain refusal, odd relations, missing decisions.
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

use OCA\Decidiq\Service\AmendmentOrderService;
use OCA\Decidiq\Service\ConflictOfInterestService;
use OCA\Decidiq\Service\ParticipantToPersonMembershipResolver;
use OCA\Decidiq\Service\RecusalGuard;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for RecusalGuard.
 */
#[CoversClass(\OCA\Decidiq\Service\RecusalGuard::class)]
class RecusalGuardCoverageTest extends TestCase {

	/**
	 * The conflicts service.
	 *
	 * @var ConflictOfInterestService&MockObject
	 */
	private ConflictOfInterestService&MockObject $conflicts;

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->conflicts = $this->createMock(ConflictOfInterestService::class);
		$this->objects   = $this->createMock(ObjectServiceInterface::class);
	}//end setUp()

	/**
	 * The guard.
	 *
	 * @return RecusalGuard
	 */
	private function guard(): RecusalGuard {
		$crosswalk = $this->createMock(ParticipantToPersonMembershipResolver::class);
		$crosswalk->method('resolve')->willReturn(null);
		return new RecusalGuard(
			conflicts: $this->conflicts,
			participantCrosswalk: $crosswalk,
			objectService: $this->objects,
			amendmentOrder: $this->createMock(AmendmentOrderService::class),
		);
	}//end guard()

	/**
	 * A recusal without a description refuses with the plain message; a missing decision is still checked by id.
	 *
	 * @return void
	 */
	public function testARecusalWithoutReasonRefusesPlainly(): void {
		$this->objects->expects($this->once())->method('find')->willReturn(null);
		$this->conflicts->expects($this->once())
			->method('getActiveConflicts')
			->with('p1', 'motion-1')
			->willReturn(['actionTaken' => 'recused-from-vote', 'description' => '  ']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('You declared a conflict of interest on this matter and are recused from the vote.');
		$this->guard()->assertNotRecused(['relations' => [['schema' => 'motion', 'id' => 'motion-1']]], 'p1');
	}//end testARecusalWithoutReasonRefusesPlainly()

	/**
	 * Relations that are not motions or amendments, or have no id, are no matter to check.
	 *
	 * @return void
	 */
	public function testRelationsThatAreNoMatterAreIgnored(): void {
		$this->objects->expects($this->never())->method('find');
		$this->conflicts->expects($this->never())->method('getActiveConflicts');

		$this->guard()->assertNotRecused(
			['relations' => ['junk', ['schema' => 'meeting', 'id' => 'm1'], ['schema' => 'motion', 'id' => '']]],
			'p1'
		);
	}//end testRelationsThatAreNoMatterAreIgnored()

}//end class
