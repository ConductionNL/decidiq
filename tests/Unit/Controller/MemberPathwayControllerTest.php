<?php

/**
 * Unit tests for MemberPathwayController: the per-record access check runs
 * before any group is touched.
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
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\MemberPathwayController;
use OCA\Decidiq\Service\InductionPackService;
use OCA\Decidiq\Service\OnboardingProvisioningService;
use OCA\Decidiq\Service\Pathway\PathwayResult;
use OCA\Decidiq\Service\Pathway\PathwayStaffGuard;
use OCA\Decidiq\Service\RosterTurnoverService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MemberPathwayController.
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 */
#[CoversClass(MemberPathwayController::class)]
#[UsesClass(PathwayResult::class)]
class MemberPathwayControllerTest extends TestCase {

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The access guard.
	 *
	 * @var PathwayStaffGuard&MockObject
	 */
	private PathwayStaffGuard&MockObject $guard;

	/**
	 * The provisioning service.
	 *
	 * @var OnboardingProvisioningService&MockObject
	 */
	private OnboardingProvisioningService&MockObject $provisioning;

	/**
	 * The induction pack service.
	 *
	 * @var InductionPackService&MockObject
	 */
	private InductionPackService&MockObject $inductionPack;

	/**
	 * The turnover service.
	 *
	 * @var RosterTurnoverService&MockObject
	 */
	private RosterTurnoverService&MockObject $turnover;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->session      = $this->createMock(IUserSession::class);
		$this->guard        = $this->createMock(PathwayStaffGuard::class);
		$this->provisioning  = $this->createMock(OnboardingProvisioningService::class);
		$this->inductionPack = $this->createMock(InductionPackService::class);
		$this->turnover      = $this->createMock(RosterTurnoverService::class);
		$this->request       = $this->createMock(IRequest::class);
	}//end setUp()

	/**
	 * A permitted caller gets the service's outcome and status.
	 *
	 * @return void
	 */
	public function testAPermittedCallerAssignsGroups(): void {
		$this->signIn(uid: 'griffier');
		$this->provisioning->method('bodyOf')->with('member-onboarding', 'onb-1')->willReturn('body-1');
		$this->guard->expects($this->once())->method('mayManage')->with('griffier', 'body-1')->willReturn(true);
		$this->provisioning->expects($this->once())->method('provision')->with('onb-1', 'griffier')
			->willReturn(PathwayResult::done(message: 'The groups have been assigned.', details: ['groups' => ['council']]));

		$response = $this->controller()->assignGroups(id: 'onb-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['outcome' => 'done', 'message' => 'The groups have been assigned.', 'groups' => ['council']],
			$response->getData()
		);
	}//end testAPermittedCallerAssignsGroups()

	/**
	 * A caller who may not manage the body is refused and nothing runs.
	 *
	 * @return void
	 */
	public function testACallerOutsideTheSecretariatIsRefused(): void {
		$this->signIn(uid: 'member');
		$this->provisioning->method('bodyOf')->willReturn('body-1');
		$this->guard->method('mayManage')->willReturn(false);
		$this->provisioning->expects($this->never())->method('provision');
		$this->provisioning->expects($this->never())->method('revoke');

		$this->assertSame(403, $this->controller()->assignGroups(id: 'onb-1')->getStatus());
		$this->assertSame(403, $this->controller()->revokeGroups(id: 'off-1')->getStatus());
	}//end testACallerOutsideTheSecretariatIsRefused()

	/**
	 * A permitted caller delivers the pack; a refused one never reaches it.
	 *
	 * @return void
	 */
	public function testTheInductionPackIsDeliveredOnlyForAPermittedCaller(): void {
		$this->signIn(uid: 'griffier');
		$this->provisioning->method('bodyOf')->with('member-onboarding', 'onb-1')->willReturn('body-1');
		$this->guard->method('mayManage')->willReturnOnConsecutiveCalls(true, false);
		$this->inductionPack->expects($this->once())->method('deliver')->with('onb-1', 'griffier')
			->willReturn(PathwayResult::done(message: 'Delivered 2 item(s) to /Welcome.', details: ['folder' => '/Welcome']));

		$first  = $this->controller()->deliverInductionPack(id: 'onb-1');
		$second = $this->controller()->deliverInductionPack(id: 'onb-1');

		$this->assertSame(200, $first->getStatus());
		$this->assertSame('/Welcome', $first->getData()['folder']);
		$this->assertSame(403, $second->getStatus());
	}//end testTheInductionPackIsDeliveredOnlyForAPermittedCaller()

	/**
	 * An unknown record answers 404 without the access check.
	 *
	 * @return void
	 */
	public function testAnUnknownRecordAnswersNotFound(): void {
		$this->signIn(uid: 'griffier');
		$this->provisioning->method('bodyOf')->with('member-offboarding', 'nope')->willReturn(null);
		$this->guard->expects($this->never())->method('mayManage');

		$this->assertSame(404, $this->controller()->revokeGroups(id: 'nope')->getStatus());
	}//end testAnUnknownRecordAnswersNotFound()

	/**
	 * A failed revocation reaches the caller as an error, not as success.
	 *
	 * @return void
	 */
	public function testAFailedRevocationIsReportedAsAnError(): void {
		$this->signIn(uid: 'griffier');
		$this->provisioning->method('bodyOf')->willReturn('body-1');
		$this->guard->method('mayManage')->willReturn(true);
		$this->provisioning->method('revoke')->with('off-1', 'griffier')
			->willReturn(PathwayResult::failed(message: 'The member is still in: council. The step stays open.'));

		$response = $this->controller()->revokeGroups(id: 'off-1');

		$this->assertSame(502, $response->getStatus());
		$this->assertSame('failed', $response->getData()['outcome']);
	}//end testAFailedRevocationIsReportedAsAnError()

	/**
	 * Without a session nothing is looked up.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->provisioning->expects($this->never())->method('bodyOf');

		$this->assertSame(401, $this->controller()->assignGroups(id: 'onb-1')->getStatus());
	}//end testAnAnonymousCallerIsRefused()

	/**
	 * The suggestions run for a permitted caller; an unknown body answers
	 * 404 and a caller outside the secretariat 403, both before any read.
	 *
	 * @return void
	 */
	public function testTurnoverSuggestionsAreGuardedPerBody(): void {
		$this->signIn(uid: 'griffier');
		$this->turnover->method('bodyExists')->willReturnCallback(static fn (string $id): bool => $id !== 'nope');
		$this->guard->method('mayManage')->willReturnCallback(static fn (string $uid, string $body): bool => $body === 'body-1');
		$this->request->method('getParam')->with('rows')->willReturn([['email' => 'eva@example.org']]);
		$this->turnover->expects($this->once())->method('suggest')->with('body-1', [['email' => 'eva@example.org']])
			->willReturn(['joining' => [], 'leaving' => [], 'ignored' => []]);

		$this->assertSame(200, $this->controller()->turnoverSuggestions(bodyId: 'body-1')->getStatus());
		$this->assertSame(404, $this->controller()->turnoverSuggestions(bodyId: 'nope')->getStatus());
		$this->assertSame(403, $this->controller()->turnoverSuggestions(bodyId: 'body-2')->getStatus());
	}//end testTurnoverSuggestionsAreGuardedPerBody()

	/**
	 * Confirmation passes the selection through and answers 422 on a bad request.
	 *
	 * @return void
	 */
	public function testConfirmTurnoverPassesTheSelectionAndRejectsBadInput(): void {
		$this->signIn(uid: 'griffier');
		$this->turnover->method('bodyExists')->willReturn(true);
		$this->guard->method('mayManage')->willReturn(true);
		$params = ['rows' => [], 'joining' => ['email:eva@example.org', 7], 'leaving' => [], 'batch' => 'intake', 'endDate' => '', 'endReason' => ''];
		$this->request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default));
		$this->turnover->expects($this->exactly(2))->method('confirm')
			->with(
				'body-1',
				['rows' => [], 'joining' => ['email:eva@example.org'], 'leaving' => [], 'batch' => 'intake', 'endDate' => '', 'endReason' => '']
			)
			->willReturnOnConsecutiveCalls(
				['onboardings' => ['o-1'], 'offboardings' => [], 'rejected' => []],
				$this->throwException(new \InvalidArgumentException('A batch label is required.'))
			);

		$ok = $this->controller()->confirmTurnover(bodyId: 'body-1');
		$this->assertSame(200, $ok->getStatus());
		$this->assertSame(['o-1'], $ok->getData()['onboardings']);

		$bad = $this->controller()->confirmTurnover(bodyId: 'body-1');
		$this->assertSame(422, $bad->getStatus());
		$this->assertSame('A batch label is required.', $bad->getData()['message']);
	}//end testConfirmTurnoverPassesTheSelectionAndRejectsBadInput()

	/**
	 * Suggestions without a rows list answer 422 and suggest nothing.
	 *
	 * @return void
	 */
	public function testTurnoverSuggestionsWithoutRowsAnswer422(): void {
		$this->signIn(uid: 'griffier');
		$this->turnover->method('bodyExists')->willReturn(true);
		$this->guard->method('mayManage')->willReturn(true);
		$this->request->method('getParam')->with('rows')->willReturn('not a list');
		$this->turnover->expects($this->never())->method('suggest');

		$response = $this->controller()->turnoverSuggestions(bodyId: 'body-1');

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['message' => 'rows must be a list.'], $response->getData());
	}//end testTurnoverSuggestionsWithoutRowsAnswer422()

	/**
	 * Confirmation is refused for a caller outside the secretariat and for
	 * a selection that is not a list, before anything is confirmed.
	 *
	 * @return void
	 */
	public function testConfirmTurnoverRefusesBeforeConfirming(): void {
		$this->signIn(uid: 'griffier');
		$this->turnover->method('bodyExists')->willReturn(true);
		$this->guard->method('mayManage')->willReturnCallback(static fn (string $uid, string $body): bool => $body === 'body-1');
		$params = ['rows' => [], 'joining' => 'eva', 'leaving' => []];
		$this->request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default));
		$this->turnover->expects($this->never())->method('confirm');

		$this->assertSame(403, $this->controller()->confirmTurnover(bodyId: 'body-2')->getStatus());
		$bad = $this->controller()->confirmTurnover(bodyId: 'body-1');
		$this->assertSame(422, $bad->getStatus());
		$this->assertSame(['message' => 'rows, joining and leaving must be lists.'], $bad->getData());
	}//end testConfirmTurnoverRefusesBeforeConfirming()

	/**
	 * An anonymous caller is refused the body actions before the body is looked up.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefusedTheBodyActions(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->turnover->expects($this->never())->method('bodyExists');

		$response = $this->controller()->turnoverSuggestions(bodyId: 'body-1');
		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['message' => 'Not signed in.'], $response->getData());
	}//end testAnAnonymousCallerIsRefusedTheBodyActions()

	/**
	 * Sign a user in.
	 *
	 * @param string $uid The uid.
	 *
	 * @return void
	 */
	private function signIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * The controller under test.
	 *
	 * @return MemberPathwayController
	 */
	private function controller(): MemberPathwayController {
		return new MemberPathwayController(
			request: $this->request,
			userSession: $this->session,
			guard: $this->guard,
			provisioning: $this->provisioning,
			inductionPack: $this->inductionPack,
			turnover: $this->turnover,
		);
	}//end controller()

}//end class
