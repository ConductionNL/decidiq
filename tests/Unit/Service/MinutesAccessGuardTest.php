<?php

/**
 * Unit tests for MinutesAccessGuard.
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

use OCA\Decidiq\Service\MinutesAccessGuard;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Who may manage, or suggest corrections to, a minutes record.
 */
#[CoversClass(\OCA\Decidiq\Service\MinutesAccessGuard::class)]
class MinutesAccessGuardTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The participant resolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $resolver;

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
	 * @var MinutesAccessGuard
	 */
	private MinutesAccessGuard $guard;

	/**
	 * Build the guard.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects  = $this->createMock(ObjectServiceInterface::class);
		$this->resolver = $this->createMock(ParticipantResolver::class);
		$this->session  = $this->createMock(IUserSession::class);
		$this->groups   = $this->createMock(IGroupManager::class);
		$this->guard    = new MinutesAccessGuard(
			objectService: $this->objects,
			participantResolver: $this->resolver,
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
	 * Let find() return minutes with the given data, or nothing.
	 *
	 * @param array<string,mixed>|null $data The minutes data.
	 *
	 * @return void
	 */
	private function minutes(?array $data): void {
		$entity = null;
		if ($data !== null) {
			$entity = $this->createMock(ObjectEntity::class);
			$entity->method('jsonSerialize')->willReturn($data);
		}

		$this->objects->method('find')->willReturn($entity);
	}//end minutes()

	/**
	 * Missing minutes are the caller's 404, not this guard's 403.
	 *
	 * @return void
	 */
	public function testChairCheckPassesMissingMinutes(): void {
		$this->signIn('ann');
		$this->minutes(null);
		$this->resolver->expects(self::never())->method('hasRole');

		$this->assertNull($this->guard->requireChairOrAdmin('min-1'));
	}//end testChairCheckPassesMissingMinutes()

	/**
	 * Minutes without a meeting are forbidden.
	 *
	 * @return void
	 */
	public function testChairCheckForbidsMinutesWithoutMeeting(): void {
		$this->signIn('ann');
		$this->minutes(['meeting' => ['id' => '']]);

		$response = $this->guard->requireChairOrAdmin('min-1');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'Forbidden: could not resolve meeting for authorisation.'], $response->getData());
	}//end testChairCheckForbidsMinutesWithoutMeeting()

	/**
	 * A chair or secretary of the minutes' meeting passes.
	 *
	 * @return void
	 */
	public function testChairCheckPassesChair(): void {
		$this->signIn('ann');
		$this->minutes(['relations' => ['meeting' => 'm-1']]);
		$this->resolver->expects(self::once())->method('hasRole')
			->with('m-1', 'ann', ['chair', 'secretary'])
			->willReturn(true);

		$this->assertNull($this->guard->requireChairOrAdmin('min-1'));
	}//end testChairCheckPassesChair()

	/**
	 * Without a session the participant check answers 401.
	 *
	 * @return void
	 */
	public function testParticipantCheckRequiresSession(): void {
		$this->signIn(null);
		$this->objects->expects(self::never())->method('find');

		$response = $this->guard->requireParticipant('min-1');

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['message' => 'Unauthenticated.'], $response->getData());
	}//end testParticipantCheckRequiresSession()

	/**
	 * An unknown minutes id resolves to no meeting.
	 *
	 * @return void
	 */
	public function testResolveMeetingIdOfMissingMinutes(): void {
		$this->minutes(null);

		$this->assertNull($this->guard->resolveMeetingId('min-1'));
	}//end testResolveMeetingIdOfMissingMinutes()

	/**
	 * A meeting reference that is not a usable string resolves to no meeting.
	 *
	 * @return void
	 */
	public function testResolveMeetingIdOfNonStringReference(): void {
		$this->minutes(['meeting' => 42]);

		$this->assertNull($this->guard->resolveMeetingId('min-1'));
	}//end testResolveMeetingIdOfNonStringReference()

}//end class
