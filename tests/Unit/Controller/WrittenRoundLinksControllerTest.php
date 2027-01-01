<?php

/**
 * Unit tests for WrittenRoundLinksController: the opener's answer-link list over HTTP.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\WrittenRoundLinksController;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Service\WrittenRoundLinkList;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WrittenRoundLinksController::class)]
#[AllowMockObjectsWithoutExpectations]
class WrittenRoundLinksControllerTest extends TestCase {

	/**
	 * The controller with a list service and an optional signed-in user.
	 *
	 * @param WrittenRoundLinkList $links  The list service.
	 * @param string|null          $userId The signed-in user, or null for none.
	 *
	 * @return WrittenRoundLinksController
	 */
	private function controller(WrittenRoundLinkList $links, ?string $userId='jan'): WrittenRoundLinksController {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$session->method('getUser')->willReturn($user);

		return new WrittenRoundLinksController(request: $this->createMock(IRequest::class), links: $links, userSession: $session);
	}//end controller()

	public function testTheSignatoryGetsTheList(): void {
		$list  = ['roundId' => 'r-1', 'open' => true, 'links' => [['userId' => 'mark']]];
		$links = $this->createMock(WrittenRoundLinkList::class);
		$links->expects($this->once())->method('forSignatory')->with('r-1', 'jan')->willReturn($list);

		$response = $this->controller(links: $links)->index(id: 'r-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($list, $response->getData());
	}//end testTheSignatoryGetsTheList()

	public function testSomeoneElseIsRefused(): void {
		$links = $this->createMock(WrittenRoundLinkList::class);
		$links->method('forSignatory')->willThrowException(new AccessDeniedException(message: 'no'));

		$response = $this->controller(links: $links, userId: 'mark')->index(id: 'r-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertArrayNotHasKey('links', $response->getData());
	}//end testSomeoneElseIsRefused()

	public function testAnUnknownRoundIsNotFound(): void {
		$links = $this->createMock(WrittenRoundLinkList::class);
		$links->method('forSignatory')->willReturn(null);

		$this->assertSame(404, $this->controller(links: $links)->index(id: 'r-404')->getStatus());
	}//end testAnUnknownRoundIsNotFound()

	public function testSignedOutIsUnauthorised(): void {
		$links = $this->createMock(WrittenRoundLinkList::class);
		$links->expects($this->never())->method('forSignatory');

		$this->assertSame(401, $this->controller(links: $links, userId: null)->index(id: 'r-1')->getStatus());
	}//end testSignedOutIsUnauthorised()
}//end class
