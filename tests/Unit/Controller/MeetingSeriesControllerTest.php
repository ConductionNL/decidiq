<?php

/**
 * Unit tests for MeetingSeriesController: who may change or cancel a series,
 * and how results become responses.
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
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\MeetingSeriesController;
use OCA\Decidiq\Kernel\Contracts\MeetingRoleGateInterface;
use OCA\Decidiq\Service\MeetingSeriesChange;
use OCA\Decidiq\Service\MeetingSeriesMaintenance;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Gates and responses of the series routes.
 *
 * @covers \OCA\Decidiq\Controller\MeetingSeriesController
 * @uses \OCA\Decidiq\Service\MeetingSeriesChange
 *
 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md
 */
final class MeetingSeriesControllerTest extends TestCase {

	/**
	 * The maintenance service double.
	 *
	 * @var MeetingSeriesMaintenance&MockObject
	 */
	private MeetingSeriesMaintenance&MockObject $maintenance;

	/**
	 * Set up the service double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->maintenance = $this->createMock(MeetingSeriesMaintenance::class);
	}//end setUp()

	/**
	 * A controller for the given user (null: nobody signed in) and gate answer.
	 *
	 * @param string|null          $uid       The signed-in user.
	 * @param bool                 $chair     Whether the role gate lets the user through.
	 * @param array<string, mixed> $params    Request parameters.
	 *
	 * @return MeetingSeriesController
	 */
	private function controller(?string $uid, bool $chair = true, array $params = []): MeetingSeriesController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$gate = $this->createMock(MeetingRoleGateInterface::class);
		$gate->method('isChairOrSecretary')->willReturn($chair);

