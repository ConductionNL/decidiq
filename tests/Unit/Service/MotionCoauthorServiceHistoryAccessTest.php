<?php

/**
 * Unit tests for MotionCoauthorService::getHistory() access control.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\MotionCoauthorService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Read access to a motion's version history is privileged.
 *
 * `getHistory()` shipped without the `checkMotionAccess()` call its three
 * siblings (`addCoauthor`, `removeCoauthor`, `updateMotionText`) all make, so
 * `GET /api/motions/{id}/history` — `@NoAdminRequired` — served any
 * authenticated user the full revision list of any motion by UUID
 * (OWASP A01:2021, Broken Access Control).
 *
 * ⚠️ These tests exercise the SERVICE, deliberately. The controller test suite
 * mocks MotionCoauthorService away, so a controller-level test can only prove
 * that a thrown exception maps to 403 — it cannot prove anything throws. The
 * guard lives here, so the test that proves it lives here too.
 *
 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
 */
class MotionCoauthorServiceHistoryAccessTest extends TestCase {

	/**
	 * The revision list under test — the payload that must not leak.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const HISTORY = [
		['version' => 2, 'author' => 'raadslid', 'changeSummary' => 'Herformulering dictum'],
		['version' => 1, 'author' => 'raadslid', 'changeSummary' => 'Eerste versie'],
	];

	/**
	 * Service under test.
	 *
	 * @var MotionCoauthorService
	 */
	private MotionCoauthorService $service;

	/**
	 * Mock ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->service = new MotionCoauthorService(
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->objectService,
		);

	}//end setUp()

	/**
	 * Seed one motion, plus the participant lookup checkMotionAccess performs
	 * when the caller is not the owner.
	 *
	 * @param string $owner Motion owner NC uid (@self.owner)
	 * @param array<int, string> $coAuthors Participant UUIDs listed as co-authors
	 * @param string|null $participantUuid Participant UUID the caller resolves to
	 *
	 * @return void
	 */
	private function seedMotion(string $owner, array $coAuthors = [], ?string $participantUuid = null): void {
		$motion = $this->createMock(ObjectEntityInterface::class);
		$motion->method('jsonSerialize')->willReturn(
			[
				'id' => 'motion-1',
				'decisionType' => 'motion',
				'coAuthors' => $coAuthors,
				'versionHistory' => self::HISTORY,
				'@self' => ['owner' => $owner],
			]
		);
		$this->objectService->method('find')->willReturn($motion);

		$participants = [];
		if ($participantUuid !== null) {
			$participant = $this->createMock(ObjectEntityInterface::class);
			$participant->method('jsonSerialize')->willReturn(['uuid' => $participantUuid]);
			$participants = [$participant];
		}

		$this->objectService->method('findAll')->willReturn($participants);

	}//end seedMotion()

	/**
	 * A missing motion and a motion the caller may not touch get the same refusal,
	 * on every co-author operation, so a caller cannot tell which motions exist.
	 * An unchecked (admin) call still learns the motion is missing.
	 *
	 * @return void
	 */
	public function testAMissingMotionIsRefusedLikeAForbiddenOne(): void {
		$this->seedMotion(owner: 'raadslid');
		$service = $this->service;
		$missing = $this->createMock(ObjectServiceInterface::class);
		$missing->method('find')->willReturn(null);
		$missingService = new MotionCoauthorService(logger: $this->createMock(LoggerInterface::class), objectService: $missing);

		$calls = [
			'history' => static fn (MotionCoauthorService $s, ?string $uid): mixed => $s->getHistory(motionId: 'motion-1', callerUid: $uid),
			'add' => static fn (MotionCoauthorService $s, ?string $uid): mixed => $s->addCoauthor(motionId: 'motion-1', personId: 'p-1', callerUid: $uid),
			'remove' => static fn (MotionCoauthorService $s, ?string $uid): mixed => $s->removeCoauthor(motionId: 'motion-1', personId: 'p-1', callerUid: $uid),
		];
		foreach ($calls as $name => $call) {
			$answers = [];
			foreach ([$service, $missingService] as $subject) {
				try {
					$call($subject, 'buitenstaander');
					$answers[] = 'allowed';
				} catch (\Throwable $e) {
					$answers[] = get_class($e) . ': ' . $e->getMessage();
				}
			}

			$this->assertSame($answers[0], $answers[1], $name);
			$this->assertStringStartsWith(InvalidArgumentException::class, $answers[0], $name);
		}

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('not found');
		$missingService->getHistory(motionId: 'motion-1', callerUid: null);

	}//end testAMissingMotionIsRefusedLikeAForbiddenOne()

	/**
	 * THE REGRESSION TEST. An authenticated user who is neither the proposer
	 * nor a co-author must not be able to read the history.
	 *
	 * Before the guard was added this call returned self::HISTORY.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	public function testHistoryIsRefusedToAStranger(): void {
		$this->seedMotion(owner: 'raadslid');

		$this->expectException(InvalidArgumentException::class);

		$this->service->getHistory(motionId: 'motion-1', callerUid: 'buitenstaander');

	}//end testHistoryIsRefusedToAStranger()

	/**
	 * A motion that records no owner is not open to a stranger.
	 *
	 * @return void
	 */
	public function testHistoryOfAnOwnerlessMotionIsRefusedToAStranger(): void {
		$this->seedMotion(owner: '');

		$this->expectException(InvalidArgumentException::class);

		$this->service->getHistory(motionId: 'motion-1', callerUid: 'buitenstaander');

	}//end testHistoryOfAnOwnerlessMotionIsRefusedToAStranger()

	/**
	 * The proposer reads their own motion's history.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	public function testHistoryIsReturnedToTheProposer(): void {
		$this->seedMotion(owner: 'raadslid');

		self::assertSame(
			self::HISTORY,
			$this->service->getHistory(motionId: 'motion-1', callerUid: 'raadslid')
		);

	}//end testHistoryIsReturnedToTheProposer()

	/**
	 * A listed co-author reads the history too — the guard scopes by
	 * authorship, it does not simply lock the object to its creator.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	public function testHistoryIsReturnedToACoAuthor(): void {
		$this->seedMotion(
			owner: 'raadslid',
			coAuthors: ['participant-9'],
			participantUuid: 'participant-9'
		);

		self::assertSame(
			self::HISTORY,
			$this->service->getHistory(motionId: 'motion-1', callerUid: 'medeindiener')
		);

	}//end testHistoryIsReturnedToACoAuthor()

	/**
	 * A null caller uid is the documented admin/background-job bypass, and is
	 * the shape the controller hands in for an instance admin. It must keep
	 * working, or the guard would lock admins out of their own instance.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
	 */
	public function testHistoryWithNullCallerUidSkipsTheCheck(): void {
		$this->seedMotion(owner: 'raadslid');

		self::assertSame(
			self::HISTORY,
			$this->service->getHistory(motionId: 'motion-1', callerUid: null)
		);

	}//end testHistoryWithNullCallerUidSkipsTheCheck()

}//end class
