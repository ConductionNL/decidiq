<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\VotingHistoryController;
use OCA\Decidiq\Service\VotingBehaviourService;
use OCA\Decidiq\Tests\Unit\Support\FakeSlugResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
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
 * The voting history endpoint: rows as JSON or CSV, under the statistics' access rule.
 */
class VotingHistoryControllerTest extends TestCase {

	private VotingHistoryController $controller;

	private VotingBehaviourService&MockObject $behaviourService;

	private ObjectServiceInterface&MockObject $objectService;

	protected function setUp(): void {
		parent::setUp();

		$this->behaviourService = $this->createMock(VotingBehaviourService::class);
		$this->objectService    = $this->createMock(ObjectServiceInterface::class);
		$user                   = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user-1');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$this->controller = new VotingHistoryController(
			request: $this->createMock(IRequest::class),
			behaviourService: $this->behaviourService,
			userSession: $userSession,
			groupManager: $this->createMock(IGroupManager::class),
			objectService: $this->objectService,
			slugResolver: new FakeSlugResolver(['decidiq']),
		);

	}//end setUp()

	private function makeParticipantEntity(string $nextcloudUserId): object {
		$entity = $this->getMockBuilder(\OCA\OpenRegister\Db\ObjectEntity::class)
			->disableOriginalConstructor()
			->onlyMethods(['jsonSerialize'])
			->getMock();
		$entity->method('jsonSerialize')->willReturn(['nextcloudUserId' => $nextcloudUserId]);
		return $entity;
	}//end makeParticipantEntity()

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
