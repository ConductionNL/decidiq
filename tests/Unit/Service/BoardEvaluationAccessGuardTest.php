<?php

/**
 * Unit tests for BoardEvaluationAccessGuard.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BoardEvaluationAccessGuard;
use OCA\Decidiq\Service\ParticipantUuidLookup;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unauthenticated callers, admins and missing evaluations.
 */
#[CoversClass(\OCA\Decidiq\Service\BoardEvaluationAccessGuard::class)]
class BoardEvaluationAccessGuardTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The participant lookup.
	 *
	 * @var ParticipantUuidLookup&MockObject
	 */
	private ParticipantUuidLookup&MockObject $participants;

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * Guard under test.
	 *
	 * @var BoardEvaluationAccessGuard
	 */
	private BoardEvaluationAccessGuard $guard;

	/**
	 * Build the guard.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects      = $this->createMock(ObjectServiceInterface::class);
		$this->participants = $this->createMock(ParticipantUuidLookup::class);
		$this->session      = $this->createMock(IUserSession::class);
		$this->groups       = $this->createMock(IGroupManager::class);
		$this->guard        = new BoardEvaluationAccessGuard(
			objectService: $this->objects,
			participants: $this->participants,
			userSession: $this->session,
			groupManager: $this->groups
		);
	}//end setUp()

	/**
	 * Sign the given user in (or nobody).
	 *
	 * @param string|null $uid The uid.
	 *
	 * @return void
	 */
	private function signIn(?string $uid): void {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * Without a session both checks answer 401.
	 *
	 * @return void
	 */
	public function testUnauthenticated(): void {
		$this->signIn(null);
		$this->objects->expects(self::never())->method('find');

		foreach ([$this->guard->requireChairOrSecretary('e-1'), $this->guard->requireBodyMember('e-1')] as $response) {
			$this->assertSame(401, $response->getStatus());
			$this->assertSame(['message' => 'Unauthenticated.'], $response->getData());
		}
	}//end testUnauthenticated()

	/**
	 * An admin passes the member check without a lookup.
	 *
	 * @return void
	 */
	public function testAdminIsABodyMember(): void {
		$this->signIn('root');
		$this->groups->method('isAdmin')->with('root')->willReturn(true);
		$this->objects->expects(self::never())->method('find');

		$this->assertNull($this->guard->requireBodyMember('e-1'));
	}//end testAdminIsABodyMember()

	/**
	 * A blank, unknown or null-answered evaluation is the action's 404, so both checks pass it.
	 *
	 * @return void
	 */
	public function testMissingEvaluationIsLeftToTheAction(): void {
		$this->signIn('ann');
		$this->groups->method('isAdmin')->willReturn(false);
		$this->objects->expects(self::exactly(2))->method('find')->willReturnCallback(
			static function (string $id): ?ObjectEntity {
				if ($id === 'unknown') {
					throw new DoesNotExistException('no such evaluation');
				}

				return null;
			}
		);
		$this->participants->expects(self::never())->method('forNextcloudUserInBody');

		$this->assertNull($this->guard->requireChairOrSecretary(''));
		$this->assertNull($this->guard->requireChairOrSecretary('unknown'));
		$this->assertNull($this->guard->requireBodyMember('gone'));
	}//end testMissingEvaluationIsLeftToTheAction()

	/**
	 * A secretary passes; a stranger to an evaluation without a body is forbidden.
	 *
	 * @return void
	 */
	public function testSecretaryPassesStrangerIsForbidden(): void {
		$this->signIn('ann');
		$this->groups->method('isAdmin')->willReturn(false);
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['secretaryUserId' => 'ann', 'chairUserId' => '']);
		$other = $this->createMock(ObjectEntity::class);
		$other->method('jsonSerialize')->willReturn(['chairUserId' => 'bob']);
		$this->objects->method('find')->willReturnOnConsecutiveCalls($entity, $other);
		$this->participants->expects(self::never())->method('forNextcloudUserInBody');

		$this->assertNull($this->guard->requireBodyMember('e-1'));
		$response = $this->guard->requireBodyMember('e-2');
		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'Forbidden: membership of the evaluating body required.'], $response->getData());
	}//end testSecretaryPassesStrangerIsForbidden()

}//end class
