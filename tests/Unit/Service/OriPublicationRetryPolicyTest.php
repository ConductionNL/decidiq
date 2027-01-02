<?php

/**
 * Tests for the ORI retry rules.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use OCA\Decidiq\Service\OriPublicationRetryPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Which failed ORI publications are tried again, and how long each retry waits.
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */
#[CoversClass(OriPublicationRetryPolicy::class)]
class OriPublicationRetryPolicyTest extends TestCase {

	/**
	 * A network error and a 5xx answer are retried.
	 *
	 * @return void
	 */
	public function testANetworkErrorAndAServerErrorAreRetried(): void {
		$request = new Request('POST', 'https://ori.example.org/api');

		self::assertTrue((new OriPublicationRetryPolicy())->isRetriable(new ConnectException('no route', $request)));
		self::assertTrue((new OriPublicationRetryPolicy())->isRetriable(new ServerException('bad gateway', $request, new Response(502))));
	}//end testANetworkErrorAndAServerErrorAreRetried()

	/**
	 * A 4xx answer and an error without an answer are not retried.
	 *
	 * @return void
	 */
	public function testAClientErrorAndAnUnrelatedErrorAreNotRetried(): void {
		$refused = new class('forbidden', 403) extends RuntimeException {
			/**
			 * The answer the endpoint gave.
			 *
			 * @return Response
			 */
			public function getResponse(): Response {
				return new Response(403);
			}
		};

		self::assertFalse((new OriPublicationRetryPolicy())->isRetriable($refused));
		self::assertFalse((new OriPublicationRetryPolicy())->isRetriable(new RuntimeException('JSON encoding of ORI payload failed')));
	}//end testAClientErrorAndAnUnrelatedErrorAreNotRetried()

	/**
	 * Every retry waits twice as long as the one before, up to the cap.
	 *
	 * @return void
	 */
	public function testTheWaitDoublesUpToTheCap(): void {
		self::assertSame(60, (new OriPublicationRetryPolicy())->delaySeconds(1));
		self::assertSame(120, (new OriPublicationRetryPolicy())->delaySeconds(2));
		self::assertSame(240, (new OriPublicationRetryPolicy())->delaySeconds(3));
		self::assertSame(OriPublicationRetryPolicy::MAX_DELAY_SECONDS, (new OriPublicationRetryPolicy())->delaySeconds(20));
		self::assertSame(60, (new OriPublicationRetryPolicy())->delaySeconds(0));
	}//end testTheWaitDoublesUpToTheCap()
}//end class
