<?php

/**
 * The meeting electorate of a body includes its members, not only its participant rows.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\WrittenElectorateResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Members of a body vote in its meeting rounds without a participant list.
 */
#[CoversClass(ParticipantResolver::class)]
#[UsesClass(\OCA\Decidiq\Service\BodyRosterReader::class)]
#[UsesClass(\OCA\Decidiq\Service\MembershipRole::class)]
class ParticipantResolverMembershipTest extends TestCase {

	/**
	 * A resolver over one body with the given participant rows and members.
	 *
	 * @param list<array<string, mixed>> $participants The body's participant rows.
	 * @param list<array<string, mixed>> $members      The electorate the memberships give.
	 *
	 * @return ParticipantResolver
	 */
	private function resolver(array $participants, array $members): ParticipantResolver {
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('find')->willReturn($this->entity(['@self' => ['relations' => ['governanceBody' => 'body-1']]]));
		$objects->method('findAll')->willReturn(array_map(fn (array $row): ObjectEntity => $this->entity($row), $participants));

		$electorate = $this->createStub(WrittenElectorateResolver::class);
		$electorate->method('resolve')->willReturnCallback(
			static fn (string $bodyId): array => ['electorate' => ($bodyId === 'body-1' ? $members : []), 'unreachable' => []]
		);

		return new ParticipantResolver(logger: new NullLogger(), objectService: $objects, memberships: $electorate);
	}//end resolver()

	/**
	 * An entity that serialises to the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createStub(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * One electorate entry.
	 *
	 * @param string $membership The membership uuid.
	 * @param string $userId     The member's Nextcloud account.
	 *
	 * @return array<string, mixed>
	 */
	private static function member(string $membership, string $userId): array {
		return ['membership' => $membership, 'person' => 'person-'.$userId, 'userId' => $userId, 'votingWeight' => 1.0, 'name' => ucfirst($userId)];
	}//end member()

	/**
	 * A body with memberships only has every member in the meeting's electorate.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	public function testAMembershipsOnlyBodyHasItsMembersAsElectorate(): void {
		$resolver = $this->resolver(participants: [], members: [self::member('ms-ann', 'ann'), self::member('ms-bob', 'bob')]);

		$rows = $resolver->resolveMeetingParticipants(meetingId: 'meeting-1');

		$this->assertSame(['ms-ann', 'ms-bob'], array_column($rows, 'id'));
		$this->assertSame(['ann', 'bob'], array_column($rows, 'nextcloudUserId'));
		$this->assertSame(['member', 'member'], array_column($rows, 'role'));
		$this->assertTrue($resolver->isParticipant(meetingId: 'meeting-1', nextcloudUid: 'bob'));
		$this->assertFalse($resolver->isParticipant(meetingId: 'meeting-1', nextcloudUid: 'carol'));
	}//end testAMembershipsOnlyBodyHasItsMembersAsElectorate()

	/**
	 * A member who already has a participant row keeps it, so stored votes still resolve.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-existing-votes-keep-working
	 */
	public function testAnExistingParticipantRowWinsOverTheMembership(): void {
		$participant = ['id' => 'participant-ann', 'nextcloudUserId' => 'ann', 'role' => 'chair', 'relations' => [['schema' => 'governance-body', 'id' => 'body-1']]];
		$guest       = ['id' => 'participant-guest', 'nextcloudUserId' => 'gina', 'role' => 'guest', 'relations' => [['schema' => 'governance-body', 'id' => 'body-1']]];
		$resolver    = $this->resolver(participants: [$participant, $guest], members: [self::member('ms-ann', 'ann'), self::member('ms-bob', 'bob')]);

		$rows = $resolver->resolveMeetingParticipants(meetingId: 'meeting-1');

		$this->assertSame(['participant-ann', 'participant-guest', 'ms-bob'], array_column($rows, 'id'));
		$this->assertSame('chair', $rows[0]['role']);
	}//end testAnExistingParticipantRowWinsOverTheMembership()

	/**
	 * A guest row without an account does not hide the membership of the person who added it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#scenario-a-member-of-a-memberships-only-body-votes-in-a-meeting-round
	 */
	public function testAGuestRowWithoutAnAccountDoesNotHideItsOwnersMembership(): void {
		$guest    = ['id' => 'participant-guest', 'owner' => 'ann', 'role' => 'guest', 'relations' => [['schema' => 'governance-body', 'id' => 'body-1']]];
		$resolver = $this->resolver(participants: [$guest], members: [self::member('ms-ann', 'ann')]);

		$rows = $resolver->resolveMeetingParticipants(meetingId: 'meeting-1');

		$this->assertSame(['participant-guest', 'ms-ann'], array_column($rows, 'id'));
	}//end testAGuestRowWithoutAnAccountDoesNotHideItsOwnersMembership()

	/**
	 * Without the membership reader only the participant rows count, as before.
	 *
	 * @return void
	 */
	public function testWithoutTheMembershipReaderOnlyParticipantRowsCount(): void {
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('find')->willReturn($this->entity(['@self' => ['relations' => ['governanceBody' => 'body-1']]]));
		$objects->method('findAll')->willReturn([$this->entity(['id' => 'p-1', 'nextcloudUserId' => 'ann', 'relations' => [['schema' => 'governance-body', 'id' => 'body-1']]])]);

		$rows = (new ParticipantResolver(logger: new NullLogger(), objectService: $objects))->resolveMeetingParticipants(meetingId: 'meeting-1');

		$this->assertSame(['p-1'], array_column($rows, 'id'));
	}//end testWithoutTheMembershipReaderOnlyParticipantRowsCount()

}//end class
