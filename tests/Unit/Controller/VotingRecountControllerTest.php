<?php

/**
 * Tests for VotingRecountController.
 *
 * @spec openspec/specs/vote-review-and-recount/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Decidiq\Controller\VotingRecountController;
use OCA\Decidiq\Kernel\Contracts\VotingRecountServiceInterface;
use OCA\Decidiq\Kernel\Contracts\VotingRoundGuardInterface;
use OCA\Decidiq\Service\VotingErrorResponder;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The routes that recount a round and settle a disputed result.
 */
class VotingRecountControllerTest extends TestCase {

	/**
	 * Build the controller.
	 *
	 * @param JSONResponse|null              $refusal The guard's refusal, or null to let the caller through
	 * @param VotingRecountServiceInterface  $service The recount service
	 * @param array<string,mixed>            $params  The request body
	 *
	 * @return VotingRecountController
	 */
	private function controller(?JSONResponse $refusal, VotingRecountServiceInterface $service, array $params=[]): VotingRecountController {
		$guard = $this->createMock(VotingRoundGuardInterface::class);
		$guard->method('resolveMeetingIdFromVotingRound')->willReturn('meeting-1');
		$guard->method('requireChairOrSecretary')->willReturn($refusal);
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn('Chair');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new VotingRecountController($request, $service, $guard, new VotingErrorResponder($this->createMock(LoggerInterface::class)), $session);
	}//end controller()

	/**
	 * A secretary's recount returns the outcome.
	 *
	 * @return void
	 */
	public function testASecretaryRecountsARound(): void {
		$service = $this->createMock(VotingRecountServiceInterface::class);
		$service->method('recount')->willReturn(['disputed' => false, 'result' => 'adopted', 'note' => []]);
		$response = $this->controller(refusal: null, service: $service)->requestRecount(id: 'round-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertFalse($response->getData()['disputed']);
	}//end testASecretaryRecountsARound()

	/**
	 * An observer is refused before the service is asked.
	 *
	 * @return void
	 */
	public function testAnObserverIsRefused(): void {
		$service = $this->createMock(VotingRecountServiceInterface::class);
		$service->expects($this->never())->method('recount');
		$forbidden = new JSONResponse(['message' => 'Chair or secretary role required'], Http::STATUS_FORBIDDEN);
		$response = $this->controller(refusal: $forbidden, service: $service)->requestRecount(id: 'round-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testAnObserverIsRefused()

	/**
	 * An open round answers 400.
	 *
	 * @return void
	 */
	public function testAnOpenRoundAnswers400(): void {
		$service = $this->createMock(VotingRecountServiceInterface::class);
		$service->method('recount')->willThrowException(new InvalidArgumentException('Recount can only be requested after the voting round is closed'));
		$response = $this->controller(refusal: null, service: $service)->requestRecount(id: 'round-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testAnOpenRoundAnswers400()

	/**
	 * A second recount answers 409, and a missing round 404.
	 *
	 * @return void
	 */
	public function testASecondRecountAnswers409AndAMissingRound404(): void {
		$service = $this->createMock(VotingRecountServiceInterface::class);
		$service->method('recount')->willReturnOnConsecutiveCalls(
			$this->throwException(new RuntimeException('This voting round was already recounted', Http::STATUS_CONFLICT)),
			$this->throwException(new RuntimeException('Voting round not found'))
		);
		$controller = $this->controller(refusal: null, service: $service);

		self::assertSame(Http::STATUS_CONFLICT, $controller->requestRecount(id: 'round-1')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->requestRecount(id: 'round-1')->getStatus());
	}//end testASecondRecountAnswers409AndAMissingRound404()

	/**
	 * The chair's final result goes to the service with the chair's name.
	 *
	 * @return void
	 */
	public function testTheChairResolvesADisputedRound(): void {
		$body = ['finalResult' => 'adopted', 'votesFor' => 17, 'votesAgainst' => 15];
		$service = $this->createMock(VotingRecountServiceInterface::class);
		$service->expects($this->once())->method('resolve')->with('round-1', $body + ['actor' => 'Chair'])->willReturn(
			['result' => 'adopted', 'votesFor' => 17, 'votesAgainst' => 15, 'votesAbstain' => 0]
		);
		$response = $this->controller(refusal: null, service: $service, params: $body)->resolveRecount(id: 'round-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('adopted', $response->getData()['result']);
	}//end testTheChairResolvesADisputedRound()

	/**
	 * The actor of the resolution is the signed-in user, whatever the request says.
	 *
	 * @return void
	 */
	public function testARequestCannotNameTheActorOfTheResolution(): void {
		$body = ['finalResult' => 'adopted', 'actor' => 'Someone Else'];
		$service = $this->createMock(VotingRecountServiceInterface::class);
		$service->expects($this->once())->method('resolve')->with('round-1', ['finalResult' => 'adopted', 'actor' => 'Chair'])->willReturn(
			['result' => 'adopted', 'votesFor' => 0, 'votesAgainst' => 0, 'votesAbstain' => 0]
		);
		$response = $this->controller(refusal: null, service: $service, params: $body)->resolveRecount(id: 'round-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testARequestCannotNameTheActorOfTheResolution()

	/**
	 * An observer cannot settle a result, and a round that is not disputed answers 400.
	 *
	 * @return void
	 */
	public function testResolveRefusesAnObserverAndAnUndisputedRound(): void {
		$service = $this->createMock(VotingRecountServiceInterface::class);
		$service->method('resolve')->willThrowException(new InvalidArgumentException('Only a disputed voting round can be resolved'));
		$forbidden = new JSONResponse(['message' => 'no'], Http::STATUS_FORBIDDEN);

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(refusal: $forbidden, service: $service)->resolveRecount(id: 'r')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller(refusal: null, service: $service)->resolveRecount(id: 'r')->getStatus());
	}//end testResolveRefusesAnObserverAndAnUndisputedRound()
}//end class