		return new MeetingSeriesController($request, $this->maintenance, $session, $gate);
	}//end controller()

	/**
	 * Changing or cancelling a series needs a user who is chair or secretary.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-003-edit-the-series-template
	 */
	public function testOnlyTheChairOrSecretaryChangesOrCancelsASeries(): void {
		$this->maintenance->expects($this->never())->method('changePattern');
		$this->maintenance->expects($this->never())->method('cancelSeries');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(uid: null)->update(id: 'm1')->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(uid: null)->destroy(id: 'm1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller(uid: 'member', chair: false)->update(id: 'm1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller(uid: 'member', chair: false)->destroy(id: 'm1')->getStatus());
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $this->controller(uid: 'secretary')->update(id: 'm1')->getStatus(), 'A change needs a pattern.');
	}//end testOnlyTheChairOrSecretaryChangesOrCancelsASeries()

	/**
	 * A change and a cancel pass the user and the meeting to the service and
	 * answer 200 on success, 422 on a refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-005-delete-a-meeting-series
	 */
	public function testTheServiceResultBecomesTheResponse(): void {
		$pattern = ['frequency' => 'weekly', 'interval' => 2, 'until' => '2026-12-31'];
		$this->maintenance->expects($this->once())->method('changePattern')
			->with($this->callback(static fn (MeetingSeriesChange $change): bool => $change->meetingId === 'm1' && $change->pattern === $pattern && $change->actor === 'secretary'))
			->willReturn(['success' => true, 'series' => 's', 'kept' => 2, 'removed' => 6, 'created' => 16, 'message' => 'ok']);
		$this->maintenance->expects($this->once())->method('cancelSeries')
			->with('m1', 'secretary')
			->willReturn(['success' => false, 'series' => 's', 'cancelled' => 5, 'kept' => 3, 'failed' => 1, 'message' => 'one failed']);

		$changed = $this->controller(uid: 'secretary', params: ['pattern' => $pattern])->update(id: 'm1');
		$this->assertSame(Http::STATUS_OK, $changed->getStatus());
		$this->assertSame(16, $changed->getData()['created']);

		$cancelled = $this->controller(uid: 'secretary')->destroy(id: 'm1');
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $cancelled->getStatus());
		$this->assertSame(1, $cancelled->getData()['failed']);
	}//end testTheServiceResultBecomesTheResponse()

	/**
	 * A request that names a standing agenda and no pattern goes to the standing agenda change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	public function testAStandingAgendaWithoutAPatternChangesTheStandingAgenda(): void {
		$this->maintenance->expects($this->never())->method('changePattern');
		$this->maintenance->expects($this->once())->method('changeStandingAgenda')
			->with($this->callback(static fn (MeetingSeriesChange $c): bool => $c->meetingId === 'm1' && $c->standingAgenda === 'tpl-weekly' && $c->actor === 'secretary'))
			->willReturn(['success' => true, 'series' => 's', 'updated' => 3, 'added' => 5, 'message' => 'ok']);

		$response = $this->controller(uid: 'secretary', params: ['standingAgenda' => 'tpl-weekly'])->update(id: 'm1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(5, $response->getData()['added']);
	}//end testAStandingAgendaWithoutAPatternChangesTheStandingAgenda()

	/**
	 * A request with both a pattern and a standing agenda saves the standing agenda, then changes the pattern.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	public function testAPatternWithAStandingAgendaSavesBoth(): void {
		$pattern = ['frequency' => 'weekly', 'interval' => 1, 'until' => '2026-12-31'];
		$order = [];
		$this->maintenance->expects($this->once())->method('changeStandingAgenda')
			->with($this->callback(static fn (MeetingSeriesChange $c): bool => $c->meetingId === 'm1' && $c->standingAgenda === 'tpl-weekly' && $c->actor === 'secretary'))
			->willReturnCallback(static function () use (&$order): array {
				$order[] = 'standing';
				return ['success' => true, 'series' => 's', 'updated' => 1, 'added' => 4, 'message' => 'ok'];
			});
		$this->maintenance->expects($this->once())->method('changePattern')
			->willReturnCallback(static function () use (&$order): array {
				$order[] = 'pattern';
				return ['success' => true, 'series' => 's', 'kept' => 1, 'removed' => 2, 'created' => 3, 'message' => 'ok'];
			});

		$response = $this->controller(uid: 'secretary', params: ['pattern' => $pattern, 'standingAgenda' => 'tpl-weekly'])->update(id: 'm1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(3, $response->getData()['created']);
		$this->assertSame(['standing', 'pattern'], $order);
	}//end testAPatternWithAStandingAgendaSavesBoth()

	/**
	 * A request that clears the standing agenda takes it off and changes no pattern.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-series/spec.md
	 */
	public function testClearingTheStandingAgendaTakesItOff(): void {
		$this->maintenance->expects($this->never())->method('changePattern');
		$this->maintenance->expects($this->never())->method('changeStandingAgenda');
		$this->maintenance->expects($this->once())->method('clearStandingAgenda')
			->with($this->callback(static fn (MeetingSeriesChange $c): bool => $c->meetingId === 'm1' && $c->actor === 'secretary'))
			->willReturn(['success' => true, 'series' => 's', 'updated' => 0, 'added' => 0, 'message' => 'ok']);

		$response = $this->controller(uid: 'secretary', params: ['clearStandingAgenda' => true])->update(id: 'm1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testClearingTheStandingAgendaTakesItOff()

	/**
	 * The grouped list needs a signed-in user and wraps the groups in `results`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/meeting-series-edit-group-delete/specs/meeting-series/spec.md#requirement-req-msr-004-list-meetings-grouped-by-series
	 */
	public function testTheGroupedListNeedsAUser(): void {
		$groups = [['series' => 'ab-delfland-2026', 'count' => 6, 'meetings' => []]];
		$this->maintenance->expects($this->once())->method('groupBySeries')->willReturn($groups);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(uid: null)->index()->getStatus());
		$this->assertSame(['results' => $groups], $this->controller(uid: 'member')->index()->getData());
	}//end testTheGroupedListNeedsAUser()
}//end class
