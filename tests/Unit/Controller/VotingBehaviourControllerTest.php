<?php

/**
 * Unit tests for VotingBehaviourController.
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
 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\VotingBehaviourController;
use OCA\Decidiq\Service\VotingBehaviourService;
use OCA\Decidiq\Tests\Support\LegacyObjectArgs;
use OCA\Decidiq\Tests\Unit\Support\FakeSlugResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for VotingBehaviourController.
 *
 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
 */
class VotingBehaviourControllerTest extends TestCase {

	/**
	 * Controller under test.
	 *
	 * @var VotingBehaviourController
	 */
	private VotingBehaviourController $controller;

	/**
	 * Mock IRequest.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock VotingBehaviourService.
	 *
	 * @var VotingBehaviourService&MockObject
	 */
	private VotingBehaviourService&MockObject $behaviourService;

	/**
	 * Mock IUserSession.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock IGroupManager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * Mock ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Mock IUser.
	 *
	 * @var IUser&MockObject
	 */
	private IUser&MockObject $user;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->behaviourService = $this->createMock(VotingBehaviourService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->user = $this->createMock(IUser::class);

		$this->user->method('getUID')->willReturn('user-1');
		$this->userSession->method('getUser')->willReturn($this->user);

		$this->controller = new VotingBehaviourController(
			request: $this->request,
			behaviourService: $this->behaviourService,
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			objectService: $this->objectService,
			// A MIGRATED instance, which is what these tests always assumed without
			// saying so. RegisterSlugResolutionTest tells the two states apart.
			slugResolver: new FakeSlugResolver(['decidiq']),
		);

	}//end setUp()

	/**
	 * Build a mock participant entity that returns the given nextcloudUserId.
	 *
	 * @param string $nextcloudUserId
	 *
	 * @return object
	 */
	private function makeParticipantEntity(string $nextcloudUserId): object {
		// Mock the real ObjectEntity type so the value is assignable to
		// ObjectService::find()'s declared `?ObjectEntity` return when the live
		// OpenRegister app is bootstrapped (a bare \stdClass mock is rejected by
		// PHPUnit's IncompatibleReturnValue check). The stub ObjectEntity also
		// declares jsonSerialize(), so this works standalone too.
		$entity = $this->getMockBuilder(\OCA\OpenRegister\Db\ObjectEntity::class)
			->disableOriginalConstructor()
			->onlyMethods(['jsonSerialize'])
			->getMock();
		$entity->method('jsonSerialize')->willReturn(['nextcloudUserId' => $nextcloudUserId]);
		return $entity;
	}//end makeParticipantEntity()

