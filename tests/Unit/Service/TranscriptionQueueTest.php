<?php

/**
 * Unit tests for TranscriptionQueue: queueing a transcript for background transcription.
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

use OCA\Decidiq\BackgroundJob\TranscriptionJob;
use OCA\Decidiq\Service\TranscriptionQueue;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TranscriptionQueue.
 */
#[CoversClass(\OCA\Decidiq\Service\TranscriptionQueue::class)]
class TranscriptionQueueTest extends TestCase {

	/**
	 * Enqueueing adds one transcription job for the transcript.
	 *
	 * @return void
	 */
	public function testEnqueueAddsATranscriptionJob(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(TranscriptionJob::class, ['transcriptId' => 't-1']);

		(new TranscriptionQueue(jobList: $jobs))->enqueue('t-1');
	}//end testEnqueueAddsATranscriptionJob()

}//end class
