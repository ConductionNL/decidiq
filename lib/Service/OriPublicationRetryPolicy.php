<?php

/**
 * When a failed ORI publication is tried again, and how long to wait first.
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

use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Client\NetworkExceptionInterface;
use Throwable;

/**
 * Retry rules for the publication of a voting round to the ORI endpoint: a network error or
 * a 5xx answer is tried again with a growing wait, anything else is not.
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */
final class OriPublicationRetryPolicy {

	/**
	 * How many tries a round gets after the first failure.
	 *
	 * @var int
	 */
	public const MAX_RETRIES = 6;

	/**
	 * Seconds to wait before the first retry; every retry waits twice as long.
	 *
	 * @var int
	 */
	public const BASE_DELAY_SECONDS = 60;

	/**
	 * The longest wait between two tries, in seconds.
	 *
	 * @var int
	 */
	public const MAX_DELAY_SECONDS = 21600;

	/**
	 * Whether a failed publication is worth trying again.
	 *
	 * @param Throwable $error What the publication threw.
	 *
	 * @return bool True for a network error or a 5xx answer.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	public static function isRetriable(Throwable $error): bool {
		if ($error instanceof NetworkExceptionInterface || $error instanceof ConnectException) {
			return true;
		}

		if (method_exists($error, 'getResponse') === false) {
			return false;
		}

		$response = $error->getResponse();
		if (is_object($response) === false || method_exists($response, 'getStatusCode') === false) {
			return false;
		}

		return (int)$response->getStatusCode() >= 500;
	}//end isRetriable()

	/**
	 * Seconds to wait before retry number $retry (1 is the first retry).
	 *
	 * @param int $retry The retry, counted from 1.
	 *
	 * @return int The wait, doubling each time up to the cap.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	public static function delaySeconds(int $retry): int {
		$exponent = max(0, min($retry, 30) - 1);

		return min(self::MAX_DELAY_SECONDS, (self::BASE_DELAY_SECONDS * (2 ** $exponent)));
	}//end delaySeconds()
}//end class
