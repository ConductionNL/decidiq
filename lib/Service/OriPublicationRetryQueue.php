<?php

/**
 * Queues the retry of a failed ORI publication.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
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

namespace OCA\Decidiq\Service;

use OCA\Decidiq\BackgroundJob\OriPublicationRetryJob;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Puts the first retry of a publication that failed on a network error or a 5xx answer on the
 * job list.
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */
class OriPublicationRetryQueue {

	/**
	 * Constructor.
	 *
	 * @param IJobList        $jobList The job list.
	 * @param LoggerInterface $logger  The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Queue the first retry when the failure is worth another try.
	 *
	 * @param string    $votingRoundId The round.
	 * @param Throwable $error         Why the publication failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	public function queue(string $votingRoundId, Throwable $error): void {
		$policy = new OriPublicationRetryPolicy();
		if ($policy->isRetriable(error: $error) === false) {
			return;
		}

		try {
			$this->jobList->add(
				OriPublicationRetryJob::class,
				[
					'votingRoundId' => $votingRoundId,
					'retry' => 1,
					'notBefore' => (time() + $policy->delaySeconds(retry: 1)),
				]
			);
		} catch (Throwable $queueError) {
			$this->logger->warning("Decidiq ORI: the retry for round $votingRoundId could not be queued: {$queueError->getMessage()}");
		}
	}//end queue()
}//end class
