<?php

/**
 * Tests for SigningAnswer: reading a call log body, mapping a signing status,
 * and collecting signer names.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\SigningAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SigningAnswer.
 */
#[CoversClass(\OCA\Decidiq\Service\SigningAnswer::class)]
class SigningAnswerTest extends TestCase {

	/**
	 * A call log exposing getObject() and, optionally, getResponse().
	 *
	 * @param array<string, mixed>      $object   What getObject() returns
	 * @param array<string, mixed>|null $response What getResponse() returns, null for no such method
	 *
	 * @return object
	 */
	private static function log(array $object, ?array $response=null): object {
		if ($response === null) {
			return new class($object) {
				/**
				 * @param array<string, mixed> $object The object.
				 */
				public function __construct(private array $object) {
				}
				/** @return array<string, mixed> */
				public function getObject(): array {
					return $this->object;
				}
			};
		}

		return new class($object, $response) {
			/**
			 * @param array<string, mixed> $object   The object.
			 * @param array<string, mixed> $response The response.
			 */
			public function __construct(private array $object, private array $response) {
			}
			/** @return array<string, mixed> */
			public function getObject(): array {
				return $this->object;
			}
			/** @return array<string, mixed> */
			public function getResponse(): array {
				return $this->response;
			}
		};
	}//end log()

	/**
	 * The body comes from the object, then from getResponse(), else empty.
	 *
	 * @return void
	 */
	public function testBody(): void {
		$answer = new SigningAnswer();

		$this->assertSame('', $answer->body(response: 'text'));
		$this->assertSame('{"a":1}', $answer->body(response: self::log(['response' => ['body' => '{"a":1}']], ['body' => 'raw'])));
		$this->assertSame('raw', $answer->body(response: self::log(['response' => ['body' => '']], ['body' => 'raw'])));
		$this->assertSame('', $answer->body(response: self::log([], [])));
		$this->assertSame('', $answer->body(response: self::log(['response' => ['body' => 5]])));
		$this->assertSame('', $answer->body(response: new \stdClass()));
	}//end testBody()

	/**
	 * Statuses map to pending, failed or signed.
	 *
	 * @return void
	 */
	public function testResultStatuses(): void {
		$answer = new SigningAnswer();

		$this->assertSame(['status' => 'pending', 'document' => null, 'fileName' => null, 'message' => 'The signing request is pending.'], $answer->result(response: []));
		$this->assertSame('failed', $answer->result(response: ['status' => 'Declined'])['status']);
		$this->assertSame('The signing request is failed.', $answer->result(response: ['status' => 'expired'])['message']);
	}//end testResultStatuses()

	/**
	 * A signed answer without a readable document stays pending.
	 *
	 * @return void
	 */
	public function testSignedWithoutDocumentIsPending(): void {
		$answer = new SigningAnswer();

		foreach (['', '!!!not base64!!!'] as $document) {
			$result = $answer->result(response: ['status' => 'COMPLETED', 'document' => $document]);
			$this->assertSame('pending', $result['status']);
			$this->assertSame('The signing service reported signed but sent no readable document.', $result['message']);
		}
	}//end testSignedWithoutDocumentIsPending()

	/**
	 * A signed answer carries the decoded document and its file name, or null.
	 *
	 * @return void
	 */
	public function testSignedWithDocument(): void {
		$answer = new SigningAnswer();

		$this->assertSame(
			['status' => 'signed', 'document' => '%PDF', 'fileName' => 'n.pdf', 'message' => 'Signed.'],
			$answer->result(response: ['status' => 'signed', 'document' => base64_encode('%PDF'), 'fileName' => 'n.pdf'])
		);
		$this->assertNull($answer->result(response: ['status' => 'finished', 'document' => base64_encode('%PDF')])['fileName']);
	}//end testSignedWithDocument()

	/**
	 * Signer names are taken from strings and from signer entries; blanks and others are skipped.
	 *
	 * @return void
	 */
	public function testSignerNames(): void {
		$this->assertSame(
			['alice', 'bob'],
			(new SigningAnswer())->signerNames(signatureList: ['alice', ['signer' => 'bob'], ['signature' => 'x'], '', 7, ['signer' => ['nested']]])
		);
	}//end testSignerNames()
}//end class
