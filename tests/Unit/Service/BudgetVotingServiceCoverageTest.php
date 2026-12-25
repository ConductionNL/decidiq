<?php

/**
 * Unit tests for the refusals and ranking ties of BudgetVotingService.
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

use InvalidArgumentException;
use OCA\Decidiq\Exception\ParticipationValidationException;
use OCA\Decidiq\Service\AdvisoryVoteService;
use OCA\Decidiq\Service\BudgetVotingService;
use OCA\Decidiq\Service\ParticipationLifecycleService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Missing records, wrong states, ranking ties and the ways a proposal names its round.
 */
#[CoversClass(\OCA\Decidiq\Service\BudgetVotingService::class)]
#[UsesClass(\OCA\Decidiq\Service\SavedObjectNormaliser::class)]
#[UsesClass(\OCA\Decidiq\Exception\ParticipationValidationException::class)]
#[UsesClass(\OCA\Decidiq\Service\ProposalTallyWriteScope::class)]
#[UsesClass(RegisterOptions::class)]
class BudgetVotingServiceCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The lifecycle service.
	 *
	 * @var ParticipationLifecycleService&MockObject
	 */
	private ParticipationLifecycleService&MockObject $lifecycle;

	/**
	 * The advisory vote service.
	 *
	 * @var AdvisoryVoteService&MockObject
	 */
	private AdvisoryVoteService&MockObject $advisory;

	/**
	 * Service under test.
	 *
	 * @var BudgetVotingService
	 */
	private BudgetVotingService $service;

	/**
	 * Build the service with a marking l10n.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects   = $this->createMock(ObjectServiceInterface::class);
		$this->lifecycle = $this->createMock(ParticipationLifecycleService::class);
		$this->advisory  = $this->createMock(AdvisoryVoteService::class);
		$l10n            = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => '[' . $text . ']');
		$this->service = new BudgetVotingService(
			lifecycleService: $this->lifecycle,
			advisoryVoteService: $this->advisory,
			objectService: $this->objects,
			l10n: $l10n
		);
	}//end setUp()

	/**
	 * An entity double serializing to the data.
	 *
	 * @param array<string,mixed> $data The data.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A blank title is refused before any lookup.
	 *
	 * @return void
	 */
	public function testSubmitRefusesBlankTitle(): void {
		$this->objects->expects(self::never())->method('find');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('[Proposal title must not be empty]');

		$this->service->submitProposal(budgetId: 'b1', title: '   ', description: '', requested: 10, submitterId: 'alice');
	}//end testSubmitRefusesBlankTitle()

	/**
	 * A proposal for a round that does not exist is refused.
	 *
	 * @return void
	 */
	public function testSubmitRefusesMissingRound(): void {
		$this->objects->method('find')->willReturn(null);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('[The participatory budget was not found.]');

		$this->service->submitProposal(budgetId: 'b1', title: 'Park', description: '', requested: 10, submitterId: 'alice');
	}//end testSubmitRefusesMissingRound()

	/**
	 * A non-positive amount is refused.
	 *
	 * @return void
	 */
	public function testSubmitRefusesNonPositiveAmount(): void {
		$this->objects->method('find')->willReturn($this->entity(['totalAmount' => 100]));
		$this->lifecycle->method('budgetAcceptsProposals')->willReturn(true);
		$this->objects->expects(self::never())->method('saveObject');
		$this->expectException(ParticipationValidationException::class);
		$this->expectExceptionMessage('requestedAmount must be a positive number');

		$this->service->submitProposal(budgetId: 'b1', title: 'Park', description: '', requested: 0, submitterId: 'alice');
	}//end testSubmitRefusesNonPositiveAmount()

	/**
	 * A category is stored when given; a round without a total accepts any amount.
	 *
	 * @return void
	 */
	public function testSubmitStoresTheCategory(): void {
		$this->objects->method('find')->willReturn($this->entity([]));
		$this->lifecycle->method('budgetAcceptsProposals')->willReturn(true);
		$this->objects->expects(self::once())->method('saveObject')
			->with(self::callback(static fn (array $object): bool => $object['category'] === 'green' && $object['requestedAmount'] === 5000.0))
			->willReturnCallback(fn (array $object): ObjectEntity => $this->entity($object));

		$result = $this->service->submitProposal(budgetId: 'b1', title: ' Park ', description: 'd', requested: 5000, submitterId: 'alice', category: 'green');

		$this->assertSame('Park', $result['title']);
		$this->assertSame('green', $result['category']);
	}//end testSubmitStoresTheCategory()

	/**
	 * A proposal may ask for exactly the round's total amount.
	 *
	 * @return void
	 */
	public function testSubmitAcceptsTheWholeRoundTotal(): void {
		$this->objects->method('find')->willReturn($this->entity(['totalAmount' => 100]));
		$this->lifecycle->method('budgetAcceptsProposals')->willReturn(true);
		$this->objects->expects(self::once())->method('saveObject')
			->willReturnCallback(fn (array $object): ObjectEntity => $this->entity($object));

		$result = $this->service->submitProposal(budgetId: 'b1', title: 'Park', description: '', requested: 100, submitterId: 'alice');

		$this->assertSame(100.0, $result['requestedAmount']);
	}//end testSubmitAcceptsTheWholeRoundTotal()

	/**
	 * Validating a missing proposal is refused.
	 *
	 * @return void
	 */
	public function testValidateRefusesMissingProposal(): void {
		$this->objects->method('find')->willReturn(null);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('[The budget proposal was not found.]');

		$this->service->validateProposal(proposalId: 'p1', approve: true);
	}//end testValidateRefusesMissingProposal()

	/**
	 * Only a submitted proposal can be validated.
	 *
	 * @return void
	 */
	public function testValidateRefusesANonSubmittedProposal(): void {
		$this->objects->method('find')->willReturn($this->entity(['status' => 'validated']));
		$this->objects->expects(self::never())->method('saveObject');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('[Only a submitted proposal can be validated or rejected]');

		$this->service->validateProposal(proposalId: 'p1', approve: true);
	}//end testValidateRefusesANonSubmittedProposal()

	/**
	 * A rejection stores status rejected.
	 *
	 * @return void
	 */
	public function testValidateRejects(): void {
		$this->objects->method('find')->willReturn($this->entity(['status' => 'submitted']));
		$this->objects->method('saveObject')->willReturnCallback(fn (array $object): ObjectEntity => $this->entity($object));

		$this->assertSame('rejected', $this->service->validateProposal(proposalId: 'p1', approve: false)['status']);
	}//end testValidateRejects()

	/**
	 * Voting on a missing proposal is refused.
	 *
	 * @return void
	 */
	public function testVoteRefusesMissingProposal(): void {
		$this->objects->method('find')->willReturn(null);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('[The budget proposal was not found.]');

		$this->service->castAdvisoryVote(proposalId: 'p1', voterId: 'v', value: 'for');
	}//end testVoteRefusesMissingProposal()

	/**
	 * Voting on a proposal that is not validated is refused.
	 *
	 * @return void
	 */
	public function testVoteRefusesUnvalidatedProposal(): void {
		$this->objects->method('find')->willReturn($this->entity(['status' => 'submitted']));
		$this->advisory->expects(self::never())->method('applyAdvisoryTally');
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('[Only validated proposals can be voted on]');

		$this->service->castAdvisoryVote(proposalId: 'p1', voterId: 'v', value: 'for');
	}//end testVoteRefusesUnvalidatedProposal()

	/**
	 * A round referenced as an object with a uuid is resolved and the vote is tallied.
	 *
	 * @return void
	 */
	public function testVoteResolvesARoundGivenAsAnObject(): void {
		$this->objects->method('find')->willReturnCallback(
			fn (string $id): ObjectEntity => match ($id) {
				'p1'    => $this->entity(['status' => 'validated', 'relations' => ['junk', ['schema' => 'meeting', 'id' => 'm1']], 'participatoryBudget' => ['uuid' => 'b-9']]),
				'b-9'   => $this->entity(['id' => 'b-9']),
			}
		);
		$this->lifecycle->method('budgetAcceptsVotes')->willReturn(true);
		$this->advisory->expects(self::once())->method('applyAdvisoryTally')
			->with('p1', 'v', 'for')
			->willReturn(['votesFor' => 1]);

		$this->assertSame(['votesFor' => 1], $this->service->castAdvisoryVote(proposalId: 'p1', voterId: 'v', value: 'for'));
	}//end testVoteResolvesARoundGivenAsAnObject()

	/**
	 * A round object without id or uuid does not resolve: voting is closed.
	 *
	 * @return void
	 */
	public function testVoteClosedWhenRoundObjectHasNoId(): void {
		$this->objects->expects(self::once())->method('find')
			->willReturn($this->entity(['status' => 'validated', 'participatoryBudget' => ['name' => 'x']]));
		$this->expectException(\OCA\Decidiq\Exception\ParticipationWindowClosedException::class);

		$this->service->castAdvisoryVote(proposalId: 'p1', voterId: 'v', value: 'for');
	}//end testVoteClosedWhenRoundObjectHasNoId()

	/**
	 * Allocating a missing round is refused.
	 *
	 * @return void
	 */
	public function testAllocationRefusesMissingRound(): void {
		$this->objects->method('find')->willReturn(null);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('[The participatory budget was not found.]');

		$this->service->calculateAllocation(budgetId: 'b1');
	}//end testAllocationRefusesMissingRound()

	/**
	 * Ties on votes for break on fewer votes against, then the smaller request; other rounds' and
	 * unidentified proposals are handled.
	 *
	 * @return void
	 */
	public function testAllocationBreaksTies(): void {
		$this->objects->method('find')->willReturn($this->entity(['totalAmount' => 0]));
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$this->objects->method('findAll')->willReturn(
			[
				$this->entity(['id' => 'big', 'participatoryBudget' => 'b1', 'status' => 'validated', 'votesFor' => 5, 'votesAgainst' => 1, 'requestedAmount' => 900]),
				$this->entity(['id' => 'contested', 'participatoryBudget' => 'b1', 'status' => 'voting', 'votesFor' => 5, 'votesAgainst' => 3, 'requestedAmount' => 10]),
				$this->entity(['participatoryBudget' => 'b1', 'status' => 'awarded', 'votesFor' => 5, 'votesAgainst' => 1, 'requestedAmount' => 100]),
				$this->entity(['id' => 'elsewhere', 'participatoryBudget' => 'b2', 'status' => 'validated', 'votesFor' => 9]),
				$this->entity(['id' => 'draft', 'participatoryBudget' => 'b1', 'status' => 'submitted', 'votesFor' => 9]),
			]
		);
		$awarded = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$awarded): ObjectEntity {
				$awarded[] = $object['id'];
				return $this->entity($object);
			}
		);

		$result = $this->service->calculateAllocation(budgetId: 'b1');

		$this->assertSame(['', 'big', 'contested'], array_column($result['proposals'], 'proposalId'));
		$this->assertSame([true, true, true], array_column($result['proposals'], 'funded'));
		$this->assertSame(1010.0, $result['allocatedAmount']);
		$this->assertSame(['big', 'contested'], $awarded, 'A proposal without id is not persisted');
	}//end testAllocationBreaksTies()

}//end class
