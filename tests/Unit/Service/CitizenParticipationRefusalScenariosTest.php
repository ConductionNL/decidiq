<?php

/**
 * Scenario proofs for the citizen-participation refusals.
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

use OCA\Decidiq\Exception\ParticipationValidationException;
use OCA\Decidiq\Exception\ParticipationWindowClosedException;
use OCA\Decidiq\Service\AdvisoryVoteService;
use OCA\Decidiq\Service\BudgetVotingService;
use OCA\Decidiq\Service\ParticipationLifecycleService;
use OCA\Decidiq\Service\ReactionIntakeService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The THEN of each refusal: the static message, and nothing written.
 *
 * The services run over the REAL ParticipationLifecycleService, so the window
 * rules (status and deadline) are the shipped ones, not a mock's answer.
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-proposal-submission
 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-proposal-voting
 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-consultation-feedback-submission
 */
class CitizenParticipationRefusalScenariosTest extends TestCase {

	/**
	 * Mock object service shared by both services.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Mock advisory tally writer.
	 *
	 * @var AdvisoryVoteService&MockObject
	 */
	private AdvisoryVoteService&MockObject $advisoryVoteService;

	/**
	 * Set up the shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->advisoryVoteService = $this->createMock(AdvisoryVoteService::class);

	}//end setUp()

	/**
	 * Build the budget service under test.
	 *
	 * @return BudgetVotingService
	 */
	private function budgetService(): BudgetVotingService {
		return new BudgetVotingService(
			lifecycleService: new ParticipationLifecycleService(objectService: $this->objectService),
			advisoryVoteService: $this->advisoryVoteService,
			objectService: $this->objectService,
		);

	}//end budgetService()

	/**
	 * Build the reaction intake service under test.
	 *
	 * @return ReactionIntakeService
	 */
	private function intakeService(): ReactionIntakeService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('test-secret');

