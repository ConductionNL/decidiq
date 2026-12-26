<?php

/**
 * Unit tests for VotingReminderAudience: who still has to vote in a round.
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

use OCA\Decidiq\Service\AmendmentOrderService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VotingReminderAudience;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Members minus voters, with every lookup that can fail degrading to "nobody".
 */
#[CoversClass(\OCA\Decidiq\Service\VotingReminderAudience::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRelationFilter::class)]
class VotingReminderAudienceTest extends TestCase {

	private const ROUND = 'round-1';

	/**
	 * The amendment order service (meeting of a round).
	 *
	 * @var AmendmentOrderService&MockObject
	 */
	private AmendmentOrderService&MockObject $amendments;

	/**
	 * The participant resolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $participants;

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Audience under test.
	 *
	 * @var VotingReminderAudience
	 */
	private VotingReminderAudience $audience;

	/**
	 * Build the audience over a container serving the two collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->amendments   = $this->createMock(AmendmentOrderService::class);
		$this->participants = $this->createMock(ParticipantResolver::class);
		$this->objects      = $this->createMock(ObjectServiceInterface::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
		$container          = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[AmendmentOrderService::class, $this->amendments],
				[ParticipantResolver::class, $this->participants],
			]
		);
		$this->audience = new VotingReminderAudience(container: $container, logger: $this->logger);
	}//end setUp()

	/**
	 * An entity double serializing to the data.
	 *
	 * @param array<string,mixed> $data The data.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A vote on the round cast by the given participant relations.
	 *
	 * @param mixed $relations The ballot's own relations.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function vote(mixed $relations): ObjectEntity&MockObject {
		return $this->entity(['@self' => ['relations' => [['schema' => 'voting-round', 'id' => self::ROUND]]], 'relations' => $relations]);
	}//end vote()

	/**
	 * Members who voted drop out; unresolvable ballots and participants are ignored.
	 *
	 * @return void
	 */
	public function testPendingIsMembersMinusVoters(): void {
		$this->amendments->method('resolveMeetingIdForRound')->willReturn('meeting-1');
		$this->participants->expects(self::once())->method('resolveMeetingParticipants')->with('meeting-1')->willReturn(
			[
				$this->entity(['nextcloudUserId' => 'ann']),
				['owner' => 'bob'],
				['nextcloudUserId' => 'carol'],
				['nextcloudUserId' => ''],
				'not a row',
				['nextcloudUserId' => 'ann'],
				['nextcloudUserId' => 'dave'],
			]
		);
		$this->objects->method('findAll')->willReturn(
			[
				$this->entity(
					[
						'@self'     => ['relations' => [['schema' => 'voting-round', 'id' => self::ROUND]]],
						'isProxy'   => true,
						'relations' => [['schema' => 'participant', 'type' => null, 'id' => 'p-holder'], ['schema' => 'participant', 'type' => 'delegator', 'id' => 'p-dave']],
					]
				),
				$this->vote([['schema' => 'participant', 'type' => null, 'id' => 'p-ann']]),
				$this->vote([['schema' => 'participant', 'type' => null, 'id' => 'p-missing']]),
				$this->vote([['schema' => 'participant', 'type' => null, 'id' => 'p-broken']]),
				$this->vote([['schema' => 'participant', 'type' => null, 'id' => '']]),
				$this->vote([['schema' => 'agenda-item', 'id' => 'x']]),
				$this->vote('not a list'),
			]
		);
		$this->objects->method('find')->willReturnCallback(
			function (string $id): ?ObjectEntity {
				if ($id === 'p-broken') {
					throw new \RuntimeException('read failed');
				}

				if ($id === 'p-ann' || $id === 'p-dave') {
					return $this->entity(['nextcloudUserId' => substr($id, 2)]);
				}

				return null;
			}
		);

		$this->assertSame(['bob', 'carol'], $this->audience->pendingUserIds(objectService: $this->objects, round: ['id' => self::ROUND], roundId: self::ROUND));
	}//end testPendingIsMembersMinusVoters()

	/**
	 * When the vote listing fails nobody counts as having voted.
	 *
	 * @return void
	 */
	public function testFailingVoteListingRemindsEveryone(): void {
		$this->amendments->method('resolveMeetingIdForRound')->willReturn('meeting-1');
		$this->participants->method('resolveMeetingParticipants')->willReturn([['nextcloudUserId' => 'ann']]);
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('index down'));

		$this->assertSame(['ann'], $this->audience->pendingUserIds(objectService: $this->objects, round: [], roundId: self::ROUND));
	}//end testFailingVoteListingRemindsEveryone()

	/**
	 * A round without a meeting has nobody to remind and never asks for participants.
	 *
	 * @return void
	 */
	public function testRoundWithoutMeetingRemindsNobody(): void {
		$this->amendments->method('resolveMeetingIdForRound')->willReturn(null);
		$this->participants->expects(self::never())->method('resolveMeetingParticipants');
		$this->objects->method('findAll')->willReturn([]);

		$this->assertSame([], $this->audience->pendingUserIds(objectService: $this->objects, round: [], roundId: self::ROUND));
	}//end testRoundWithoutMeetingRemindsNobody()

	/**
	 * A failing participant lookup is logged and reminds nobody.
	 *
	 * @return void
	 */
	public function testFailingParticipantLookupIsLogged(): void {
		$this->amendments->method('resolveMeetingIdForRound')->willReturn('meeting-1');
		$this->participants->method('resolveMeetingParticipants')->willThrowException(new \RuntimeException('no meeting'));
		$this->objects->method('findAll')->willReturn([]);
		$this->logger->expects(self::once())->method('warning')->with(
			'Decidiq: could not resolve the members to remind for a voting round',
			['exception' => 'no meeting']
		);

		$this->assertSame([], $this->audience->pendingUserIds(objectService: $this->objects, round: [], roundId: self::ROUND));
	}//end testFailingParticipantLookupIsLogged()

	/**
	 * Rows are read from objects and arrays; anything else is no row.
	 *
	 * @return void
	 */
	public function testRowToArray(): void {
		$this->assertSame(['a' => 1], $this->audience->rowToArray($this->entity(['a' => 1])));
		$this->assertSame(['b' => 2], $this->audience->rowToArray(['b' => 2]));
		$this->assertNull($this->audience->rowToArray('row'));
		$this->assertNull($this->audience->rowToArray(null));
	}//end testRowToArray()

	/**
	 * A relation to anything but a participant never makes someone a voter.
	 *
	 * @return void
	 */
	public function testOnlyParticipantRelationsMarkAVoter(): void {
		$this->amendments->method('resolveMeetingIdForRound')->willReturn('meeting-1');
		$this->participants->method('resolveMeetingParticipants')->willReturn([['nextcloudUserId' => 'ann']]);
		$this->objects->method('findAll')->willReturn([$this->vote([['schema' => 'agenda-item', 'type' => null, 'id' => 'p-ann']])]);
		$this->objects->method('find')->willReturn($this->entity(['nextcloudUserId' => 'ann']));

		$this->assertSame(['ann'], $this->audience->pendingUserIds(objectService: $this->objects, round: ['id' => self::ROUND], roundId: self::ROUND));
	}//end testOnlyParticipantRelationsMarkAVoter()
}
