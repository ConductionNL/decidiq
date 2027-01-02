<?php

/**
 * Publishes a voting round to the ORI endpoint again after a failed attempt.
 *
 * @category BackgroundJob
 * @package  OCA\Decidiq\BackgroundJob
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

namespace OCA\Decidiq\BackgroundJob;

use OCA\Decidiq\Service\OriPublicationRetryPolicy;
use OCA\Decidiq\Service\OriPublicationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One queued retry of a voting round's ORI publication. The argument is
 * `{votingRoundId, retry, notBefore}`; the job waits until `notBefore`, then publishes. On
 * success it is removed. On a network error or a 5xx it queues the next retry with a longer
 * wait, until the retries run out; any other failure ends it.
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 *
 * @psalm-api Nextcloud builds this background job from its job list.
 */
class OriPublicationRetryJob extends TimedJob {

	/**
	 * Seconds between looks at the queue; the real wait is in the argument.
	 *
	 * @var int
	 */
	private const INTERVAL_SECONDS = 60;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time    The time factory.
	 * @param OriPublicationService  $service The ORI publication service.
	 * @param IJobList               $jobList The job list, to queue the next retry.
	 * @param LoggerInterface        $logger  The logger.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly OriPublicationService $service,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
	}//end __construct()

	/**
	 * Publish the round when its wait is over.
	 *
	 * @param mixed $argument `{votingRoundId, retry, notBefore}`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	#[Override]
	protected function run($argument): void {
		if (is_array($argument) === false) {
			$this->jobList->remove($this, $argument);
			return;
		}

		$votingRoundId = (string)($argument['votingRoundId'] ?? '');
		$retry = (int)($argument['retry'] ?? 1);
		if ($votingRoundId === '') {
			$this->jobList->remove($this, $argument);
			return;
		}

		if ((int)($argument['notBefore'] ?? 0) > $this->time->getTime()) {
			return;
		}

		$this->jobList->remove($this, $argument);
		try {
			$this->service->republish(votingRoundId: $votingRoundId);
			$this->logger->info('Decidiq ORI: retry published the round', ['votingRoundId' => $votingRoundId, 'retry' => $retry]);
		} catch (Throwable $error) {
			$this->afterFailure(votingRoundId: $votingRoundId, retry: $retry, error: $error);
		}
	}//end run()

	/**
	 * Queue the next retry, or give up and say so.
	 *
	 * @param string    $votingRoundId The round.
	 * @param int       $retry         The retry that just failed.
	 * @param Throwable $error         Why it failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private function afterFailure(string $votingRoundId, int $retry, Throwable $error): void {
		if (OriPublicationRetryPolicy::isRetriable(error: $error) === false || $retry >= OriPublicationRetryPolicy::MAX_RETRIES) {
			$this->logger->error(
				'Decidiq ORI: the publication is not retried any more',
				['votingRoundId' => $votingRoundId, 'retry' => $retry, 'error' => $error->getMessage()]
			);
			return;
		}

		$next = ($retry + 1);
		$this->jobList->add(
			self::class,
			[
				'votingRoundId' => $votingRoundId,
				'retry' => $next,
				'notBefore' => ($this->time->getTime() + OriPublicationRetryPolicy::delaySeconds(retry: $next)),
			]
		);
	}//end afterFailure()
}//end class
