<?php

/**
 * Unit tests for the voting round leaving recused members out of its eligible participants.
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
 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\RecusalGuard;
use OCA\Decidiq\Service\VotingGroupResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A round counts a recused member out of its eligible participants (REQ-COIR-002).
 *
 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
 */
class VotingRoundRecusalTest extends TestCase {

	/**
	 * The voting group resolver with the given guard, over doubles.
	 *
	 * @param RecusalGuard|null $recusals The guard, or null for none
	 *
	 * @return VotingGroupResolver
	 */
	private function resolver(?RecusalGuard $recusals): VotingGroupResolver {
		$objectService = $this->createMock(ObjectServiceInterface::class);

		return new VotingGroupResolver(
			participants: new ParticipantResolver(logger: new NullLogger(), objectService: $objectService),
			objectService: $objectService,
			recusals: $recusals,
		);
	}//end resolver()

	/**
	 * Run the step that leaves recused members out, for motion M-12.
	 *
	 * @param VotingGroupResolver               $resolver The resolver
	 * @param array<string, array<int, string>> $split    The preset participants split into eligible and excluded
	 *
	 * @return array<string, array<int, string>>
	 */
	private function without(VotingGroupResolver $resolver, array $split): array {
		return $resolver->withoutRecused(subject: ['type' => 'motion', 'id' => 'M-12'], split: $split);
	}//end without()

	/**
	 * Anna is recused on motion M-12: she leaves the eligible participants and joins the excluded ones.
	 *
	 * @return void
	 */
	public function testARecusedMemberMovesFromEligibleToExcluded(): void {
		$guard = $this->createMock(RecusalGuard::class);
		$guard->expects($this->once())->method('recusedAmong')
			->with(['relations' => [['schema' => 'motion', 'id' => 'M-12']]], ['P-anna', 'P-bert'])
			->willReturn(['P-anna']);

		$split = $this->without($this->resolver($guard), ['eligible' => ['P-anna', 'P-bert'], 'excluded' => ['P-gone']]);

		$this->assertSame(['eligible' => ['P-bert'], 'excluded' => ['P-gone', 'P-anna']], $split);
	}//end testARecusedMemberMovesFromEligibleToExcluded()

	/**
	 * Nobody recused, nobody eligible, or no guard: the split stays as it is.
	 *
	 * @return void
	 */
	public function testTheSplitStaysWhenNobodyIsRecused(): void {
		$guard = $this->createMock(RecusalGuard::class);
		$guard->method('recusedAmong')->willReturn([]);
		$split = ['eligible' => ['P-bert'], 'excluded' => []];

		$this->assertSame($split, $this->without($this->resolver($guard), $split));
		$this->assertSame($split, $this->without($this->resolver(null), $split));

		$none = $this->createMock(RecusalGuard::class);
		$none->expects($this->never())->method('recusedAmong');
		$empty = ['eligible' => [], 'excluded' => ['P-gone']];
		$this->assertSame($empty, $this->without($this->resolver($none), $empty));
	}//end testTheSplitStaysWhenNobodyIsRecused()

	/**
	 * A guard that cannot read the declarations stops the round from opening.
	 *
	 * @return void
	 */
	public function testARoundDoesNotOpenWhenTheDeclarationsCannotBeRead(): void {
		$guard = $this->createMock(RecusalGuard::class);
		$guard->method('recusedAmong')->willThrowException(new RuntimeException('unavailable'));

		$this->expectException(RuntimeException::class);
		$this->without($this->resolver($guard), ['eligible' => ['P-anna'], 'excluded' => []]);
	}//end testARoundDoesNotOpenWhenTheDeclarationsCannotBeRead()

	/**
	 * The lookup for a round without presets asks the guard about the given members,
	 * and asks nothing without a guard or without members.
	 *
	 * @return void
	 */
	public function testRecusedOfAsksTheGuardAboutTheGivenMembers(): void {
		$guard = $this->createMock(RecusalGuard::class);
		$guard->expects($this->once())->method('recusedAmong')
			->with(['relations' => [['schema' => 'motion', 'id' => 'M-12']]], ['P-anna', 'P-bert'])
			->willReturn(['P-anna']);

		$subject = ['type' => 'motion', 'id' => 'M-12'];
		$this->assertSame(['P-anna'], $this->resolver($guard)->recusedOf(subject: $subject, participantIds: [3 => 'P-anna', 5 => 'P-bert']));
		$this->assertSame([], $this->resolver($guard)->recusedOf(subject: $subject, participantIds: []));
		$this->assertSame([], $this->resolver(null)->recusedOf(subject: $subject, participantIds: ['P-anna']));
	}//end testRecusedOfAsksTheGuardAboutTheGivenMembers()
}//end class
