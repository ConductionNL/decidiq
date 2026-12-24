<?php

/**
 * Decidiq VotingServiceCoverageTest
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ParticipantUuidLookup;
use OCA\Decidiq\Service\VoteCastingService;
use OCA\Decidiq\Service\VotingRoundCloser;
use OCA\Decidiq\Service\VotingRoundOpener;
use OCA\Decidiq\Service\VotingRoundProjection;
use OCA\Decidiq\Service\VotingRoundResults;
use OCA\Decidiq\Service\VotingService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The anonymised close and the public projection state of the voting facade.
 */
#[CoversClass(\OCA\Decidiq\Service\VotingService::class)]
class VotingServiceCoverageTest extends TestCase {

	private VotingRoundCloser&MockObject $closer;

	private VotingRoundResults&MockObject $results;

	private VotingRoundProjection&MockObject $projection;

	private VotingService $service;

	/**
	 * The facade over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->closer     = $this->createMock(VotingRoundCloser::class);
		$this->results    = $this->createMock(VotingRoundResults::class);
		$this->projection = $this->createMock(VotingRoundProjection::class);
		$this->service    = new VotingService(
			$this->createMock(VotingRoundOpener::class),
			$this->createMock(VoteCastingService::class),
			$this->closer,
			$this->results,
			$this->projection,
			$this->createMock(ParticipantUuidLookup::class),
		);
	}//end setUp()

	/**
	 * The anonymised close applies the chair's casting vote, then closes with
	 * anonymisation on and the round's tally.
	 *
	 * @return void
	 */
	public function testTheAnonymisedCloseAnonymisesWithTheTally(): void {
		$tally = ['for' => 3, 'against' => 3, 'abstain' => 0];
		$this->results->expects($this->once())->method('tally')->with('round-1')->willReturn($tally);
		$this->closer->expects($this->once())->method('applyChairCastingVote')->with('round-1', 'for');
		$this->closer->expects($this->once())->method('close')->with('round-1', true, $tally)->willReturn(['id' => 'round-1', 'status' => 'closed']);

		$this->assertSame(['id' => 'round-1', 'status' => 'closed'], $this->service->closeVotingRoundAnonymised('round-1', 'for'));
	}//end testTheAnonymisedCloseAnonymisesWithTheTally()

	/**
	 * The public state is the projection's answer, null included.
	 *
	 * @return void
	 */
	public function testThePublicStateIsTheProjections(): void {
		$this->projection->method('publicState')->willReturnMap([['round-1', ['votesFor' => 3]], ['secret', null]]);

		$this->assertSame(['votesFor' => 3], $this->service->getPublicState('round-1'));
		$this->assertNull($this->service->getPublicState('secret'));
	}//end testThePublicStateIsTheProjections()
}//end class
