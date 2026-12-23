<?php

/**
 * Unit tests for ReactionIntakeService: missing consultations and
 * reactions, imports without a time or secret, and the fail-soft
 * submission count.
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
 * @spec openspec/specs/citizen-participation/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ParticipationLifecycleService;
use OCA\Decidiq\Service\ReactionIntakeService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Missing objects are refused; counting a reaction never breaks moderation.
 *
 * @covers \OCA\Decidiq\Service\ReactionIntakeService
 *
 * @uses \OCA\Decidiq\Service\SavedObjectNormaliser
 */
#[UsesClass(RegisterOptions::class)]
class ReactionIntakeServiceCoverageTest extends TestCase {

	private ObjectServiceInterface&MockObject $objects;

	private IAppConfig&MockObject $appConfig;

	private LoggerInterface&MockObject $logger;

	private ParticipationLifecycleService&MockObject $lifecycle;

	private ReactionIntakeService $service;

	/**
	 * The service over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects   = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);
		$this->lifecycle = $this->createMock(originalClassName: ParticipationLifecycleService::class);

		$this->service = new ReactionIntakeService(
			logger: $this->logger,
			appConfig: $this->appConfig,
			lifecycleService: $this->lifecycle,
			objectService: $this->objects,
		);
	}//end setUp()

	/**
	 * An entity serialising to the payload.
	 *
	 * @param array<string, mixed> $data The payload
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A reaction to an unknown consultation is refused before any window check.
	 *
	 * @return void
	 */
	public function testAReactionToAnUnknownConsultationIsRefused(): void {
		$this->objects->method('find')->willReturn(null);
		$this->lifecycle->expects($this->never())->method('assertConsultationAcceptsSubmissions');
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('The consultation was not found.');
		$this->service->submitReaction(consultationId: 'c-9', body: 'Mijn reactie', ncUid: 'jan');
	}//end testAReactionToAnUnknownConsultationIsRefused()

	/**
	 * Approving or rejecting an unknown reaction is refused.
	 *
	 * @return void
	 */
	public function testModeratingAnUnknownReactionIsRefused(): void {
		$this->objects->method('find')->willReturn(null);
		$this->objects->expects($this->never())->method('saveObject');

		foreach ([fn () => $this->service->approveReaction(reactionId: 'r-9'), fn () => $this->service->rejectReaction(reactionId: 'r-9', reason: 'Spam')] as $call) {
			try {
				$call();
				self::fail(message: 'Expected a refusal');
			} catch (\RuntimeException $e) {
				self::assertSame(expected: 'The reaction was not found.', actual: $e->getMessage());
			}
		}
	}//end testModeratingAnUnknownReactionIsRefused()

	/**
	 * An anonymous import without a time is dated now, and the first
	 * pseudonym creates and stores the secret.
	 *
	 * @return void
	 */
	public function testAnImportWithoutTimeOrSecretIsDatedNowAndSeedsTheSecret(): void {
		$this->objects->method('find')->willReturnCallback(
			fn (int|string $id, ObjectFindOptions $options): ?ObjectEntity => $options->schema === 'public-consultation' ? $this->entity(data: ['id' => 'c-1']) : null
		);
		$this->appConfig->method('getValueString')->willReturn('');
		$stored = null;
		$this->appConfig->expects($this->once())->method('setValueString')->with(
			'decidiq',
			'participation_pseudonym_secret',
			$this->callback(
				static function (string $secret) use (&$stored): bool {
					$stored = $secret;
					return strlen($secret) === 64;
				}
			)
		)->willReturn(true);
		$this->objects->method('saveObject')->willReturnCallback(fn (array $object): ObjectEntity => $this->entity(data: $object));

		$before   = time();
		$reaction = $this->service->importReaction(consultationId: 'c-1', body: 'Goed plan', origin: ['sourceKey' => 'forms:1:2', 'submitter' => null, 'submittedAt' => 0]);

		self::assertGreaterThanOrEqual(expected: $before, actual: strtotime($reaction['submittedAt']));
		self::assertSame(
			expected: 'anon-' . hash_hmac('sha256', 'c-1:import:forms:1:2', (string)$stored),
			actual: $reaction['submitterId']
		);
	}//end testAnImportWithoutTimeOrSecretIsDatedNowAndSeedsTheSecret()

	/**
	 * An approved reaction without a consultation relation counts nowhere.
	 *
	 * @return void
	 */
	public function testAnApprovedReactionWithoutConsultationCountsNowhere(): void {
		$this->logger->expects($this->never())->method('warning');
		$this->objects->expects($this->once())->method('find')->willReturn(
			$this->entity(data: ['id' => 'r-1', 'relations' => ['junk', ['schema' => 'meeting', 'id' => 'm-1']]])
		);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(fn (array $object): ObjectEntity => $this->entity(data: $object));

		self::assertSame(expected: 'approved', actual: $this->service->approveReaction(reactionId: 'r-1')['moderationStatus']);
	}//end testAnApprovedReactionWithoutConsultationCountsNowhere()

	/**
	 * A consultation that is gone is not counted.
	 *
	 * @return void
	 */
	public function testAGoneConsultationIsNotCounted(): void {
		$this->logger->expects($this->never())->method('warning');
		$this->objects->method('find')->willReturnCallback(
			fn (int|string $id): ?ObjectEntity => $id === 'r-1' ? $this->entity(data: ['id' => 'r-1', 'relations' => [['schema' => 'public-consultation', 'id' => 'c-1']]]) : null
		);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(fn (array $object): ObjectEntity => $this->entity(data: $object));

		self::assertSame(expected: 'approved', actual: $this->service->approveReaction(reactionId: 'r-1', reason: '')['moderationStatus']);
	}//end testAGoneConsultationIsNotCounted()

	/**
	 * A count that cannot be saved is logged; the approval still stands.
	 *
	 * @return void
	 */
	public function testAFailingCountIsLoggedAndTheApprovalStands(): void {
		$this->objects->method('find')->willReturnCallback(
			fn (int|string $id): ObjectEntity => $id === 'r-1'
				? $this->entity(data: ['id' => 'r-1', 'relations' => [['schema' => 'public-consultation', 'id' => 'c-1']]])
				: $this->entity(data: ['id' => 'c-1'])
		);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				if (isset($object['submissionCount']) === true) {
					self::assertSame(expected: 1, actual: $object['submissionCount']);
					throw new \RuntimeException('locked');
				}

				return $this->entity(data: $object);
			}
		);
		$this->logger->expects($this->once())->method('warning')->with('ReactionIntakeService: could not increment consultation submissionCount: locked');

		self::assertSame(expected: 'approved', actual: $this->service->approveReaction(reactionId: 'r-1')['moderationStatus']);
	}//end testAFailingCountIsLoggedAndTheApprovalStands()
}//end class
