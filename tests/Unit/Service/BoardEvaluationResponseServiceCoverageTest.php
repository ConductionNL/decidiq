<?php

/**
 * BoardEvaluationResponseService refusals and failures: missing input, an
 * unknown, closed or uninvited evaluation, a failing write, translated
 * messages, and the non-responder list.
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
 * @spec openspec/specs/board-self-evaluation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BoardEvaluationResponseService;
use OCA\Decidiq\Service\ParticipantUuidLookup;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Decidiq\Service\BoardEvaluationResponseService::class)]
#[UsesClass(RegisterOptions::class)]
#[UsesClass(\OCA\Decidiq\Service\SavedObjectNormaliser::class)]
final class BoardEvaluationResponseServiceCoverageTest extends TestCase {

	/**
	 * Mock OpenRegister ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service.
	 *
	 * @param IL10N|null $l10n Translator.
	 *
	 * @return BoardEvaluationResponseService
	 */
	private function service(?IL10N $l10n = null): BoardEvaluationResponseService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('secret');

		return new BoardEvaluationResponseService(
			$appConfig,
			$this->logger,
			$this->createMock(ParticipantUuidLookup::class),
			objectService: $this->objectService,
			l10n: $l10n,
		);
	}//end service()

	/**
	 * An entity serialising to the data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->getMockBuilder(ObjectEntity::class)->disableOriginalConstructor()->onlyMethods(['jsonSerialize'])->getMock();
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * Missing ids or answers are refused before anything is read.
	 *
	 * @return void
	 */
	public function testMissingInputIsRefused(): void {
		$this->objectService->expects($this->never())->method('find');
		$service = $this->service();

		$this->assertSame(
			['success' => false, 'message' => 'An evaluation id and participant id are required.'],
			$service->submitResponse('', 'p-1', [['likertValue' => 3]])
		);
		$this->assertSame(
			['success' => false, 'message' => 'An evaluation id and participant id are required.'],
			$service->submitResponse('eval-1', '', [['likertValue' => 3]])
		);
		$this->assertSame(
			['success' => false, 'message' => 'At least one answer is required.'],
			$service->submitResponse('eval-1', 'p-1', [])
		);
	}//end testMissingInputIsRefused()

	/**
	 * With a translator the refusal is translated.
	 *
	 * @return void
	 */
	public function testRefusalsAreTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:' . $text);

		$this->assertSame('NL:At least one answer is required.', $this->service($l10n)->submitResponse('eval-1', 'p-1', [])['message']);
	}//end testRefusalsAreTranslated()

	/**
	 * An unknown evaluation is reported and nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnknownEvaluationIsReported(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->assertSame(
			['success' => false, 'message' => 'BoardEvaluation eval-1 not found.'],
			$this->service()->submitResponse('eval-1', 'p-1', [['likertValue' => 3]])
		);
	}//end testAnUnknownEvaluationIsReported()

	/**
	 * A closed evaluation, or one the participant is not invited to, refuses the response.
	 *
	 * @return void
	 */
	public function testClosedOrUninvitedIsRefused(): void {
		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$this->entity(['lifecycle' => 'closed', 'invitedParticipantIds' => ['p-1']]),
			$this->entity(['lifecycle' => 'open', 'invitedParticipantIds' => ['p-2']]),
			$this->entity(['invitedParticipantIds' => ['p-1']])
		);
		$this->objectService->expects($this->never())->method('saveObject');
		$service = $this->service();

		$this->assertSame('This evaluation is not open for responses.', $service->submitResponse('eval-1', 'p-1', [['likertValue' => 3]])['message']);
		$this->assertSame('This participant is not invited to this evaluation cycle.', $service->submitResponse('eval-1', 'p-1', [['likertValue' => 3]])['message']);
		$this->assertSame('This evaluation is not open for responses.', $service->submitResponse('eval-1', 'p-1', [['likertValue' => 3]])['message']);
	}//end testClosedOrUninvitedIsRefused()

	/**
	 * A failing write is logged and reported, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingWriteIsReported(): void {
		$this->objectService->method('find')->willReturn($this->entity(['lifecycle' => 'open', 'invitedParticipantIds' => ['p-1']]));
		$this->objectService->method('saveObject')->willThrowException(new RuntimeException('validation failed'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: submitting board evaluation response failed',
			['evaluationId' => 'eval-1', 'error' => 'validation failed']
		);

		$this->assertSame(
			['success' => false, 'message' => 'Submitting the response failed: validation failed'],
			$this->service()->submitResponse('eval-1', 'p-1', [['likertValue' => 3]])
		);
	}//end testAFailingWriteIsReported()

	/**
	 * An accepted response is saved under the opaque token only, as an
	 * evaluation-response linked to its evaluation; the participant id is
	 * never written on it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/board-self-evaluation/spec.md#requirement-req-eval-003-responses-are-anonymous-and-untraceable-to-the-member
	 */
	public function testAnAcceptedResponseIsSavedUnderItsTokenOnly(): void {
		$this->objectService->method('find')->willReturn($this->entity(['lifecycle' => 'open', 'invitedParticipantIds' => ['p-1']]));
		$this->objectService->expects($this->atLeastOnce())->method('setSchema')->with('evaluation-response');
		$saves = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saves) {
				$saves[] = ['object' => $object];
				return $this->entity($object);
			}
		);

		$result = $this->service()->submitResponse('eval-1', 'p-1', [['questionId' => 'q1', 'dimension' => 'd1', 'likertValue' => 4]]);

		$token = hash_hmac('sha256', 'p-1:eval-1', 'secret');
		$this->assertTrue($result['success']);
		$response = $saves[0]['object'];
		$this->assertSame($token, $response['responseToken']);
		$this->assertSame(['slug' => $token], $response['@self']);
		$this->assertSame([['register' => 'decidiq', 'schema' => 'board-evaluation', 'id' => 'eval-1']], $response['relations']);
		$this->assertStringNotContainsString('p-1', (string)json_encode($response));
		$this->assertSame($token, $result['response']['responseToken']);
	}//end testAnAcceptedResponseIsSavedUnderItsTokenOnly()

	/**
	 * Non-responders are the invited who have not responded, re-indexed.
	 *
	 * @return void
	 */
	public function testNonResponders(): void {
		$service = $this->service();

		$this->assertSame(['p-2', 'p-4'], $service->nonResponders(['invitedParticipantIds' => ['p-1', 'p-2', 'p-3', 'p-4'], 'respondedParticipantIds' => ['p-3', 'p-1']]));
		$this->assertSame(['p-1'], $service->nonResponders(['invitedParticipantIds' => ['p-1']]));
		$this->assertSame([], $service->nonResponders([]));
	}//end testNonResponders()
}//end class
