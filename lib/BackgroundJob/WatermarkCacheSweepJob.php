<?php

/**
 * Decidiq Watermark Cache Sweep Job
 *
 * Once a day, removes the stamped copies of papers kept for earlier days, so
 * the cache never holds more than today's copies.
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
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\BackgroundJob;

use OCA\Decidiq\Service\WatermarkCache;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use OCP\IDateTimeZone;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Daily sweep of the watermark cache.
 *
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
 *
 * @psalm-api Nextcloud builds this background job from its job list.
 */
class WatermarkCacheSweepJob extends TimedJob {

	/**
	 * One day, in seconds.
	 *
	 * @var int
	 */
	public const INTERVAL_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory    $time     Nextcloud time factory
	 * @param WatermarkCache  $cache    The cache to sweep
	 * @param IDateTimeZone   $timeZone The zone the cache's days are in
	 * @param LoggerInterface $logger   Records how many copies were removed
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly WatermarkCache $cache,
		private readonly IDateTimeZone $timeZone,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Remove the copies of earlier days.
	 *
	 * @param mixed $argument Unused job argument
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is TimedJob's.
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
	 */
	#[Override]
	protected function run(mixed $argument): void {
		$today = $this->time->now()->setTimezone($this->timeZone->getTimeZone())->format('Y-m-d');
		$removed = $this->cache->sweep(today: $today);
		if ($removed > 0) {
			$this->logger->info('Decidiq: watermark cache swept', ['removed' => $removed, 'kept' => $today]);
		}
	}//end run()
}//end class
