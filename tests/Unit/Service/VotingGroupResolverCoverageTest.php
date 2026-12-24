<?php

/**
 * Unit tests for VotingGroupResolver refusals on incomplete groups.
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

use InvalidArgumentException;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VotingGroupResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for VotingGroupResolver.
 */
#[CoversClass(\OCA\Decidiq\Service\VotingGroupResolver::class)]
class VotingGroupResolverCoverageTest extends TestCase {

	/**
	 * A resolver whose store answers the given group (or null).
	 *
	 * @param array<string, mixed>|null $group The voting group.
	 * @param int|null                  $reads How many reads the store expects, when it matters.
	 *
	 * @return VotingGroupResolver
	 */
	private function resolver(?array $group, ?int $reads=null): VotingGroupResolver {
		$entity = null;
		if ($group !== null) {
			$entity = $this->createMock(ObjectEntity::class);
			$entity->method('jsonSerialize')->willReturn($group);
		}

		$objects = $this->createMock(ObjectServiceInterface::class);
		if ($reads !== null) {
			$objects->expects($this->exactly($reads))->method('find')->willReturn($entity);
		} else {
			$objects->method('find')->willReturn($entity);
		}
		$participants = $this->createMock(ParticipantResolver::class);
		$participants->method('resolveMeetingParticipants')->willReturn([]);

		return new VotingGroupResolver(participants: $participants, objectService: $objects);
	}//end resolver()

	/**
	 * Resolve and return the refusal message.
	 *
	 * @param VotingGroupResolver $resolver The resolver.
	 *
	 * @return string
	 */
	private static function refusal(VotingGroupResolver $resolver): string {
		try {
			$resolver->resolve(groupId: 'g1', meetingId: 'm1', bodyId: 'body-1');
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}

		return 'not refused';
	}//end refusal()

	/**
	 * A group the store does not return does not exist.
	 *
	 * @return void
	 */
	public function testAMissingGroupDoesNotExist(): void {
		$this->assertSame('The voting group does not exist.', self::refusal($this->resolver(null)));
	}//end testAMissingGroupDoesNotExist()

	/**
	 * A group naming no body belongs to another body.
	 *
	 * @return void
	 */
	public function testAGroupWithoutABodyBelongsToAnother(): void {
		$this->assertSame('The voting group belongs to another body.', self::refusal($this->resolver(['governanceBody' => ['name' => 'x']])));
	}//end testAGroupWithoutABodyBelongsToAnother()

	/**
	 * A group whose members are not a list has nobody to vote.
	 *
	 * @return void
	 */
	public function testAGroupWithoutAMemberListLeavesNobody(): void {
		$this->assertSame(
			'No member of this voting group is a participant of the meeting.',
			self::refusal($this->resolver(['governanceBody' => 'body-1', 'members' => 'everyone'], 1))
		);
	}//end testAGroupWithoutAMemberListLeavesNobody()

}//end class
