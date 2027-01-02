<?php

/**
 * The ballot distribution of an open voting round and the reminder to members who have not voted.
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
 * @spec openspec/specs/voting-system/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\VotingRoundLiveController;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VotingDeadlineReminderService;
use OCA\Decidiq\Service\VotingRoundGuard;
use OCA\Decidiq\Service\VotingRoundResults;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The live tally answers through the same REAL VotingRoundGuard the voting
 * endpoints enforce: everyone who can read the round sees how many votes are
 * cast, only the meeting's chair and secretary see the for / against /
 * abstain split. Meetings: M has chair1 (chair), griffier1 (secretary) and
 * member1 (member); N has griffier2 (secretary).
 *
 * @spec openspec/specs/voting-system/spec.md
 */
class VotingRoundDistributionRemindTest extends TestCase {

	/**
	 * Voting round results double (live counts).
	 *
	 * @var VotingRoundResults&MockObject
	 */
	private VotingRoundResults&MockObject $results;

	/**
	 * Reminder sender double.
	 *
	 * @var VotingDeadlineReminderService&MockObject
	 */
	private VotingDeadlineReminderService&MockObject $reminders;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->results = $this->createMock(type: VotingRoundResults::class);
		$this->reminders = $this->createMock(type: VotingDeadlineReminderService::class);

	}//end setUp()

	/**
	 * Build the live voting round controller for a signed-in user.
	 *
	 * @param string|null $uid     Signed-in uid, null for anonymous
	 * @param bool        $isAdmin Whether the uid is a Nextcloud admin
	 *
	 * @return VotingRoundLiveController
	 */
	private function liveControllerFor(?string $uid, bool $isAdmin=false): VotingRoundLiveController {
		$session = $this->createMock(type: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(type: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(type: IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);
		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		$participants = [
			'M' => [
				['nextcloudUserId' => 'chair1', 'role' => 'chair'],
				['nextcloudUserId' => 'griffier1', 'role' => 'secretary'],
				['nextcloudUserId' => 'member1', 'role' => 'member'],
			],
			'N' => [
				['nextcloudUserId' => 'griffier2', 'role' => 'secretary'],
			],
		];
		$resolver = $this->getMockBuilder(className: ParticipantResolver::class)
			->disableOriginalConstructor()
			->onlyMethods(['resolveMeetingParticipants', 'resolveGovernanceBodyId'])
			->getMock();
		// Roles come from these participant rows only; the body's memberships are covered by ParticipantResolverMembershipRolesTest.
		$resolver->method('resolveGovernanceBodyId')->willReturn(null);
		$resolver->method('resolveMeetingParticipants')->willReturnCallback(
			fn (string $meetingId): array => ($participants[$meetingId] ?? [])
		);

		// Round-M belongs to motion-M in meeting M.
		$objects = [
			'round-M'  => ['id' => 'round-M', 'relations' => [['schema' => 'motion', 'id' => 'motion-M']]],
			'motion-M' => ['id' => 'motion-M', 'decisionType' => 'motion', 'meeting' => 'M'],
		];
		$objectService = $this->createMock(type: ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			function (mixed $id) use ($objects): ?ObjectEntity {
				if (isset($objects[(string)$id]) === false) {
					return null;
				}

				$entity = $this->createMock(type: ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn($objects[(string)$id]);
				return $entity;
			}
		);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new VotingRoundLiveController(
			request: $this->createMock(type: IRequest::class),
			results: $this->results,
			userSession: $session,
			guard: new VotingRoundGuard(
				userSession: $session,
				groupManager: $groupManager,
				appConfig: $appConfig,
				participantResolver: $resolver,
				container: $container,
			),
			reminders: $this->reminders,
		);

	}//end liveControllerFor()

	/**
	 * The distribution answers invited and voted, and nothing else.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return void
	 */
	public function testDistributionAnswersOnlyTheTwoCounts(): void {
		$this->results->method('distribution')->willReturn(['invited' => 30, 'voted' => 12]);

		foreach (['chair1', 'member1'] as $uid) {
			$response = $this->liveControllerFor(uid: $uid)->distribution(id: 'round-M');
			self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus(), message: $uid);
			self::assertSame(expected: ['invited' => 30, 'voted' => 12], actual: $response->getData(), message: $uid);
		}

	}//end testDistributionAnswersOnlyTheTwoCounts()

	/**
	 * An anonymous caller is refused and a round that cannot be read is a 404.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return void
	 */
	public function testDistributionRefusesAnonymousAndUnknownRounds(): void {
		$this->results->method('distribution')->willReturn(null);

		self::assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $this->liveControllerFor(uid: null)->distribution(id: 'round-M')->getStatus()
		);
		self::assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->liveControllerFor(uid: 'member1')->distribution(id: 'round-M')->getStatus()
		);

	}//end testDistributionRefusesAnonymousAndUnknownRounds()

	/**
	 * Someone who takes no part in the round's meeting does not get its counts.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return void
	 */
	public function testDistributionIsRefusedToAnOutsider(): void {
		$this->results->expects(self::never())->method('distribution');

		self::assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->liveControllerFor(uid: 'griffier2')->distribution(id: 'round-M')->getStatus()
		);

	}//end testDistributionIsRefusedToAnOutsider()

	/**
	 * The chair and the secretary send the reminder and are told how many went out.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return void
	 */
	public function testChairAndSecretaryRemindTheMembersWhoHaveNotVoted(): void {
		$this->results->method('roundRow')->willReturn(['votingMethod' => 'secret']);
		$this->reminders->expects(self::exactly(2))->method('remindPending')
			->with(['votingMethod' => 'secret', 'id' => 'round-M'])
			->willReturn(12);

		foreach (['chair1', 'griffier1'] as $uid) {
			$response = $this->liveControllerFor(uid: $uid)->remind(id: 'round-M');
			self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus(), message: $uid);
			self::assertSame(expected: ['sent' => 12], actual: $response->getData(), message: $uid);
		}

	}//end testChairAndSecretaryRemindTheMembersWhoHaveNotVoted()

	/**
	 * A member cannot trigger a reminder, and nothing is sent.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return void
	 */
	public function testAMemberCannotRemind(): void {
		$this->results->method('roundRow')->willReturn(['votingMethod' => 'secret']);
		$this->reminders->expects(self::never())->method('remindPending');

		self::assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->liveControllerFor(uid: 'member1')->remind(id: 'round-M')->getStatus()
		);

	}//end testAMemberCannotRemind()

	/**
	 * A reminder for a round that has closed is refused, and nothing is sent.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return void
	 */
	public function testRemindOfAClosedRoundIsRefused(): void {
		$this->results->method('roundRow')->willReturn(['closedAt' => '2020-01-01T10:00:00Z']);
		$this->reminders->expects(self::never())->method('remindPending');

		self::assertSame(
			expected: Http::STATUS_CONFLICT,
			actual: $this->liveControllerFor(uid: 'chair1')->remind(id: 'round-M')->getStatus()
		);

	}//end testRemindOfAClosedRoundIsRefused()

	/**
	 * A round that does not exist is a 404 for the reminder too.
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 *
	 * @return void
	 */
	public function testRemindOfAnUnknownRoundIsNotFound(): void {
		$this->results->method('roundRow')->willReturn(null);

		self::assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->liveControllerFor(uid: 'chair1')->remind(id: 'round-M')->getStatus()
		);

	}//end testRemindOfAnUnknownRoundIsNotFound()
}//end class