		return new ReactionIntakeService(
			logger: $this->createMock(LoggerInterface::class),
			appConfig: $appConfig,
			lifecycleService: new ParticipationLifecycleService(objectService: $this->objectService),
			objectService: $this->objectService,
		);

	}//end intakeService()

	/**
	 * Build an ObjectEntity mock serialising to the given array.
	 *
	 * @param array<string, mixed> $data Payload.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;

	}//end entity()

	/**
	 * An ISO timestamp relative to now.
	 *
	 * @param string $offset A DateTime offset such as '-1 hour'.
	 *
	 * @return string
	 */
	private function at(string $offset): string {
		return (new \DateTimeImmutable($offset))->format(\DateTimeInterface::ATOM);

	}//end at()

	/**
	 * Run a call that must throw, and return the exception.
	 *
	 * @param callable $call The call.
	 *
	 * @return \Throwable
	 */
	private function refusalOf(callable $call): \Throwable {
		try {
			$call();
		} catch (\Throwable $e) {
			return $e;
		}

		self::fail('Expected a refusal, the call succeeded.');

	}//end refusalOf()

	/**
	 * Data: a round that is past its deadline, and one that left the phase.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function closedSubmissionRounds(): array {
		return [
			'deadline passed' => [['status' => 'submission', 'submissionDeadline' => '-1 hour']],
			'status is not submission' => [['status' => 'voting', 'submissionDeadline' => '+1 day']],
		];

	}//end closedSubmissionRounds()

	/**
	 * Submission rejected after deadline: the static message, nothing created.
	 *
	 * @param array<string, mixed> $round The round's status and deadline offset.
	 *
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-proposal-submission
	 */
	#[DataProvider('closedSubmissionRounds')]
	public function testALateProposalIsRefusedAndNothingIsCreated(array $round): void {
		$this->objectService->method('find')->willReturn(
			$this->entity(
				[
					'id' => 'b1',
					'status' => $round['status'],
					'submissionDeadline' => $this->at($round['submissionDeadline']),
					'totalAmount' => 100000,
				]
			)
		);
		$this->objectService->expects($this->never())->method('saveObject');

		$refusal = $this->refusalOf(
			fn () => $this->budgetService()->submitProposal(budgetId: 'b1', title: 'Playground', description: 'Renovate', requested: 2500, submitterId: 'alice')
		);

		self::assertInstanceOf(ParticipationWindowClosedException::class, $refusal);
		self::assertSame('This budget round is not open for proposal submission', $refusal->getMessage());

	}//end testALateProposalIsRefusedAndNothingIsCreated()

	/**
	 * Oversized proposal rejected: the validation error names requestedAmount.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-proposal-submission
	 */
	public function testAnOversizedProposalNamesRequestedAmountAndCreatesNothing(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity(['id' => 'b1', 'status' => 'submission', 'submissionDeadline' => $this->at('+1 day'), 'totalAmount' => 10000])
		);
		$this->objectService->expects($this->never())->method('saveObject');

		$refusal = $this->refusalOf(
			fn () => $this->budgetService()->submitProposal(budgetId: 'b1', title: 'Big', description: 'Too big', requested: 10000.01, submitterId: 'alice')
		);

		self::assertInstanceOf(ParticipationValidationException::class, $refusal);
		self::assertStringContainsString('requestedAmount', $refusal->getMessage());

	}//end testAnOversizedProposalNamesRequestedAmountAndCreatesNothing()

	/**
	 * A proposal of exactly the round total is accepted (the bound is strict).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-proposal-submission
	 */
	public function testAProposalOfExactlyTheTotalIsAccepted(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity(['id' => 'b1', 'status' => 'submission', 'submissionDeadline' => $this->at('+1 day'), 'totalAmount' => 10000])
		);
		$this->objectService->expects($this->once())->method('saveObject')
			->willReturnCallback(fn (...$a) => $this->entity($a[0] ?? []));

		$result = $this->budgetService()->submitProposal(budgetId: 'b1', title: 'All', description: 'Everything', requested: 10000, submitterId: 'alice');

		self::assertSame('submitted', $result['status']);

	}//end testAProposalOfExactlyTheTotalIsAccepted()

	/**
	 * Data: a round that left the voting phase, and one past its deadline.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function closedVotingRounds(): array {
		return [
			'status is not voting' => [['status' => 'closed', 'votingDeadline' => '+1 day']],
			'voting deadline passed' => [['status' => 'voting', 'votingDeadline' => '-1 hour']],
		];

	}//end closedVotingRounds()

	/**
	 * Vote rejected outside voting phase: the static message, tally unchanged.
	 *
	 * @param array<string, mixed> $round The round's status and deadline offset.
	 *
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-budget-proposal-voting
	 */
	#[DataProvider('closedVotingRounds')]
	public function testAVoteOutsideTheVotingPhaseLeavesTheTallyUnchanged(array $round): void {
		$proposal = ['id' => 'p1', 'status' => 'validated', 'participatoryBudget' => 'b1', 'votesFor' => 4];
		$budget = ['id' => 'b1', 'status' => $round['status'], 'votingDeadline' => $this->at($round['votingDeadline'])];
		$this->objectService->method('find')->willReturnCallback(
			fn (int|string $id) => $this->entity(((string)$id === 'p1') ? $proposal : $budget)
		);
		$this->objectService->expects($this->never())->method('saveObject');
		$this->advisoryVoteService->expects($this->never())->method('applyAdvisoryTally');

		$refusal = $this->refusalOf(
			fn () => $this->budgetService()->castAdvisoryVote(proposalId: 'p1', voterId: 'alice', value: 'voor')
		);

		self::assertInstanceOf(ParticipationWindowClosedException::class, $refusal);
		self::assertSame('Voting is closed for this budget round', $refusal->getMessage());

	}//end testAVoteOutsideTheVotingPhaseLeavesTheTallyUnchanged()

	/**
	 * Feedback submission rejected after deadline: the message, nothing created.
	 *
	 * The consultation is still marked open: the deadline alone closes it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-consultation-feedback-submission
	 */
	public function testFeedbackAfterTheDeadlineIsRefusedAndNothingIsCreated(): void {
		$this->objectService->method('find')->willReturn(
			$this->entity(
				[
					'id' => 'c1',
					'status' => 'open',
					'submissionDeadline' => $this->at('-1 hour'),
					'anonymousReactionsAllowed' => true,
					'moderationPolicy' => 'pre-moderation',
				]
			)
		);
		$this->objectService->expects($this->never())->method('saveObject');

		$refusal = $this->refusalOf(
			fn () => $this->intakeService()->submitReaction(consultationId: 'c1', body: 'Late feedback', ncUid: 'alice')
		);

		self::assertInstanceOf(ParticipationWindowClosedException::class, $refusal);
		self::assertSame('This consultation is not open for submissions', $refusal->getMessage());

	}//end testFeedbackAfterTheDeadlineIsRefusedAndNothingIsCreated()
}//end class
