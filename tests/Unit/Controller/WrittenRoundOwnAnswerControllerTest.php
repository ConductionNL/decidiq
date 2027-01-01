<?php

/**
 * Tests for WrittenRoundOwnAnswerController.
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
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\WrittenRoundOwnAnswerController;
use OCA\Decidiq\Service\WrittenRoundOwnAnswer;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WrittenRoundOwnAnswerController::class)]
#[AllowMockObjectsWithoutExpectations]
class WrittenRoundOwnAnswerControllerTest extends TestCase {

	/**
	 * The controller with an answer service and an optional signed-in user.
	 *
	 * @param WrittenRoundOwnAnswer $ownAnswer The answer service.
	 * @param string|null           $userId    The signed-in user, or null for none.
	 *
	 * @return WrittenRoundOwnAnswerController
	 */
	private function controller(WrittenRoundOwnAnswer $ownAnswer, ?string $userId='mark'): WrittenRoundOwnAnswerController {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$session->method('getUser')->willReturn($user);

		return new WrittenRoundOwnAnswerController(request: $this->createMock(IRequest::class), ownAnswer: $ownAnswer, userSession: $session);
	}//end controller()

	public function testTheMemberReadsTheirOwnAnswerState(): void {
		$state     = ['open' => true, 'inElectorate' => true, 'answered' => false, 'answer' => null, 'deadline' => '2026-03-13T16:00:00+00:00'];
		$ownAnswer = $this->createMock(WrittenRoundOwnAnswer::class);
		$ownAnswer->expects($this->once())->method('stateFor')->with('d-lease', 'mark')->willReturn($state);

		$response = $this->controller(ownAnswer: $ownAnswer)->show(id: 'd-lease');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($state, $response->getData());
	}//end testTheMemberReadsTheirOwnAnswerState()

	public function testSignedOutIsUnauthorised(): void {
		$ownAnswer = $this->createMock(WrittenRoundOwnAnswer::class);
		$ownAnswer->expects($this->never())->method('stateFor');

		$this->assertSame(401, $this->controller(ownAnswer: $ownAnswer, userId: null)->show(id: 'd-lease')->getStatus());
	}//end testSignedOutIsUnauthorised()
}//end class
