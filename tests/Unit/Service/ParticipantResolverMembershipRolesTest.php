<?php

/**
 * Unit tests for ParticipantResolver reading roles from the body's memberships.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BodyRosterReader;
use OCA\Decidiq\Service\MembershipRole;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A meeting's roles come from the active memberships of its body (REQ-GBD-014),
 * so a body built on the Members tab needs no participant rows.
 */
#[CoversClass(ParticipantResolver::class)]
#[UsesClass(BodyRosterReader::class)]
#[UsesClass(MembershipRole::class)]
class ParticipantResolverMembershipRolesTest extends TestCase {

	/**
	 * The memberships of body b-1 and one of b-2; no participant rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const MEMBERSHIPS = [
		['role' => 'chair', 'person' => 'p-remco', 'governanceBody' => 'b-1'],
		['role' => 'secretary', 'person' => 'p-sara', 'governanceBody' => 'b-1', 'startDate' => '2020-01-01'],
		['role' => 'member', 'person' => 'p-mila', 'governanceBody' => 'b-1'],
		['role' => 'chairman', 'person' => 'p-lex', 'governanceBody' => 'b-1'],
		['role' => 'chair', 'person' => 'p-old', 'governanceBody' => 'b-1', 'endDate' => '2001-12-31'],
		['role' => 'chair', 'person' => 'p-future', 'governanceBody' => 'b-1', 'startDate' => '2999-01-01'],
		['role' => 'chair', 'person' => 'p-other', 'governanceBody' => 'b-2'],
	];

	/**
	 * The account of every person.
	 *
	 * @var array<string, string>
	 */
	private const ACCOUNTS = [
		'p-remco' => 'remco',
		'p-sara' => 'sara',
		'p-mila' => 'mila',
		'p-lex' => 'lex',
		'p-old' => 'old',
		'p-future' => 'future',
		'p-other' => 'other',
	];

