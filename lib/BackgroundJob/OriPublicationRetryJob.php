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
	 * Constructor.
	 *
	 * @param ITimeFactory          $time    The time factory.
	 * @param IJobList              $jobList The job list, to queue the next retry.
	 * @param OriPublicationService $service The ORI publication service.
	 * @param LoggerInterface       $logger  The logger.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly IJobList $jobList,
		private readonly OriPublicationService $service,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 60);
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
		$retry = $this->retryOf(argument: $argument);
		if ($retry !== null && $retry['notBefore'] > $this->time->getTime()) {
			return;
		}

		$this->jobList->remove($this, $argument);
		if ($retry !== null) {
			$this->attempt(retry: $retry);
		}
	}//end run()

	/**
	 * The retry an argument describes, or null when it names no round.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return array{votingRoundId: string, retry: int, notBefore: int}|null
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private function retryOf(mixed $argument): ?array {
		$id = '';
		if (is_array($argument) === true) {
			$id = (string)($argument['votingRoundId'] ?? '');
		}

		if ($id === '') {
			return null;
		}

		return ['votingRoundId' => $id, 'retry' => (int)($argument['retry'] ?? 1), 'notBefore' => (int)($argument['notBefore'] ?? 0)];
	}//end retryOf()

	/**
	 * Publish the round once; on failure queue the next retry or give up.
	 *
	 * @param array{votingRoundId: string, retry: int, notBefore: int} $retry The retry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private function attempt(array $retry): void {
		try {
			$this->service->republish(votingRoundId: $retry['votingRoundId']);
			$this->logger->info('Decidiq ORI: retry published the round', $retry);
		} catch (Throwable $error) {
			$this->afterFailure(retry: $retry, error: $error);
		}
	}//end attempt()

	/**
	 * Queue the next retry, or give up and say so.
	 *
	 * @param array{votingRoundId: string, retry: int, notBefore: int} $retry The retry that just failed.
	 * @param Throwable                                                 $error Why it failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private function afterFailure(array $retry, Throwable $error): void {
		$policy = new OriPublicationRetryPolicy();
		if ($policy->isRetriable(error: $error) === true && $retry['retry'] < $policy::MAX_RETRIES) {
			$next = ($retry['retry'] + 1);
			$due = ($this->time->getTime() + $policy->delaySeconds(retry: $next));
			$this->jobList->add(self::class, ['votingRoundId' => $retry['votingRoundId'], 'retry' => $next, 'notBefore' => $due]);
			return;
		}

		$this->logger->error('Decidiq ORI: the publication is not retried any more', $retry + ['error' => $error->getMessage()]);
	}//end afterFailure()
}//end class