	/**
	 * getStats() returns 401 when user is not authenticated.
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsUnauthenticatedReturns401(): void {
		$unauthSession = $this->createMock(IUserSession::class);
		$unauthSession->method('getUser')->willReturn(null);

		$controller = new VotingBehaviourController(
			request: $this->request,
			behaviourService: $this->behaviourService,
			userSession: $unauthSession,
			groupManager: $this->groupManager,
			objectService: $this->objectService,
			// A MIGRATED instance, which is what these tests always assumed without
			// saying so. RegisterSlugResolutionTest tells the two states apart.
			slugResolver: new FakeSlugResolver(['decidiq']),
		);

		$this->behaviourService->expects($this->never())->method('getStats');

		$result = $controller->getStats(participantId: 'p1', governanceBodyId: 'gb1');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());

	}//end testGetStatsUnauthenticatedReturns401()

	/**
	 * getStats() returns 403 when non-admin requests another user's stats.
	 *
	 * The participant UUID resolves to a different Nextcloud user, so $isOwnStats=false,
	 * and the caller is not an admin.
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsForbiddenForNonAdminAccessingOtherStats(): void {
		$this->groupManager->method('isAdmin')->with('user-1')->willReturn(false);

		// Participant UUID resolves to a different NC user.
		$this->objectService->method('find')->willReturn(
			$this->makeParticipantEntity('other-nc-user')
		);

		$this->behaviourService->expects($this->never())->method('getStats');

		$result = $this->controller->getStats(participantId: 'participant-uuid-other', governanceBodyId: 'gb1');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testGetStatsForbiddenForNonAdminAccessingOtherStats()

	/**
	 * getStats() returns 400 when governanceBodyId is missing.
	 *
	 * The participant UUID resolves to the calling user (own stats path).
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsMissingGovernanceBodyIdReturns400(): void {
		// Participant UUID resolves to the calling user → own stats, no 403.
		$this->objectService->method('find')->willReturn(
			$this->makeParticipantEntity('user-1')
		);

		$this->behaviourService->expects($this->never())->method('getStats');

		$result = $this->controller->getStats(participantId: 'participant-uuid-own', governanceBodyId: '');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());

	}//end testGetStatsMissingGovernanceBodyIdReturns400()

	/**
	 * getStats() returns 200 when user accesses own stats via UUID lookup.
	 *
	 * The participant UUID must resolve via ObjectService to a participant whose
	 * nextcloudUserId matches the calling user's NC UID; only then is $isOwnStats=true.
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsReturns200ForOwnStats(): void {
		$participantUuid = 'participant-uuid-abc123';

		// Participant UUID resolves to the calling user.
		$this->objectService->expects($this->once())
			->method('find')
			// The RESOLVED slug, not a literal. This read 'decidesk' and passed
			// for as long as the controller pinned the same word, which is what
			// an assertion that copies the implementation buys you: it agreed
			// with the code and with no instance the code ran on. The controller
			// is built here with a migrated instance, so this is now the
			// assertion that reddens if the resolution is dropped.
			->with(...LegacyObjectArgs::with(method: 'find', expected: [
				'id' => $participantUuid,
				'_extend' => [],
				'files' => false,
				'register' => 'decidiq',
				'schema' => 'participant',
			]))
			->willReturn($this->makeParticipantEntity('user-1'));

		$expectedStats = [
			'participantId' => $participantUuid,
			'governanceBodyId' => 'gb1',
			'totalRounds' => 5,
			'participated' => 4,
			'participationRate' => 80.0,
			'votesFor' => 3,
			'votesAgainst' => 1,
			'votesAbstain' => 0,
			'proxiesGiven' => 0,
			'proxiesReceived' => 0,
		];

		$this->behaviourService
			->expects($this->once())
			->method('getStats')
			->with(participantId: $participantUuid, governanceBodyId: 'gb1')
			->willReturn($expectedStats);

		$result = $this->controller->getStats(participantId: $participantUuid, governanceBodyId: 'gb1');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_OK, $result->getStatus());
		self::assertSame($expectedStats, $result->getData());

	}//end testGetStatsReturns200ForOwnStats()

	/**
	 * getStats() allows admin to access any participant's stats.
	 *
	 * Even when the participant UUID resolves to a different NC user, admin bypasses the check.
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsAdminCanAccessOtherParticipantStats(): void {
		$this->groupManager->method('isAdmin')->with('user-1')->willReturn(true);

		// Participant UUID resolves to a different NC user — but admin bypasses the check.
		$this->objectService->method('find')->willReturn(
			$this->makeParticipantEntity('other-nc-user')
		);

		$expectedStats = ['participantId' => 'other-participant', 'totalRounds' => 2];

		$this->behaviourService
			->expects($this->once())
			->method('getStats')
			->with(participantId: 'other-participant', governanceBodyId: 'gb1')
			->willReturn($expectedStats);

		$result = $this->controller->getStats(participantId: 'other-participant', governanceBodyId: 'gb1');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_OK, $result->getStatus());

	}//end testGetStatsAdminCanAccessOtherParticipantStats()

	/**
	 * A chair or secretary of the body who is not an admin sees another member's statistics.
	 *
	 * @return void
	 */
	public function testGetStatsChairOfTheBodyCanAccessOtherParticipantStats(): void {
		$this->groupManager->method('isAdmin')->with('user-1')->willReturn(false);
		$this->objectService->method('find')->willReturn($this->makeParticipantEntity('other-nc-user'));
		$this->request->method('getParam')->willReturn('gb1');
		$this->groupManager->expects($this->once())
			->method('isInGroup')
			->with('user-1', 'decidesk:body:gb1:signatory')
			->willReturn(true);

		$this->behaviourService
			->expects($this->once())
			->method('getStats')
			->with(participantId: 'other-participant', governanceBodyId: 'gb1')
			->willReturn(['participantId' => 'other-participant', 'totalRounds' => 2]);

		$result = $this->controller->getStats(participantId: 'other-participant', governanceBodyId: 'gb1');

		self::assertSame(Http::STATUS_OK, $result->getStatus());
		self::assertSame(['participantId' => 'other-participant', 'totalRounds' => 2], $result->getData());

	}//end testGetStatsChairOfTheBodyCanAccessOtherParticipantStats()

