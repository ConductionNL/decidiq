<?php

/**
 * Unit tests for ParticipationLifecycleService.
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
 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ParticipationLifecycleService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for lifecycle transitions, server-side deadline guards, and the legacy
 * enum migration.
 *
 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
 */
class ParticipationLifecycleServiceTest extends TestCase {

	/**
	 * Service under test.
	 *
	 * @var ParticipationLifecycleService
	 */
	private ParticipationLifecycleService $service;

	/**
	 * Mock ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$container = $this->createMock(ContainerInterface::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$container->method('get')->willReturn($this->objectService);

		$this->service = new ParticipationLifecycleService(
			objectService: $this->objectService,
		);

	}//end setUp()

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
	 * Legacy 'summarised' status normalises to 'results-published'.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
	 */
	public function testLegacyEnumMigration(): void {
		self::assertSame('results-published', $this->service->normaliseConsultationStatus('summarised'));
		self::assertSame('open', $this->service->normaliseConsultationStatus('open'));
		self::assertSame('results-published', $this->service->normaliseConsultationStatus('results-published'));

	}//end testLegacyEnumMigration()

	/**
	 * draft -> open is a legal consultation transition.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
	 */
	public function testConsultationDraftToOpen(): void {
		$future = (new \DateTimeImmutable('+7 days'))->format(\DateTimeInterface::ATOM);
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'c1', 'status' => 'draft', 'submissionDeadline' => $future]));
		$this->objectService->expects($this->once())->method('saveObject')->willReturn($this->entity(['id' => 'c1', 'status' => 'open']));

		$result = $this->service->transitionConsultation(consultationId: 'c1', newStatus: 'open');
		self::assertSame('open', $result['status']);

	}//end testConsultationDraftToOpen()

	/**
	 * Illegal consultation transition (draft -> closed) is rejected.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
	 */
	public function testConsultationIllegalTransitionRejected(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'c1', 'status' => 'draft']));
		$this->expectException(\InvalidArgumentException::class);
		$this->service->transitionConsultation(consultationId: 'c1', newStatus: 'closed');

	}//end testConsultationIllegalTransitionRejected()

	/**
	 * Opening with a past deadline is rejected.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
	 */
	public function testConsultationOpenWithPastDeadlineRejected(): void {
		$past = (new \DateTimeImmutable('-1 day'))->format(\DateTimeInterface::ATOM);
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'c1', 'status' => 'draft', 'submissionDeadline' => $past]));
		$this->expectException(\InvalidArgumentException::class);
		$this->service->transitionConsultation(consultationId: 'c1', newStatus: 'open');

	}//end testConsultationOpenWithPastDeadlineRejected()

	/**
	 * Closed legacy 'summarised' value still transitions to results-published.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
	 */
	public function testClosedToResultsPublished(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'c1', 'status' => 'closed']));
		$this->objectService->expects($this->once())->method('saveObject')->willReturn($this->entity(['id' => 'c1', 'status' => 'results-published']));

		$result = $this->service->transitionConsultation(consultationId: 'c1', newStatus: 'results-published');
		self::assertSame('results-published', $result['status']);

	}//end testClosedToResultsPublished()

	/**
	 * Submissions accepted only while open AND before the deadline (deadline
	 * enforced independently of the stored status).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
	 */
	public function testConsultationAcceptsSubmissionsDeadlineOverStatus(): void {
		$future = (new \DateTimeImmutable('+1 day'))->format(\DateTimeInterface::ATOM);
		$past = (new \DateTimeImmutable('-1 hour'))->format(\DateTimeInterface::ATOM);

		self::assertTrue($this->service->consultationAcceptsSubmissions(['status' => 'open', 'submissionDeadline' => $future]));
		// Stored status still 'open' but deadline passed -> closed window.
		self::assertFalse($this->service->consultationAcceptsSubmissions(['status' => 'open', 'submissionDeadline' => $past]));
		self::assertFalse($this->service->consultationAcceptsSubmissions(['status' => 'closed', 'submissionDeadline' => $future]));

	}//end testConsultationAcceptsSubmissionsDeadlineOverStatus()

	/**
	 * Budget round draft -> submission is legal; voting deadline guard works.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-citizen-participation/specs/citizen-participation/spec.md
	 */
	public function testBudgetTransitionAndVoteWindow(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'b1', 'status' => 'draft']));
		$this->objectService->expects($this->once())->method('saveObject')->willReturn($this->entity(['id' => 'b1', 'status' => 'submission']));
		$result = $this->service->transitionBudgetRound(budgetId: 'b1', newStatus: 'submission');
		self::assertSame('submission', $result['status']);

		$future = (new \DateTimeImmutable('+1 day'))->format(\DateTimeInterface::ATOM);
		$past = (new \DateTimeImmutable('-1 day'))->format(\DateTimeInterface::ATOM);
		self::assertTrue($this->service->budgetAcceptsVotes(['status' => 'voting', 'votingDeadline' => $future]));
		self::assertFalse($this->service->budgetAcceptsVotes(['status' => 'voting', 'votingDeadline' => $past]));
		self::assertFalse($this->service->budgetAcceptsVotes(['status' => 'submission', 'votingDeadline' => $future]));

	}//end testBudgetTransitionAndVoteWindow()

	/**
	 * An unknown consultation or budget round is refused with a translated message.
	 *
	 * @return void
	 */
	public function testUnknownObjectsAreRefused(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->objectService->expects($this->never())->method('saveObject');
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:' . $text);
		$service = new ParticipationLifecycleService(objectService: $this->objectService, l10n: $l10n);

		$messages = [];
		foreach ([fn () => $service->transitionConsultation('c-none', 'open'), fn () => $service->transitionBudgetRound('b-none', 'submission')] as $call) {
			try {
				$call();
				self::fail('Expected a refusal');
			} catch (\RuntimeException $e) {
				$messages[] = $e->getMessage();
			}
		}

		self::assertSame(['NL:The consultation was not found.', 'NL:The participatory budget was not found.'], $messages);
	}//end testUnknownObjectsAreRefused()

	/**
	 * A stored status outside the lifecycle is refused as unknown.
	 *
	 * @return void
	 */
	public function testAnUnknownStoredStatusIsRefused(): void {
		$this->objectService->method('find')->willReturn($this->entity(['id' => 'b1', 'status' => 'archived']));
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("Unknown budget round status 'archived'");
		$this->service->transitionBudgetRound(budgetId: 'b1', newStatus: 'submission');
	}//end testAnUnknownStoredStatusIsRefused()

	/**
	 * No deadline keeps the window open; an unreadable one closes it.
	 *
	 * @return void
	 */
	public function testDeadlineAbsentOrUnreadable(): void {
		self::assertTrue($this->service->budgetAcceptsProposals(['status' => 'submission']));
		self::assertTrue($this->service->budgetAcceptsProposals(['status' => 'submission', 'submissionDeadline' => '']));
		self::assertFalse($this->service->budgetAcceptsProposals(['status' => 'submission', 'submissionDeadline' => 'not a date #']));
	}//end testDeadlineAbsentOrUnreadable()

}//end class
