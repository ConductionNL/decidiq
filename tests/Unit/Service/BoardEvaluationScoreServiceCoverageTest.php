<?php

/**
 * Unit tests for BoardEvaluationScoreService: closeCycle's refusals and
 * failure, and answers the scorer ignores.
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
 * @spec openspec/specs/board-self-evaluation/spec.md#requirement-req-eval-004-per-dimension-and-overall-board-effectiveness-scores
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BoardEvaluationScoreService;
use OCA\Decidiq\Service\ObjectRelationFilter;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A cycle that cannot be closed answers why and changes nothing.
 */
#[CoversClass(\OCA\Decidiq\Service\BoardEvaluationScoreService::class)]
#[UsesClass(RegisterOptions::class)]
#[UsesClass(\OCA\Decidiq\Service\SavedObjectNormaliser::class)]
class BoardEvaluationScoreServiceCoverageTest extends TestCase {

	private ObjectServiceInterface&MockObject $objects;

	private LoggerInterface&MockObject $logger;

	private ContainerInterface&MockObject $container;

	/**
	 * Mocks for the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects   = $this->createMock(type: ObjectServiceInterface::class);
		$this->logger    = $this->createMock(type: LoggerInterface::class);
		$this->container = $this->createMock(type: ContainerInterface::class);
	}//end setUp()

	/**
	 * The service, optionally with a translator.
	 *
	 * @param IL10N|null $l10n The translator
	 *
	 * @return BoardEvaluationScoreService
	 */
	private function service(?IL10N $l10n=null): BoardEvaluationScoreService {
		return new BoardEvaluationScoreService(container: $this->container, logger: $this->logger, objectService: $this->objects, l10n: $l10n);
	}//end service()

	/**
	 * An evaluation entity serialising to the payload.
	 *
	 * @param array<string, mixed> $data The payload
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->getMockBuilder(ObjectEntity::class)->disableOriginalConstructor()->onlyMethods(['jsonSerialize'])->getMock();
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * Without an id nothing is read.
	 *
	 * @return void
	 */
	public function testABlankIdIsRefused(): void {
		$this->objects->expects($this->never())->method('find');

		self::assertSame(
			expected: ['success' => false, 'message' => 'A BoardEvaluation id is required.'],
			actual: $this->service()->closeCycle(evaluationId: '')
		);
	}//end testABlankIdIsRefused()

	/**
	 * An unknown evaluation is not found.
	 *
	 * @return void
	 */
	public function testAnUnknownEvaluationIsNotFound(): void {
		$this->objects->method('find')->willReturn(null);
		$this->objects->expects($this->never())->method('saveObject');

		self::assertSame(
			expected: ['success' => false, 'message' => 'BoardEvaluation eval-9 not found.'],
			actual: $this->service()->closeCycle(evaluationId: 'eval-9')
		);
	}//end testAnUnknownEvaluationIsNotFound()

	/**
	 * Only an open evaluation can be closed; the message is translated when
	 * a translator is present, English otherwise.
	 *
	 * @return void
	 */
	public function testOnlyAnOpenEvaluationCanBeClosed(): void {
		$this->objects->method('find')->willReturn($this->entity(data: ['lifecycle' => 'closed']));
		$this->objects->expects($this->never())->method('findAll');

		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->with('Only an open evaluation can be closed.')->willReturn('Alleen een open evaluatie kan worden gesloten.');

		self::assertSame(
			expected: ['success' => false, 'message' => 'Only an open evaluation can be closed.'],
			actual: $this->service()->closeCycle(evaluationId: 'eval-1')
		);
		self::assertSame(
			expected: ['success' => false, 'message' => 'Alleen een open evaluatie kan worden gesloten.'],
			actual: $this->service(l10n: $l10n)->closeCycle(evaluationId: 'eval-1')
		);
	}//end testOnlyAnOpenEvaluationCanBeClosed()

	/**
	 * A failure while closing is logged and answered, never thrown.
	 *
	 * @return void
	 */
	public function testAFailureWhileClosingIsLoggedAndAnswered(): void {
		$filter = $this->createMock(type: ObjectRelationFilter::class);
		$filter->method('filterFor')->willReturn([]);
		$this->container->method('get')->willReturn($filter);
		$this->objects->method('find')->willReturn($this->entity(data: ['lifecycle' => 'open']));
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$this->objects->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: closing board evaluation cycle failed',
			['evaluationId' => 'eval-1', 'error' => 'db down']
		);

