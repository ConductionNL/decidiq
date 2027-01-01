<?php

/**
 * Agenda Item Submission Controller Test
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\AgendaItemSubmissionController;
use OCA\Decidiq\Service\AgendaItemSubmissions;
use OCA\Decidiq\Service\AgendaSubmissionRequest;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The routes answer the service's verdict for the signed-in caller, 401 without one and 500 on a failure.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
#[CoversClass(AgendaItemSubmissionController::class)]
#[UsesClass(AgendaSubmissionRequest::class)]
class AgendaItemSubmissionControllerTest extends TestCase {

	/**
	 * Without a signed-in user nothing reaches the service.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s4-someone-outside-the-body
	 */
	public function testASignedOutCallerIsRefused(): void {
		$submissions = $this->createMock(AgendaItemSubmissions::class);
		$submissions->expects($this->never())->method('add');
		$submissions->expects($this->never())->method('withdraw');

		$controller = $this->controller(submissions: $submissions, userId: null);

		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->create(meetingId: 'meeting-1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->destroy(meetingId: 'meeting-1', itemId: 'item-1')->getStatus());
	}//end testASignedOutCallerIsRefused()

	/**
	 * The caller's id and the request body go to the service; its status and body come back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#scenario-req-bld-008-s1-a-member-adds-an-item-directly
	 */
	public function testTheServiceVerdictIsAnswered(): void {
		$submissions = $this->createMock(AgendaItemSubmissions::class);
		$submissions->expects($this->once())->method('add')
			->with(
				$this->callback(static fn (AgendaSubmissionRequest $request): bool => $request->meetingId === 'meeting-1' && $request->userId === 'anna'),
				['title' => 'Office lease renewal']
			)
			->willReturn(['status' => Http::STATUS_CREATED, 'body' => ['id' => 'item-9']]);
		$submissions->expects($this->once())->method('withdraw')
			->with(
				$this->callback(static fn (AgendaSubmissionRequest $request): bool => $request->meetingId === 'meeting-1' && $request->userId === 'anna'),
				'item-9'
			)
			->willReturn(['status' => Http::STATUS_FORBIDDEN, 'body' => ['message' => AgendaItemSubmissions::STARTED_MESSAGE]]);

		$controller = $this->controller(submissions: $submissions, userId: 'anna');

		$created = $controller->create(meetingId: 'meeting-1');
		self::assertSame(Http::STATUS_CREATED, $created->getStatus());
		self::assertSame(['id' => 'item-9'], $created->getData());

		$refused = $controller->destroy(meetingId: 'meeting-1', itemId: 'item-9');
		self::assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());
		self::assertSame(['message' => AgendaItemSubmissions::STARTED_MESSAGE], $refused->getData());
	}//end testTheServiceVerdictIsAnswered()

	/**
	 * A failure in the service answers 500 without its details.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function testAFailureHidesItsDetails(): void {
		$submissions = $this->createStub(AgendaItemSubmissions::class);
		$submissions->method('add')->willThrowException(new RuntimeException('database password in here'));

		$response = $this->controller(submissions: $submissions, userId: 'anna')->create(meetingId: 'meeting-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['message' => 'An internal error occurred.'], $response->getData());
	}//end testAFailureHidesItsDetails()

	/**
	 * The controller with a request body, a session and the service.
	 *
	 * @param AgendaItemSubmissions $submissions The service.
	 * @param string|null           $userId      The signed-in user, or null.
	 *
	 * @return AgendaItemSubmissionController
	 */
	private function controller(AgendaItemSubmissions $submissions, ?string $userId): AgendaItemSubmissionController {
		$request = $this->createStub(IRequest::class);
		$request->method('getParams')->willReturn(['title' => 'Office lease renewal']);

		$user = null;
		if ($userId !== null) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new AgendaItemSubmissionController(
			request: $request,
			submissions: $submissions,
			userSession: $session,
			logger: $this->createStub(LoggerInterface::class)
		);
	}//end controller()
}//end class
