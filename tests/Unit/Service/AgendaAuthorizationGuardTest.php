<?php

/**
 * Unit tests for AgendaAuthorizationGuard: who may manage a meeting's agenda,
 * by meeting or by agenda item.
 *
 * @spec openspec/specs/agenda-management/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaAuthorizationGuard;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\AgendaAuthorizationGuard::class)]
class AgendaAuthorizationGuardTest extends TestCase {

	/**
	 * A guard for a signed-in user (or nobody) with the given admin and role answers.
	 *
	 * @param string|null                $uid     The signed-in user.
	 * @param bool                       $admin   Whether they are an admin.
	 * @param bool                       $chair   Whether they chair the meeting.
	 * @param ObjectEntityInterface|null $item    The agenda item find() answers.
	 * @param string|null                $meeting The meeting the role must be checked on, if any.
	 *
	 * @return AgendaAuthorizationGuard The guard.
	 */
	private function guard(?string $uid, bool $admin = false, bool $chair = false, ?ObjectEntityInterface $item = null, ?string $meeting = null): AgendaAuthorizationGuard {
		$session = $this->createMock(IUserSession::class);
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		$resolver = $this->createMock(ParticipantResolver::class);
		$roles    = $resolver->method('hasRole');
		if ($meeting !== null) {
			$roles->with($meeting, (string)$uid, ['chair', 'secretary']);
		}

		$roles->willReturn($chair);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($item);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:' . $text);

		return new AgendaAuthorizationGuard($objects, $session, $groups, $resolver, $l10n);
	}//end guard()

	public function testNobodySignedInIsUnauthorised(): void {
		$response = $this->guard(uid: null)->requireChairOrAdmin('m-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['message' => 'Authentication required'], $response->getData());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->guard(uid: null)->requireUser()->getStatus());
		$this->assertNull($this->guard(uid: 'anna')->requireUser());
	}//end testNobodySignedInIsUnauthorised()

	public function testAnAdminOrTheChairMayManageAndOthersMayNot(): void {
		$this->assertNull($this->guard(uid: 'admin', admin: true)->requireChairOrAdmin('m-1'));
		$this->assertNull($this->guard(uid: 'anna', chair: true, meeting: 'm-1')->requireChairOrAdmin('m-1'));

		$denied = $this->guard(uid: 'bert')->requireChairOrAdmin('m-1');
		$this->assertSame(Http::STATUS_FORBIDDEN, $denied->getStatus());
		$this->assertSame(['message' => 'NL:Chair or secretary role required for this meeting'], $denied->getData());
	}//end testAnAdminOrTheChairMayManageAndOthersMayNot()

	public function testAMissingAgendaItemIsNotFound(): void {
		$response = $this->guard(uid: 'anna', admin: true)->requireChairOrAdminForAgendaItem('ai-9');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'NL:Agenda item not found.'], $response->getData());
	}//end testAMissingAgendaItemIsNotFound()

	public function testAnItemWithoutAMeetingRelationIsRefused(): void {
		$response = $this->guard(uid: 'anna', admin: true, item: new ObjectEntity())->requireChairOrAdminForAgendaItem('ai-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['message' => 'Could not resolve meeting for authorization.'], $response->getData());
	}//end testAnItemWithoutAMeetingRelationIsRefused()

	public function testAnItemsMeetingDecidesWhoMayManageIt(): void {
		$item = new ObjectEntity();
		$item->setObject(['title' => 'Opening', 'meeting' => 'm-7']);

		$this->assertNull($this->guard(uid: 'anna', chair: true, item: $item, meeting: 'm-7')->requireChairOrAdminForAgendaItem('ai-1'));
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->guard(uid: 'bert', item: $item, meeting: 'm-7')->requireChairOrAdminForAgendaItem('ai-1')->getStatus());
	}//end testAnItemsMeetingDecidesWhoMayManageIt()

	public function testAMeetingOnlyRecordedAsARelationStillDecides(): void {
		$item = new ObjectEntity();
		$item->setObject(['title' => 'Opening']);
		$item->setRelations(['meeting' => 'm-7']);

		$this->assertNull($this->guard(uid: 'anna', chair: true, item: $item, meeting: 'm-7')->requireChairOrAdminForAgendaItem('ai-1'));
	}//end testAMeetingOnlyRecordedAsARelationStillDecides()

	public function testAnExpandedMeetingReferenceIsReadById(): void {
		$item = new ObjectEntity();
		$item->setObject(['meeting' => ['id' => 'm-7', 'title' => 'Raad']]);

		$this->assertNull($this->guard(uid: 'anna', chair: true, item: $item, meeting: 'm-7')->requireChairOrAdminForAgendaItem('ai-1'));
	}//end testAnExpandedMeetingReferenceIsReadById()
}//end class
