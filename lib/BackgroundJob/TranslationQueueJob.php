<?php

/**
 * Decidiq Translation Queue Background Job
 *
 * Phase 6 — hourly background job that processes a batch of queued
 * translation requests through MultilingualReconciliationService. The
 * default adapter is NextcloudTranslationAdapter, which translates through
 * Nextcloud TaskProcessing; without an installed translation provider the
 * entries fail with a message saying so.
 *
 * @category BackgroundJob
 * @package  OCA\Decidiq\BackgroundJob
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.3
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

namespace OCA\Decidiq\BackgroundJob;

use OCA\Decidiq\Kernel\Contracts\MultilingualReconcilerInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hourly TimedJob that drains the translation queue.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.3
 *
 * @psalm-api Nextcloud builds this background job from its job list.
 */
class TranslationQueueJob extends TimedJob {

	/**
	 * Interval between job runs: 3600 seconds = 1 hour.
	 */
	private const INTERVAL_SECONDS = 3600;

	/**
	 * Maximum entries processed per job invocation.
	 */
	private const BATCH_SIZE = 20;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time Nextcloud time factory
	 * @param MultilingualReconcilerInterface $reconciler Reconciliation service
	 * @param LoggerInterface $logger Logger
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly MultilingualReconcilerInterface $reconciler,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
	}//end __construct()

	/**
	 * Drain a batch of queued translation requests.
	 *
	 * @param mixed $argument Required by TimedJob; unused
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.3
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $argument is mandated by the
	 * abstract OCP\BackgroundJob\Job::run() signature; this job is scheduled with
	 * no argument, so the parameter cannot be removed.
	 */
	#[Override]
	protected function run(mixed $argument): void {
		$this->logger->info('Decidiq: TranslationQueueJob started');

		try {
			$result = $this->reconciler->processQueue(maxEntries: self::BATCH_SIZE);
			$this->logger->info(
				sprintf(
					'Decidiq: TranslationQueueJob finished — processed %d (%d completed, %d failed)',
					$result['processed'],
					$result['completed'],
					$result['failed']
				)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: TranslationQueueJob failed',
				['exception' => $e->getMessage()]
			);
		}

	}//end run()
}//end class