		self::assertSame(
			expected: ['success' => false, 'message' => 'Closing the evaluation failed: db down'],
			actual: $this->service()->closeCycle(evaluationId: 'eval-1')
		);
	}//end testAFailureWhileClosingIsLoggedAndAnswered()

	/**
	 * A draft evaluation is not open either, so it cannot be closed.
	 *
	 * @return void
	 */
	public function testADraftEvaluationCannotBeClosed(): void {
		$this->objects->method('find')->willReturn($this->entity(data: ['lifecycle' => 'draft']));
		$this->objects->expects($this->never())->method('saveObject');

		self::assertSame(
			expected: ['success' => false, 'message' => 'Only an open evaluation can be closed.'],
			actual: $this->service()->closeCycle(evaluationId: 'eval-1')
		);
	}//end testADraftEvaluationCannotBeClosed()

	/**
	 * Closing scores the evaluation's own responses and saves it as closed,
	 * with the respondent count and the score summary on it.
	 *
	 * @return void
	 */
	public function testClosingSavesTheEvaluationClosedWithItsScores(): void {
		$responses = [$this->entity(data: ['answers' => []]), $this->entity(data: ['answers' => []])];
		$filter = $this->createMock(type: ObjectRelationFilter::class);
		$filter->method('filterFor')->willReturn(['relations.0.id' => 'eval-1']);
		$filter->expects($this->once())->method('matching')
			->with($responses, 'board-evaluation', 'eval-1')
			->willReturn($responses);
		$this->container->method('get')->willReturn($filter);
		$this->objects->method('find')->willReturn(
			$this->entity(data: ['id' => 'eval-1', 'lifecycle' => 'open', 'invitedMemberCount' => 5, 'minRespondentThreshold' => 2])
		);
		$this->objects->method('findAll')->willReturn($responses);
		$saved = null;
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntity {
				$saved = $object;
				return $this->entity(data: $object);
			}
		);

		$result = $this->service()->closeCycle(evaluationId: 'eval-1');

		self::assertTrue($result['success']);
		self::assertSame('closed', $saved['lifecycle']);
		self::assertSame(2, $saved['respondedCount']);
		self::assertNotEmpty($saved['closedAt']);
		$summary = json_decode($saved['scoreSummary'], true);
		self::assertSame(2, $summary['respondentCount']);
		self::assertSame(5, $summary['invitedMemberCount']);
		self::assertTrue($summary['thresholdMet']);
	}//end testClosingSavesTheEvaluationClosedWithItsScores()

	/**
	 * Answers that are not a list entry, lack a dimension or a numeric value
	 * are left out of the scores and themes.
	 *
	 * @return void
	 */
	public function testMalformedAnswersAreIgnored(): void {
		$summary = $this->service()->computeScoreSummary(
			responses: [
				[
					'answers' => [
						'not an answer',
						['dimension' => '', 'likertValue' => 1, 'freeText' => 'Vergaderingen duurden langer'],
						['dimension' => 'strategy', 'likertValue' => 'n/a'],
						['dimension' => 'strategy', 'likertValue' => 4, 'freeText' => 'Strategie besprekingen'],
					],
				],
				['answers' => [['dimension' => 'strategy', 'likertValue' => 2]]],
			],
			invitedMemberCount: 3,
			minRespondents: 1
		);

		self::assertSame(expected: ['strategy' => 3.0], actual: $summary['dimensionScores']);
		self::assertSame(expected: 3.0, actual: $summary['overallScore']);
		self::assertSame(
			expected: ['strategy' => [['word' => 'strategie', 'count' => 1], ['word' => 'besprekingen', 'count' => 1]]],
			actual: $summary['themes']
		);
	}//end testMalformedAnswersAreIgnored()

	/**
	 * A response whose answers are missing or not a list counts for nothing,
	 * without a PHP warning.
	 *
	 * @return void
	 */
	public function testAResponseWithoutAnAnswerListCountsForNothing(): void {
		$warnings = [];
		set_error_handler(
			static function (int $errno, string $errstr) use (&$warnings): bool {
				$warnings[] = $errstr;
				return true;
			}
		);
		try {
			$summary = $this->service()->computeScoreSummary(
				responses: [
					['answers' => 'none'],
					['submittedAt' => '2026-12-01'],
					['answers' => [['dimension' => 'chair', 'likertValue' => 5, 'freeText' => 'Voorzitter helder']]],
				],
				invitedMemberCount: 3,
				minRespondents: 1
			);
		} finally {
			restore_error_handler();
		}

		self::assertSame(expected: [], actual: $warnings);
		self::assertSame(expected: ['chair' => 5.0], actual: $summary['dimensionScores']);
		self::assertSame(expected: 5.0, actual: $summary['overallScore']);
	}//end testAResponseWithoutAnAnswerListCountsForNothing()
}//end class