	/**
	 * A chair of another body is refused: the guard answers for the body named in the request.
	 *
	 * @return void
	 */
	public function testGetStatsChairOfAnotherBodyIsForbidden(): void {
		$this->groupManager->method('isAdmin')->with('user-1')->willReturn(false);
		$this->objectService->method('find')->willReturn($this->makeParticipantEntity('other-nc-user'));
		$this->request->method('getParam')->willReturn('foreign-body');
		$this->groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => $group === 'decidesk:body:own-body:signatory'
		);

		$this->behaviourService->expects($this->never())->method('getStats');

		$result = $this->controller->getStats(participantId: 'other-participant', governanceBodyId: 'foreign-body');

		self::assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testGetStatsChairOfAnotherBodyIsForbidden()

	/**
	 * Without a body in the request nobody can claim to preside, so a non-owner is refused.
	 *
	 * @return void
	 */
	public function testGetStatsOtherParticipantWithoutBodyIsForbiddenEvenForAChair(): void {
		$this->groupManager->method('isAdmin')->with('user-1')->willReturn(false);
		$this->objectService->method('find')->willReturn($this->makeParticipantEntity('other-nc-user'));
		$this->groupManager->method('isInGroup')->willReturn(true);

		$result = $this->controller->getStats(participantId: 'other-participant');

		self::assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testGetStatsOtherParticipantWithoutBodyIsForbiddenEvenForAChair()

	/**
	 * getStats() answers 400 with the service's message when it refuses an argument.
	 *
	 * @return void
	 */
	public function testGetStatsInvalidArgumentReturns400(): void {
		$this->groupManager->method('isAdmin')->with('user-1')->willReturn(true);
		$this->objectService->method('find')->willReturn(null);

		$this->behaviourService
			->expects($this->once())
			->method('getStats')
			->with(participantId: 'p-9', governanceBodyId: 'gb1')
			->willThrowException(new \InvalidArgumentException('governanceBodyId is not a body'));

		$result = $this->controller->getStats(participantId: 'p-9', governanceBodyId: 'gb1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());
		self::assertSame(['message' => 'governanceBodyId is not a body'], $result->getData());

	}//end testGetStatsInvalidArgumentReturns400()

	/**
	 * getStats() returns 403 when participant UUID cannot be resolved and caller is not admin.
	 *
	 * If the participant object doesn't exist, $isOwnStats stays false → non-admin gets 403.
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsForbiddenWhenParticipantNotFound(): void {
		$this->groupManager->method('isAdmin')->with('user-1')->willReturn(false);

		// Participant UUID resolves to null (not found).
		$this->objectService->method('find')->willReturn(null);

		$this->behaviourService->expects($this->never())->method('getStats');

		$result = $this->controller->getStats(participantId: 'nonexistent-uuid', governanceBodyId: 'gb1');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testGetStatsForbiddenWhenParticipantNotFound()

	/**
	 * An unknown participant id is 403, not an uncaught 500.
	 *
	 * The test above mocks `find()` returning null, which is what the
	 * controller USED to assume. OpenRegister actually THROWS
	 * DoesNotExistException for an unknown id, so that test could pass while
	 * the real endpoint answered 500 — the mock was describing a contract the
	 * collaborator does not have. This one asserts the real shape.
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsIsForbiddenWhenTheParticipantLookupThrows(): void {
		$this->objectService->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no such participant'));
		$this->groupManager->method('isAdmin')->willReturn(false);

		$this->behaviourService->expects($this->never())->method('getStats');

		$result = $this->controller->getStats(participantId: 'nonexistent-uuid', governanceBodyId: 'gb1');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(
			Http::STATUS_FORBIDDEN,
			$result->getStatus(),
			'an unknown participant must fail closed as 403, never leak existence as 404 and never escape as 500'
		);

	}//end testGetStatsIsForbiddenWhenTheParticipantLookupThrows()

	/**
	 * An unknown governance body is 404 rather than an uncaught 500.
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsIsNotFoundWhenTheServiceCannotResolveTheBody(): void {
		$this->objectService->method('find')->willReturn($this->makeParticipantEntity('user-1'));
		$this->behaviourService->method('getStats')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no such governance body'));

		$result = $this->controller->getStats(participantId: 'p1', governanceBodyId: 'missing-gb');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_NOT_FOUND, $result->getStatus());

	}//end testGetStatsIsNotFoundWhenTheServiceCannotResolveTheBody()

	/**
	 * A failure that is NOT an unknown id still propagates.
	 *
	 * This is the assertion that keeps the two catches above honest. Narrowing
	 * an exception type is only a fix if the narrowing is real; a catch that
	 * quietly absorbed an OpenRegister outage would turn a broken data layer
	 * into a tidy 403/404 and hide it from monitoring, which is the failure
	 * mode #425 was repairing elsewhere in this codebase.
	 *
	 * @spec openspec/changes/p2-motion-and-voting-core-t2/tasks.md#task-1
	 *
	 * @return void
	 */
	public function testGetStatsLetsANonNotFoundFailurePropagate(): void {
		$this->objectService->method('find')
			->willThrowException(new \RuntimeException('OpenRegister is unreachable'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is unreachable');

		$this->controller->getStats(participantId: 'p1', governanceBodyId: 'gb1');

	}//end testGetStatsLetsANonNotFoundFailurePropagate()

	/**
	 * A member's own history answers the rows and their count as JSON.
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 *
	 * @return void
	 */
	public function testGetHistoryAnswersTheRowsOfTheMembersOwnHistory(): void {
		$this->objectService->method('find')->willReturn($this->makeParticipantEntity('user-1'));
		$rows = [['round_date' => '2026-03-01', 'motion_title' => 'Budget', 'vote_value' => 'for']];
		$this->behaviourService->expects($this->once())->method('getHistory')
			->with(participantId: 'p1', governanceBodyId: 'gb1')
			->willReturn($rows);

		$result = $this->controller->getHistory(participantId: 'p1', governanceBodyId: 'gb1');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(['results' => $rows, 'total' => 1], $result->getData());

	}//end testGetHistoryAnswersTheRowsOfTheMembersOwnHistory()

	/**
	 * Asking for `csv` answers a download whose text is the CSV of the rows.
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 *
	 * @return void
	 */
	public function testGetHistoryAsCsvAnswersADownload(): void {
		$this->objectService->method('find')->willReturn($this->makeParticipantEntity('user-1'));
		$this->behaviourService->method('getHistory')->willReturn(
			[['round_date' => '2026-03-01', 'motion_title' => 'Budget', 'motion_type' => 'standard', 'vote_value' => 'for', 'is_proxy' => false, 'delegator_name' => '']]
		);

		$result = $this->controller->getHistory(participantId: 'p1', governanceBodyId: 'gb1', format: 'csv');

		self::assertInstanceOf(DataDisplayResponse::class, $result);
		self::assertStringContainsString("round_date,motion_title,motion_type,vote_value,is_proxy,delegator_name\r\n2026-03-01,Budget,standard,for,false,\r\n", $result->render());

	}//end testGetHistoryAsCsvAnswersADownload()

	/**
	 * Another member's history is refused for a user who is neither admin nor chair.
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 *
	 * @return void
	 */
	public function testGetHistoryIsForbiddenForAnotherMembersHistory(): void {
		$this->objectService->method('find')->willReturn($this->makeParticipantEntity('someone-else'));
		$this->behaviourService->expects($this->never())->method('getHistory');

		$result = $this->controller->getHistory(participantId: 'p2', governanceBodyId: 'gb1');

		self::assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testGetHistoryIsForbiddenForAnotherMembersHistory()

	/**
	 * The history needs the governance body, as the statistics do.
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 *
	 * @return void
	 */
	public function testGetHistoryWithoutAGovernanceBodyIsABadRequest(): void {
		$this->objectService->method('find')->willReturn($this->makeParticipantEntity('user-1'));

		$result = $this->controller->getHistory(participantId: 'p1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());

	}//end testGetHistoryWithoutAGovernanceBodyIsABadRequest()

}//end class