	/**
	 * The chair of the body holds the chair role, without a participant row.
	 *
	 * @return void
	 */
	public function testChairMembershipHoldsTheChairRole(): void {
		$resolver = $this->resolver(participants: []);

		self::assertTrue($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'remco', roles: ['chair']));
		self::assertTrue($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'remco', roles: ['chair', 'secretary']));
		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'remco', roles: ['secretary']));
	}//end testChairMembershipHoldsTheChairRole()

	/**
	 * The secretary holds the secretary role, not the chair role.
	 *
	 * @return void
	 */
	public function testSecretaryMembershipHoldsTheSecretaryRole(): void {
		$resolver = $this->resolver(participants: []);

		self::assertTrue($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'sara', roles: ['chair', 'secretary']));
		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'sara', roles: ['chair']));
	}//end testSecretaryMembershipHoldsTheSecretaryRole()

	/**
	 * A member takes part in the meeting but holds no chair or secretary role.
	 *
	 * @return void
	 */
	public function testMemberTakesPartWithoutAStaffRole(): void {
		$resolver = $this->resolver(participants: []);

		self::assertTrue($resolver->isParticipant(meetingId: 'm-1', nextcloudUid: 'mila'));
		self::assertTrue($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'mila', roles: ['member']));
		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'mila', roles: ['chair', 'secretary']));
	}//end testMemberTakesPartWithoutAStaffRole()

	/**
	 * A legacy `chairman` membership counts as chair, and a caller asking for `chairman` finds a chair.
	 *
	 * @return void
	 */
	public function testLegacyRoleNamesReadAsTheirNewNames(): void {
		$resolver = $this->resolver(participants: []);

		self::assertTrue($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'lex', roles: ['chair']));
		self::assertTrue($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'remco', roles: ['chairman']));
	}//end testLegacyRoleNamesReadAsTheirNewNames()

	/**
	 * An ended or not yet started term gives no role and no part in the meeting.
	 *
	 * @return void
	 */
	public function testEndedOrFutureTermGivesNoRole(): void {
		$resolver = $this->resolver(participants: []);

		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'old', roles: ['chair']));
		self::assertFalse($resolver->isParticipant(meetingId: 'm-1', nextcloudUid: 'old'));
		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'future', roles: ['chair']));
	}//end testEndedOrFutureTermGivesNoRole()

	/**
	 * The chair of another body holds no role in this body's meeting.
	 *
	 * @return void
	 */
	public function testChairOfAnotherBodyHoldsNoRole(): void {
		$resolver = $this->resolver(participants: []);

		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'other', roles: ['chair']));
		self::assertFalse($resolver->isParticipant(meetingId: 'm-1', nextcloudUid: 'other'));
	}//end testChairOfAnotherBodyHoldsNoRole()

	/**
	 * A guest's participant row still counts next to the memberships.
	 *
	 * @return void
	 */
	public function testGuestParticipantRowStillCounts(): void {
		$resolver = $this->resolver(
			participants: [['role' => 'guest', 'nextcloudUserId' => 'gina', 'relations' => ['governanceBody' => 'b-1']]]
		);

		self::assertTrue($resolver->isParticipant(meetingId: 'm-1', nextcloudUid: 'gina'));
		self::assertTrue($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'gina', roles: ['guest']));
		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'gina', roles: ['chair']));
	}//end testGuestParticipantRowStillCounts()

	/**
	 * An empty uid matches no membership, even one whose person has no account.
	 *
	 * @return void
	 */
	public function testEmptyUidHoldsNoRole(): void {
		$resolver = $this->resolver(participants: []);

		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: '', roles: ['chair']));
	}//end testEmptyUidHoldsNoRole()

	/**
	 * A roster that cannot be read grants nothing rather than failing the request.
	 *
	 * @return void
	 */
	public function testUnreadableRosterGrantsNothing(): void {
		$roster = $this->createMock(BodyRosterReader::class);
		$roster->method('memberRoles')->willThrowException(new RuntimeException('register down'));

		$resolver = new ParticipantResolver(
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->objectService(participants: []),
			roster: $roster
		);

		self::assertFalse($resolver->hasRole(meetingId: 'm-1', nextcloudUid: 'remco', roles: ['chair']));
	}//end testUnreadableRosterGrantsNothing()

	/**
	 * A resolver over meeting m-1 of body b-1, the memberships above and the given participant rows.
	 *
	 * @param array<int, array<string, mixed>> $participants Participant rows
	 *
	 * @return ParticipantResolver
	 */
	private function resolver(array $participants): ParticipantResolver {
		return new ParticipantResolver(
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->objectService(participants: $participants)
		);
	}//end resolver()

	/**
	 * An object service answering the meeting, the persons, the memberships and the participants.
	 *
	 * @param array<int, array<string, mixed>> $participants Participant rows
	 *
	 * @return ObjectServiceInterface
	 */
	private function objectService(array $participants): ObjectServiceInterface {
		$schema  = '';
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			function (string $slug) use (&$schema, $objects): ObjectServiceInterface {
				$schema = $slug;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function () use (&$schema, $participants): array {
				$rows = [];
				if ($schema === 'membership') {
					$rows = self::MEMBERSHIPS;
				}

				if ($schema === 'participant') {
					$rows = $participants;
				}

				return array_map(fn (array $row): ObjectEntity => $this->entity(row: $row), $rows);
			}
		);
		$objects->method('find')->willReturnCallback(
			function (int|string $id): ?ObjectEntity {
				if ($id === 'm-1') {
					return $this->entity(row: ['@self' => ['relations' => ['governanceBody' => 'b-1']]]);
				}

				if (isset(self::ACCOUNTS[$id]) === true) {
					return $this->entity(row: ['nextcloudUserId' => self::ACCOUNTS[$id]]);
				}

				return null;
			}
		);

		return $objects;
	}//end objectService()

	/**
	 * An entity serialising to the row.
	 *
	 * @param array<string, mixed> $row The row
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($row);
		return $entity;
	}//end entity()
}//end class
