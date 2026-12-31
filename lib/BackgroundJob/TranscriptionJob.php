<?php

/**
 * Decidiq Transcription Background Job
 *
 * Asynchronous job that runs a queued meeting transcription through the
 * Nextcloud SpeechToText provider abstraction via TranscriptionService.
 *
 * @category BackgroundJob
 * @package  OCA\Decidiq\BackgroundJob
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

namespace OCA\Decidiq\BackgroundJob;

use OCA\Decidiq\Kernel\Contracts\TranscriptionServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One-shot queued job that transcribes a single Transcript object.
 *
 * Enqueued (with the transcript id as argument) when the secretary requests a
 * transcription. Delegates the whole pending → processing → done|failed
 * lifecycle to {@see TranscriptionService::process()}, which is itself guarded
 * against provider absence and provider errors (failure is a first-class
 * stored state, not an uncaught exception).
 *
 * @spec openspec/specs/meeting-transcription/spec.md
 *
 * @psalm-api Nextcloud builds this background job from its job list.
 */
class TranscriptionJob extends QueuedJob {
	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time NC time factory (injected by QueuedJob).
	 * @param TranscriptionServiceInterface $transcriptionService The transcription orchestration service.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly TranscriptionServiceInterface $transcriptionService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);

	}//end __construct()

	/**
	 * Run the transcription for the enqueued transcript id.
	 *
	 * @param mixed $argument Expected shape: ['transcriptId' => string].
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	#[Override]
	protected function run(mixed $argument): void {
		$transcriptId = '';
		if (is_array($argument) === true) {
			$transcriptId = (string)($argument['transcriptId'] ?? '');
		}

		if ($transcriptId === '') {
			$this->logger->warning('Decidiq TranscriptionJob: missing transcriptId argument, skipping.');
			return;
		}

		try {
			$transcript = $this->transcriptionService->process(transcriptId: $transcriptId);
			$this->logger->info(
				'Decidiq TranscriptionJob: transcription run finished',
				['transcriptId' => $transcriptId, 'status' => (string)($transcript['status'] ?? '')]
			);
		} catch (Throwable $e) {
			// Process() already marks the Transcript failed for provider errors;
			// this catch covers infrastructure faults (e.g. OR briefly down) so
			// the cron worker never crashes on a single bad job.
			$this->logger->error(
				'Decidiq TranscriptionJob: transcription run failed',
				['transcriptId' => $transcriptId, 'exception' => $e->getMessage()]
			);
		}

	}//end run()
}//end class
