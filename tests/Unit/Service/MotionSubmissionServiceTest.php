<?php

/**
 * Unit tests for MotionSubmissionService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MotionNotifier;
use OCA\Decidiq\Service\MotionSubmissionService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Co-signature requests, co-signers and the budget impact note of a motion.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
 */
class MotionSubmissionServiceTest extends TestCase {

	/**
	 * Objects by id, as the fake object service finds them.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $objects = [];

	/**
	 * The objects saveObject() received, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * The notifier.
	 *
	 * @var MotionNotifier&MockObject
	 */
	private MotionNotifier $notifier;

	/**
	 * The user manager.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager $userManager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Wire a fake object service over $this->objects.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')->willReturnCallback(
			function (int|string $id): ?ObjectEntity {
				if (isset($this->objects[(string)$id]) === false) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid((string)$id);
				$entity->setObject($this->objects[(string)$id]);
				return $entity;
			}
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				$this->saved[] = $object;
				return new ObjectEntity();
			}
		);

		$this->notifier    = $this->createMock(MotionNotifier::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return MotionSubmissionService
	 */
	private function service(): MotionSubmissionService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(MotionNotifier::class)->willReturn($this->notifier);

		return new MotionSubmissionService(
			container: $container,
			logger: $this->logger,
			userManager: $this->userManager,
			objectService: $this->objectService
		);
	}//end service()

	/**
	 * A motion object.
	 *
	 * @param array<string, mixed> $extra Extra fields.
	 *
	 * @return array<string, mixed>
	 */
	private function motion(array $extra=[]): array {
		return array_merge(['decisionType' => 'motion', 'title' => 'Groen dak'], $extra);
	}//end motion()

	/**
	 * A user with a uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	/**
	 * Participants with a Nextcloud uid, or one unique e-mail match, are notified and stored as pending co-signers.
	 *
	 * @return void
	 */
	public function testRequestCoSignatureNotifiesAndStoresPendingSigners(): void {
		$this->objects = [
			'm1' => $this->motion(['pendingCoSignerUids' => ['anna']]),
			'p1' => ['nextcloudUserId' => 'bert'],
			'p2' => ['email' => 'carla@example.org'],
			'p3' => ['email' => 'shared@example.org'],
			'p4' => [],
		];
		$this->userManager->method('getByEmail')->willReturnMap(
			[
				['carla@example.org', [$this->user('carla')]],
				['shared@example.org', [$this->user('x'), $this->user('y')]],
			]
		);

		$notified = [];
		$this->notifier->method('notify')->willReturnCallback(
			function (string $userId, string $motionId, array $message) use (&$notified): void {
				$notified[] = [$userId, $motionId, $message['subject'], $message['parameters']['motionTitle']];
			}
		);

		$this->service()->requestCoSignature('m1', ['p1', 'p2', 'p3', 'p4', 'missing']);

		self::assertSame(
			[
				['bert', 'm1', 'co_sign_request', 'Groen dak'],
				['carla', 'm1', 'co_sign_request', 'Groen dak'],
			],
			$notified
		);
		self::assertCount(1, $this->saved);
		self::assertSame(['anna', 'bert', 'carla'], $this->saved[0]['pendingCoSignerUids']);
		self::assertSame('Groen dak', $this->saved[0]['title']);
	}//end testRequestCoSignatureNotifiesAndStoresPendingSigners()

	/**
	 * Without any reachable participant nothing is saved.
	 *
	 * @return void
	 */
	public function testRequestCoSignatureWithoutSignersSavesNothing(): void {
		$this->objects = ['m1' => $this->motion(), 'p1' => []];
		$this->notifier->expects(self::never())->method('notify');

		$this->service()->requestCoSignature('m1', ['p1']);

		self::assertSame([], $this->saved);
	}//end testRequestCoSignatureWithoutSignersSavesNothing()

	/**
	 * A failing notification is logged and the rest still goes through; the
	 * invited uid is stored as pending before its notification is sent, so it
	 * stays pending.
	 *
	 * @return void
	 */
	public function testRequestCoSignatureLogsAFailedNotificationAndContinues(): void {
		$this->objects = [
			'm1' => $this->motion(),
			'p1' => ['nextcloudUserId' => 'bert'],
			'p2' => ['nextcloudUserId' => 'carla'],
		];
		$this->notifier->method('notify')->willReturnCallback(
			function (string $userId): void {
				if ($userId === 'bert') {
					throw new RuntimeException('down');
				}
			}
		);
		$this->logger->expects(self::once())->method('warning')->with(self::stringContains('participant p1: down'));

		$this->service()->requestCoSignature('m1', ['p1', 'p2']);

		self::assertSame(['bert', 'carla'], $this->saved[0]['pendingCoSignerUids']);
	}//end testRequestCoSignatureLogsAFailedNotificationAndContinues()

	/**
	 * Only a decision of type motion is a motion.
	 *
	 * @return void
	 */
	public function testRequestCoSignatureRefusesWhatIsNotAMotion(): void {
		$this->objects = ['a1' => ['decisionType' => 'amendment']];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Motion not found.');
		$this->service()->requestCoSignature('a1', []);
	}//end testRequestCoSignatureRefusesWhatIsNotAMotion()

	/**
	 * A co-signer is added once.
	 *
	 * @return void
	 */
	public function testAddCoSignerAddsANameOnce(): void {
		$this->objects = ['m1' => $this->motion(['coSigners' => ['Anna']])];

		$this->service()->addCoSigner('m1', 'Bert');
		self::assertSame(['Anna', 'Bert'], $this->saved[0]['coSigners']);

		$this->saved = [];
		$this->service()->addCoSigner('m1', 'Anna');
		self::assertSame([], $this->saved);
	}//end testAddCoSignerAddsANameOnce()

	/**
	 * A missing motion cannot get a co-signer.
	 *
	 * @return void
	 */
	public function testAddCoSignerOnAMissingMotionThrows(): void {
		$this->expectException(RuntimeException::class);
		$this->service()->addCoSigner('nope', 'Anna');
	}//end testAddCoSignerOnAMissingMotionThrows()

	/**
	 * A pending co-signer is someone invited on a motion.
	 *
	 * @return void
	 */
	public function testIsPendingCoSigner(): void {
		$this->objects = [
			'm1' => $this->motion(['pendingCoSignerUids' => ['bert']]),
			'a1' => ['decisionType' => 'amendment', 'pendingCoSignerUids' => ['bert']],
		];
		$service = $this->service();

		self::assertTrue($service->isPendingCoSigner('m1', 'bert'));
		self::assertFalse($service->isPendingCoSigner('m1', 'carla'));
		self::assertFalse($service->isPendingCoSigner('a1', 'bert'));
		self::assertFalse($service->isPendingCoSigner('missing', 'bert'));
	}//end testIsPendingCoSigner()

	/**
	 * The budget impact is one note, appended the first time and replaced after.
	 *
	 * @return void
	 */
	public function testSaveBudgetImpactAppendsThenReplacesTheNote(): void {
		$other         = ['title' => 'Toelichting', 'body' => 'tekst'];
		$this->objects = ['m1' => $this->motion(['notes' => [$other]])];

		$this->service()->saveBudgetImpact('m1', 'Groen', 1250.5, 'Dakbegroeiing');
		$notes = $this->saved[0]['notes'];
		self::assertSame($other, $notes[0]);
		self::assertSame('Budget impact', $notes[1]['title']);
		self::assertSame(
			['budgetLine' => 'Groen', 'amountDelta' => 1250.5, 'rationale' => 'Dakbegroeiing'],
			json_decode($notes[1]['body'], true)
		);

		$this->objects['m1'] = $this->saved[0];
		$this->saved         = [];
		$this->service()->saveBudgetImpact('m1', 'Groen', -10.5, 'Minder');
		$notes = $this->saved[0]['notes'];
		self::assertCount(2, $notes);
		self::assertSame(-10.5, json_decode($notes[1]['body'], true)['amountDelta']);
	}//end testSaveBudgetImpactAppendsThenReplacesTheNote()

	/**
	 * A budget amount JSON cannot encode is refused before anything is saved.
	 *
	 * @return void
	 */
	public function testSaveBudgetImpactRefusesAnUnencodableAmount(): void {
		$this->objects = ['m1' => $this->motion()];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('JSON encoding of budget impact failed');
		try {
			$this->service()->saveBudgetImpact('m1', 'Groen', NAN, 'x');
		} finally {
			self::assertSame([], $this->saved);
		}
	}//end testSaveBudgetImpactRefusesAnUnencodableAmount()
}//end class
