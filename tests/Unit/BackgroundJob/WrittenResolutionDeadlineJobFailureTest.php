<?php

/**
 * Unit tests for the failure handling of WrittenResolutionDeadlineJob.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-004-the-round-closes-as-soon-as-its-outcome-is-known-and-at-the-latest-at-its-deadline
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\BackgroundJob;

use OCA\Decidiq\BackgroundJob\WrittenResolutionDeadlineJob;
use OCA\Decidiq\Kernel\Contracts\WrittenRoundCloserInterface;
use OCA\Decidiq\Kernel\Contracts\WrittenRoundStoreInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * An unreadable store stops the run; one failing round does not stop the others.
 *
 *
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-004-the-round-closes-as-soon-as-its-outcome-is-known-and-at-the-latest-at-its-deadline
 */
#[CoversClass(\OCA\Decidiq\BackgroundJob\WrittenResolutionDeadlineJob::class)]
class WrittenResolutionDeadlineJobFailureTest extends TestCase {

	/**
	 * The round store.
	 *
	 * @var WrittenRoundStoreInterface&MockObject
	 */
	private WrittenRoundStoreInterface&MockObject $store;

	/**
	 * The round closer.
	 *
	 * @var WrittenRoundCloserInterface&MockObject
	 */
	private WrittenRoundCloserInterface&MockObject $closer;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store  = $this->createMock(WrittenRoundStoreInterface::class);
		$this->closer = $this->createMock(WrittenRoundCloserInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Run the job once at a fixed time.
	 *
	 * @return void
	 */
	private function runJob(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1773417600);
		$job = new WrittenResolutionDeadlineJob(time: $time, store: $this->store, closer: $this->closer, logger: $this->logger);

		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end runJob()

	/**
	 * An unreadable store is logged and nothing is closed.
	 *
	 * @return void
	 */
	public function testUnreadableStoreStopsTheRun(): void {
		$this->store->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$this->closer->expects(self::never())->method('closeAtDeadline');
		$this->logger->expects(self::once())->method('error')
			->with('Decidiq: written rounds could not be read for the deadline close', ['exception' => 'db down']);
		$this->logger->expects(self::never())->method('info');

		$this->runJob();
	}//end testUnreadableStoreStopsTheRun()

	/**
	 * A round that fails to close is logged; the next round is still closed and counted.
	 *
	 * @return void
	 */
	public function testAFailingRoundDoesNotStopTheOthers(): void {
		$this->store->method('findAll')->willReturn([['id' => 'r-bad'], ['id' => 'r-ok'], ['id' => 'r-open']]);
		$this->closer->expects(self::exactly(3))->method('closeAtDeadline')->willReturnCallback(
			static function (array $round, \DateTimeImmutable $now): bool {
				if ($round['id'] === 'r-bad') {
					throw new \RuntimeException('tally failed');
				}

				return $round['id'] === 'r-ok' && $now->getTimestamp() === 1773417600;
			}
		);
		$this->logger->expects(self::once())->method('error')
			->with('Decidiq: a written round could not be closed at its deadline', ['votingRoundId' => 'r-bad', 'exception' => 'tally failed']);
		$this->logger->expects(self::once())->method('info')
			->with('Decidiq: written rounds closed at their deadline', ['closed' => 1]);

		$this->runJob();
	}//end testAFailingRoundDoesNotStopTheOthers()

}//end class
