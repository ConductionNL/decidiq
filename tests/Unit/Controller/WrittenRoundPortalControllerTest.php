<?php

/**
 * Unit tests for WrittenRoundPortalController: a member's written-round answer forwarded by the portal.
 *
 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-a-member-answers-a-written-round-through-the-portal-req-dkport-007
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\WrittenRoundPortalController;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Decidiq\Service\WrittenRoundPortalAnswer;
use OCA\Decidiq\Service\WrittenRoundPortalLink;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(WrittenRoundPortalController::class)]
#[UsesClass(WrittenRoundPortalLink::class)]
#[AllowMockObjectsWithoutExpectations]
class WrittenRoundPortalControllerTest extends TestCase {

	/**
	 * The controller over a request with these parameters and a verifier that answers these claims.
	 *
	 * @param array<string, mixed>      $params  The request parameters.
	 * @param array<string, mixed>|null $claims  The verified claims, or null for a refused assertion.
	 * @param WrittenRoundPortalAnswer  $answers The answer service.
	 *
	 * @return WrittenRoundPortalController
	 */
	private function controller(array $params, ?array $claims, WrittenRoundPortalAnswer $answers): WrittenRoundPortalController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('assertion');
		$request->method('getParam')->willReturnCallback(static fn (string $name): mixed => ($params[$name] ?? null));
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		$verifier = $this->createMock(PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn($claims);

		return new WrittenRoundPortalController(
			request: $request,
			verifier: $verifier,
			answers: $answers,
			throttler: $this->createMock(IThrottler::class),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end controller()

	/**
	 * The member's answer is stored for the account the assertion names, not one the body names.
	 *
	 * @return void
	 */
	public function testTheAnswerIsStoredForTheAssertedAccount(): void {
		$answers = $this->createMock(WrittenRoundPortalAnswer::class);
		$answers->expects($this->once())->method('answer')
			->with(
				$this->callback(static fn (WrittenRoundPortalLink $link): bool => $link->roundId === 'r1' && $link->token === 't1' && $link->nextcloudUserId === 'janneke'),
				'for'
			)
			->willReturn(['vote' => 'v1']);

		$params   = ['roundId' => 'r1', 'token' => 't1', 'value' => 'for', 'nextcloudUser' => 'mark'];
		$response = $this->controller(params: $params, claims: ['nextcloudUser' => 'janneke'], answers: $answers)->answer();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['vote' => 'v1'], actual: $response->getData());
	}//end testTheAnswerIsStoredForTheAssertedAccount()

	/**
	 * A link that is not the asserted account's is refused with 403.
	 *
	 * @return void
	 */
	public function testSomeoneElsesLinkIsRefused(): void {
		$answers = $this->createMock(WrittenRoundPortalAnswer::class);
		$answers->method('answer')->willThrowException(new AccessDeniedException(message: 'This answer link is not valid for you.'));

		$params   = ['roundId' => 'r1', 'token' => 't1', 'value' => 'for'];
		$response = $this->controller(params: $params, claims: ['nextcloudUser' => 'mark'], answers: $answers)->answer();

		$this->assertSame(expected: 403, actual: $response->getStatus());
	}//end testSomeoneElsesLinkIsRefused()

	/**
	 * Without a Nextcloud account in the assertion the link carries none, so the answer service refuses it.
	 *
	 * @return void
	 */
	public function testAnAssertionWithoutAnAccountPassesNone(): void {
		$answers = $this->createMock(WrittenRoundPortalAnswer::class);
		$answers->expects($this->once())->method('answer')
			->with($this->callback(static fn (WrittenRoundPortalLink $link): bool => $link->hasAccount() === false), 'for')
			->willThrowException(new AccessDeniedException(message: 'This answer link is not valid for you.'));

		$params   = ['roundId' => 'r1', 'token' => 't1', 'value' => 'for'];
		$response = $this->controller(params: $params, claims: ['sub' => 'digid-1'], answers: $answers)->answer();

		$this->assertSame(expected: 403, actual: $response->getStatus());
	}//end testAnAssertionWithoutAnAccountPassesNone()

	/**
	 * A refused assertion answers 401 and stores nothing.
	 *
	 * @return void
	 */
	public function testARefusedAssertionIsUnauthorised(): void {
		$answers = $this->createMock(WrittenRoundPortalAnswer::class);
		$answers->expects($this->never())->method('answer');

		$params   = ['roundId' => 'r1', 'token' => 't1', 'value' => 'for'];
		$response = $this->controller(params: $params, claims: null, answers: $answers)->answer();

		$this->assertSame(expected: 401, actual: $response->getStatus());
	}//end testARefusedAssertionIsUnauthorised()

	/**
	 * A request without a round, token or answer is a bad request and stores nothing.
	 *
	 * @return void
	 */
	public function testAMissingParameterIsABadRequest(): void {
		$answers = $this->createMock(WrittenRoundPortalAnswer::class);
		$answers->expects($this->never())->method('answer');

		foreach ([['token' => 't1', 'value' => 'for'], ['roundId' => 'r1', 'value' => 'for'], ['roundId' => 'r1', 'token' => 't1']] as $params) {
			$response = $this->controller(params: $params, claims: ['nextcloudUser' => 'janneke'], answers: $answers)->answer();
			$this->assertSame(expected: 400, actual: $response->getStatus());
		}
	}//end testAMissingParameterIsABadRequest()

	/**
	 * The read is answered for the asserted account, not one the body names.
	 *
	 * @return void
	 */
	public function testTheReadUsesTheAssertedAccount(): void {
		$answers = $this->createMock(WrittenRoundPortalAnswer::class);
		$answers->expects($this->once())->method('read')
			->with($this->callback(static fn (WrittenRoundPortalLink $link): bool => $link->roundId === 'r1' && $link->token === 't1' && $link->nextcloudUserId === 'janneke'))
			->willReturn(['roundId' => 'r1', 'open' => true]);

		$params   = ['roundId' => 'r1', 'token' => 't1', 'nextcloudUser' => 'mark'];
		$response = $this->controller(params: $params, claims: ['nextcloudUser' => 'janneke'], answers: $answers)->read();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['roundId' => 'r1', 'open' => true], actual: $response->getData());
	}//end testTheReadUsesTheAssertedAccount()

	/**
	 * Reading someone else's link is refused with 403 and projects nothing.
	 *
	 * @return void
	 */
	public function testReadingSomeoneElsesLinkIsRefused(): void {
		$answers = $this->createMock(WrittenRoundPortalAnswer::class);
		$answers->method('read')->willThrowException(new AccessDeniedException(message: 'This answer link is not valid for you.'));

		$response = $this->controller(params: ['roundId' => 'r1', 'token' => 't1'], claims: ['nextcloudUser' => 'mark'], answers: $answers)->read();

		$this->assertSame(expected: 403, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'This answer link is not valid for you.'], actual: $response->getData());
	}//end testReadingSomeoneElsesLinkIsRefused()

	/**
	 * A refused assertion answers 401, and a missing round or token answers 400, without reading.
	 *
	 * @return void
	 */
	public function testTheReadRefusesAnUnsignedOrIncompleteRequest(): void {
		$answers = $this->createMock(WrittenRoundPortalAnswer::class);
		$answers->expects($this->never())->method('read');

		$this->assertSame(expected: 401, actual: $this->controller(params: ['roundId' => 'r1', 'token' => 't1'], claims: null, answers: $answers)->read()->getStatus());
		foreach ([['token' => 't1'], ['roundId' => 'r1']] as $params) {
			$this->assertSame(expected: 400, actual: $this->controller(params: $params, claims: ['nextcloudUser' => 'janneke'], answers: $answers)->read()->getStatus());
		}
	}//end testTheReadRefusesAnUnsignedOrIncompleteRequest()
}//end class
