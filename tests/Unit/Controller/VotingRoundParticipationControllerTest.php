<?php

/**
 * Unit tests for VotingRoundParticipationController: who may read the counts and who may send the reminder.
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
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\VotingRoundParticipationController;
use OCA\Decidiq\Service\VotingRoundGuard;
use OCA\Decidiq\Service\VotingRoundParticipation;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The distribution is readable by any signed-in user; the reminder only by the chair or secretary.
 */
#[CoversClass(\OCA\Decidiq\Controller\VotingRoundParticipationController::class)]
class VotingRoundParticipationControllerTest extends TestCase {

	/**
	 * Counts and reminds.
	 *
	 * @var VotingRoundParticipation&MockObject
	 */
	private VotingRoundParticipation&MockObject $participation;

	/**
	 * The per-meeting guard.
	 *
	 * @var VotingRoundGuard&MockObject
	 */
	private VotingRoundGuard&MockObject $guard;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->participation = $this->createMock(VotingRoundParticipation::class);
		$this->guard         = $this->createMock(VotingRoundGuard::class);
	}//end setUp()

	/**
	 * Build the controller for a signed-in or anonymous caller.
	 *
	 * @param bool $signedIn Whether a user is signed in
	 *
	 * @return VotingRoundParticipationController
	 */
	private function controller(bool $signedIn): VotingRoundParticipationController {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(type: IUser::class);
			$user->method('getUID')->willReturn(value: 'alice');
		}

		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn(value: $user);

		return new VotingRoundParticipationController(
			request: $this->createMock(IRequest::class),
			participation: $this->participation,
			userSession: $session,
			guard: $this->guard,
		);
	}//end controller()

	/**
	 * A signed-in user gets the invited and voted counts.
	 *
	 * @return void
	 */
	public function testDistributionReturnsTheCounts(): void {
		$this->participation->method('distribution')->with(votingRoundId: 'r1')->willReturn(['invited' => 30, 'voted' => 12]);

		$response = $this->controller(signedIn: true)->distribution('r1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['invited' => 30, 'voted' => 12], $response->getData());
	}//end testDistributionReturnsTheCounts()

	/**
	 * Someone who is neither invited to the round nor its chair or secretary gets 403 and no counts.
	 *
	 * @return void
	 */
	public function testDistributionRefusesAnOutsider(): void {
		$this->participation->method('isInvited')->willReturn(false);
		$this->participation->expects(self::never())->method('distribution');
		$this->guard->method('requireChairOrSecretary')->willReturn(new \OCP\AppFramework\Http\JSONResponse(['message' => 'no'], Http::STATUS_FORBIDDEN));

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(signedIn: true)->distribution('r1')->getStatus());
	}//end testDistributionRefusesAnOutsider()

	/**
	 * A chair or secretary who is not on the invitation list still sees the counts.
	 *
	 * @return void
	 */
	public function testDistributionIsOpenToTheChairWhoIsNotInvited(): void {
		$this->participation->method('isInvited')->willReturn(false);
		$this->participation->method('distribution')->willReturn(['invited' => 3, 'voted' => 1]);
		$this->guard->method('requireChairOrSecretary')->willReturn(null);

		self::assertSame(['invited' => 3, 'voted' => 1], $this->controller(signedIn: true)->distribution('r1')->getData());
	}//end testDistributionIsOpenToTheChairWhoIsNotInvited()

	/**
	 * An invited member is not asked for a chair role.
	 *
	 * @return void
	 */
	public function testAnInvitedMemberNeedsNoChairRole(): void {
		$this->participation->expects(self::once())->method('isInvited')->with('r1', 'alice')->willReturn(true);
		$this->participation->method('distribution')->willReturn(['invited' => 3, 'voted' => 1]);
		$this->guard->expects(self::never())->method('requireChairOrSecretary');

		self::assertSame(Http::STATUS_OK, $this->controller(signedIn: true)->distribution('r1')->getStatus());
	}//end testAnInvitedMemberNeedsNoChairRole()

	/**
	 * Without a session neither action reads or sends anything.
	 *
	 * @return void
	 */
	public function testAnonymousCallersAreRefused(): void {
		$this->participation->expects(self::never())->method('distribution');
		$this->participation->expects(self::never())->method('remind');
		$controller = $this->controller(signedIn: false);

		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->distribution('r1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->remind('r1')->getStatus());
	}//end testAnonymousCallersAreRefused()

	/**
	 * A round that does not exist answers 404 on both routes.
	 *
	 * @return void
	 */
	public function testAnUnknownRoundAnswers404(): void {
		$this->participation->method('distribution')->willReturn(null);
		$this->participation->method('remind')->willReturn(null);
		$this->guard->method('requireChairOrSecretary')->willReturn(null);
		$controller = $this->controller(signedIn: true);

		self::assertSame(Http::STATUS_NOT_FOUND, $controller->distribution('r1')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->remind('r1')->getStatus());
	}//end testAnUnknownRoundAnswers404()

	/**
	 * A member who is not chair or secretary gets 403 and nobody is reminded.
	 *
	 * @return void
	 */
	public function testAMemberCannotTriggerAReminder(): void {
		$this->guard->method('resolveMeetingIdFromVotingRound')->willReturn('m1');
		$this->guard->method('requireChairOrSecretary')->with(meetingId: 'm1')->willReturn(
			new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN)
		);
		$this->participation->expects(self::never())->method('remind');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(signedIn: true)->remind('r1')->getStatus());
	}//end testAMemberCannotTriggerAReminder()

	/**
	 * The chair or secretary sends the reminder and is told how many members got it.
	 *
	 * @return void
	 */
	public function testTheChairRemindsAndSeesTheCount(): void {
		$this->guard->method('resolveMeetingIdFromVotingRound')->willReturn('m1');
		$this->guard->method('requireChairOrSecretary')->willReturn(null);
		$this->participation->expects(self::once())->method('remind')->with(votingRoundId: 'r1')->willReturn(12);

		$response = $this->controller(signedIn: true)->remind('r1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['reminded' => 12], $response->getData());
	}//end testTheChairRemindsAndSeesTheCount()

	/**
	 * Both actions are open to non-admins, and the reminder is rate limited.
	 *
	 * @return void
	 */
	public function testActionAttributes(): void {
		$reflection = new \ReflectionClass(VotingRoundParticipationController::class);

		foreach (['distribution', 'remind'] as $method) {
			self::assertNotEmpty($reflection->getMethod($method)->getAttributes(NoAdminRequired::class), $method . ' needs #[NoAdminRequired]');
		}

		self::assertNotEmpty($reflection->getMethod('remind')->getAttributes(UserRateLimit::class));
	}//end testActionAttributes()
}//end class
