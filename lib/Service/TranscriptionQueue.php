<?php

/**
 * Decidiq Transcription Queue
 *
 * Owns the asynchronous transcription hand-off: which background job runs a
 * submitted Transcript and what arguments it carries. Extracted from
 * TranscriptionController so the HTTP layer no longer needs to know the job
 * class or the job-list API.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/meeting-transcription/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\BackgroundJob\TranscriptionJob;
use OCA\Decidiq\Kernel\Contracts\TranscriptionQueueInterface;
use OCP\BackgroundJob\IJobList;
use Override;

/**
 * Enqueues the asynchronous transcription background job.
 *
 * @spec openspec/specs/meeting-transcription/spec.md
 *
 * @psalm-api Reached through TranscriptionQueueInterface, so psalm sees no caller of its public methods.
 */
class TranscriptionQueue implements TranscriptionQueueInterface {
	/**
	 * Construct the queue.
	 *
	 * @param IJobList $jobList Background job queue.
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	public function __construct(
		private readonly IJobList $jobList,
	) {
		// All state is injected; nothing to initialise.
	}//end __construct()

	/**
	 * Schedule asynchronous transcription for a Transcript.
	 *
	 * @param string $transcriptId Transcript UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	#[Override]
	public function enqueue(string $transcriptId): void {
		$this->jobList->add(TranscriptionJob::class, ['transcriptId' => $transcriptId]);

	}//end enqueue()
}//end class
