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

use OCA\Decidiq\Service\MotionService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\RecusalGuard;
use OCA\Decidiq\Service\VotingOpenedNotifier;
use OCA\Decidiq\Service\VotingRoundOpener;
use OCA\Decidiq\Service\VotingRoundPreflight;
use OCA\Decidiq\Service\VotingRoundRequest;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;

/**
 * A round counts a recused member out of its eligible participants (REQ-COIR-002).
 *
 * @spec openspec/specs/conflict-of-interest/spec.md#requirement-req-coir-002-a-recused-member-cannot-vote-on-the-matter
 */
class VotingRoundRecusalTest extends TestCase {

	/**
	 * The opener with the given guard, over doubles.
	 *
	 * @param RecusalGuard|null $recusals The guard, or null for none
	 *
	 * @return VotingRoundOpener
	 */
	private function opener(?RecusalGuard $recusals): VotingRoundOpener {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$logger        = new NullLogger();
		$motionService = $this->createMock(MotionService::class);
		$resolver      = new ParticipantResolver(logger: $logger, objectService: $objectService);
		$container     = $this->createMock(ContainerInterface::class);

		return new VotingRoundOpener(
			motionService: $motionService,
			participantResolver: $resolver,
			preflight: new VotingRoundPreflight(
				logger: $logger,
				motionService: $motionService,
				participantResolver: $resolver,
				templateService: $this->createMock(\OCA\Decidiq\Service\ProcessTemplateService::class),
				objectService: $objectService,
			),
			notifier: new VotingOpenedNotifier(logger: $logger, participantResolver: $resolver, container: $container),
			objectService: $objectService,
			recusals: $recusals,
		);
	}//end opener()

	/**
	 * Run the opener's step that leaves recused members out.
	 *
	 * @param VotingRoundOpener                 $opener The opener
	 * @param array<string, array<int, string>> $split  The preset participants split into eligible and excluded
	 *
	 * @return array<string, array<int, string>>
	 */
	private function without(VotingRoundOpener $opener, array $split): array {
		$request = new VotingRoundRequest(motionId: 'M-12', meetingId: 'meeting-1', votingMethod: 'for-against-abstain', isSecret: false);
		$method  = new ReflectionMethod(VotingRoundOpener::class, 'withoutRecused');

		return $method->invoke($opener, $request, $split);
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

		$split = $this->without($this->opener($guard), ['eligible' => ['P-anna', 'P-bert'], 'excluded' => ['P-gone']]);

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

		$this->assertSame($split, $this->without($this->opener($guard), $split));
		$this->assertSame($split, $this->without($this->opener(null), $split));

		$none = $this->createMock(RecusalGuard::class);
		$none->expects($this->never())->method('recusedAmong');
		$empty = ['eligible' => [], 'excluded' => ['P-gone']];
		$this->assertSame($empty, $this->without($this->opener($none), $empty));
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
		$this->without($this->opener($guard), ['eligible' => ['P-anna'], 'excluded' => []]);
	}//end testARoundDoesNotOpenWhenTheDeclarationsCannotBeRead()
}//end class
