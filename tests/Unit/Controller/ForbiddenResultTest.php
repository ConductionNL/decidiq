<?php

/**
 * Unit tests for ForbiddenResult: a failed service result that is an
 * authorization refusal becomes a 403, and every other result gives no response.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-12-board-proxy-vote-authorization-guard/tasks.md#task-2
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\ForbiddenResult;
use OCP\AppFramework\Http;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class ForbiddenResultTest extends TestCase {

	/**
	 * A successful result gives no response, whatever its message says.
	 *
	 * @return void
	 */
	public function testASuccessfulResultGivesNoResponse(): void {
		$this->assertNull((new ForbiddenResult(['success' => true, 'message' => 'Forbidden: no']))->response());
	}//end testASuccessfulResultGivesNoResponse()

	/**
	 * A result without a success flag counts as failed, so a Forbidden: message still gives a 403.
	 *
	 * @return void
	 */
	public function testAResultWithoutASuccessFlagCountsAsFailed(): void {
		$response = (new ForbiddenResult(['message' => 'Forbidden: no']))->response();

		$this->assertNotNull($response);
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testAResultWithoutASuccessFlagCountsAsFailed()

	/**
	 * A failure marked forbidden keeps its own message under a 403.
	 *
	 * @return void
	 */
	public function testAMarkedRefusalKeepsItsOwnMessage(): void {
		$response = (new ForbiddenResult(['success' => false, 'forbidden' => true, 'message' => 'Only the chair may close']))->response();

		$this->assertNotNull($response);
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['message' => 'Only the chair may close'], $response->getData());
	}//end testAMarkedRefusalKeepsItsOwnMessage()

	/**
	 * A failure whose message starts with Forbidden: in any case gets the static message under a 403.
	 *
	 * @return void
	 */
	public function testAForbiddenPrefixGivesTheStaticMessage(): void {
		foreach (['Forbidden: caller is not a member', 'FORBIDDEN: caller is not a member'] as $message) {
			$response = (new ForbiddenResult(['success' => false, 'message' => $message]))->response();

			$this->assertNotNull($response, $message);
			$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
			$this->assertSame(['message' => 'Forbidden.'], $response->getData(), 'the internal reason must not leak');
		}
	}//end testAForbiddenPrefixGivesTheStaticMessage()

	/**
	 * The static message is translated when a translator is set.
	 *
	 * @return void
	 */
	public function testTheStaticMessageIsTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())->method('t')->with('Forbidden.')->willReturn('Verboden.');

		$response = (new ForbiddenResult(['success' => false, 'message' => 'Forbidden: x'], $l10n))->response();

		$this->assertSame(['message' => 'Verboden.'], $response->getData());
	}//end testTheStaticMessageIsTranslated()

	/**
	 * Any other failure, or a message that only mentions forbidden later, gives no response.
	 *
	 * @return void
	 */
	public function testOtherFailuresGiveNoResponse(): void {
		$this->assertNull((new ForbiddenResult(['success' => false, 'message' => 'Meeting not found']))->response());
		$this->assertNull((new ForbiddenResult(['success' => false, 'message' => 'Not Forbidden: really']))->response());
		$this->assertNull((new ForbiddenResult(['success' => false]))->response());
	}//end testOtherFailuresGiveNoResponse()
}//end class
