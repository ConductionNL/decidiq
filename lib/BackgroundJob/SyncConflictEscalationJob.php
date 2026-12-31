<?php

/**
 * Daily: reminds the secretariat and administrators of sync conflicts open for more than seven days.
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
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\BackgroundJob;

use DateTimeImmutable;
use OCA\Decidiq\Service\SyncConflictEscalation;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the sync conflict reminder sweep once a day.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 *
 * @psalm-api Nextcloud builds this background job from its job list.
 */
class SyncConflictEscalationJob extends TimedJob {
	/**
	 * Once a day.
	 *
	 * @var int
	 */
	private const ONCE_A_DAY = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time       The clock.
	 * @param SyncConflictEscalation $escalation The reminder sweep.
	 * @param LoggerInterface        $logger     Logs a failed sweep.
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly SyncConflictEscalation $escalation,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		// A reminder may wait for a quiet moment; it never needs the exact hour.
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
		$this->setInterval(seconds: self::ONCE_A_DAY);
	}//end __construct()

	/**
	 * Run the sweep now.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The TimedJob signature.
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	#[Override]
	protected function run(mixed $argument): void {
		$now = new DateTimeImmutable('@' . $this->time->getTime());
		try {
			$reminded = $this->escalation->sweep(now: $now);
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: the sync conflict reminder sweep failed', ['reason' => $e->getMessage()]);
			return;
		}

		if ($reminded > 0) {
			$this->logger->info('Decidiq: sync conflict reminders sent', ['conflicts' => $reminded]);
		}
	}//end run()
}//end class
