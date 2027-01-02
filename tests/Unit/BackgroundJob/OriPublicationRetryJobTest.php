<?php

/**
 * Tests for the ORI retry job.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */

// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\BackgroundJob;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use OCA\Decidiq\BackgroundJob\OriPublicationRetryJob;
use OCA\Decidiq\Service\OriPublicationRetryPolicy;
use OCA\Decidiq\Service\OriPublicationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The retry job publishes a round once its wait is over, queues a longer wait after a network
 * error, and gives up on anything else.
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */
#[CoversClass(OriPublicationRetryJob::class)]
#[UsesClass(OriPublicationRetryPolicy::class)]
class OriPublicationRetryJobTest extends TestCase {

	private const NOW = 1_800_000_000;

	/**
	 * The publication service.
	 *
	 * @var OriPublicationService&MockObject
	 */
	private OriPublicationService&MockObject $service;

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobList;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(OriPublicationService::class);
		$this->jobList = $this->createMock(IJobList::class);
	}//end setUp()

	/**
	 * Run the job with an argument.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return void
	 */
	private function runJob(mixed $argument): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$job = new OriPublicationRetryJob(time: $time, service: $this->service, jobList: $this->jobList, logger: $this->createMock(LoggerInterface::class));
		$method = new \ReflectionMethod($job, 'run');
		$method->invoke($job, $argument);
	}//end runJob()

	/**
	 * A retry whose wait is not over does nothing and stays queued.
	 *
	 * @return void
	 */
	public function testARetryThatMustStillWaitIsLeftAlone(): void {
		$this->service->expects(self::never())->method('republish');
		$this->jobList->expects(self::never())->method('remove');
		$this->jobList->expects(self::never())->method('add');

		$this->runJob(['votingRoundId' => 'r-1', 'retry' => 1, 'notBefore' => (self::NOW + 30)]);
	}//end testARetryThatMustStillWaitIsLeftAlone()

	/**
	 * A retry that succeeds publishes the round once and leaves the queue.
	 *
	 * @return void
	 */
	public function testASuccessfulRetryPublishesAndLeavesTheQueue(): void {
		$this->service->expects(self::once())->method('republish')->with('r-1');
		$this->jobList->expects(self::once())->method('remove');
		$this->jobList->expects(self::never())->method('add');

		$this->runJob(['votingRoundId' => 'r-1', 'retry' => 2, 'notBefore' => (self::NOW - 1)]);
	}//end testASuccessfulRetryPublishesAndLeavesTheQueue()

	/**
	 * A network error queues the next retry with twice the wait.
	 *
	 * @return void
	 */
	public function testANetworkErrorQueuesTheNextRetryWithALongerWait(): void {
		$this->service->method('republish')->willThrowException(new ConnectException('no route', new Request('POST', 'https://ori.example.org')));
		$this->jobList->expects(self::once())->method('remove');
		$queued = [];
		$this->jobList->expects(self::once())->method('add')->willReturnCallback(
			function (string $job, mixed $argument) use (&$queued): void {
				$queued = ['job' => $job, 'argument' => $argument];
			}
		);

		$this->runJob(['votingRoundId' => 'r-1', 'retry' => 1, 'notBefore' => 0]);

		self::assertSame(OriPublicationRetryJob::class, $queued['job']);
		self::assertSame(
			['votingRoundId' => 'r-1', 'retry' => 2, 'notBefore' => (self::NOW + 120)],
			$queued['argument']
		);
	}//end testANetworkErrorQueuesTheNextRetryWithALongerWait()

	/**
	 * After the last retry, and for an error that a retry cannot fix, nothing is queued.
	 *
	 * @return void
	 */
	public function testTheJobGivesUpAfterTheLastRetryAndOnAnUnretriableError(): void {
		$calls = 0;
		$this->service->method('republish')->willReturnCallback(
			function () use (&$calls): void {
				$calls++;
				throw ($calls === 1 ? new ConnectException('no route', new Request('POST', 'https://ori.example.org')) : new RuntimeException('bad payload'));
			}
		);
		$this->jobList->expects(self::never())->method('add');

		$this->runJob(['votingRoundId' => 'r-1', 'retry' => OriPublicationRetryPolicy::MAX_RETRIES, 'notBefore' => 0]);
		$this->runJob(['votingRoundId' => 'r-1', 'retry' => 1, 'notBefore' => 0]);

		self::assertSame(2, $calls);
	}//end testTheJobGivesUpAfterTheLastRetryAndOnAnUnretriableError()

	/**
	 * An argument that names no round is dropped from the queue.
	 *
	 * @return void
	 */
	public function testAnArgumentWithoutARoundIsDropped(): void {
		$this->service->expects(self::never())->method('republish');
		$this->jobList->expects(self::exactly(2))->method('remove');

		$this->runJob(['retry' => 1]);
		$this->runJob('broken');
	}//end testAnArgumentWithoutARoundIsDropped()
}//end class
