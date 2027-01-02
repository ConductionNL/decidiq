<?php

/**
 * Distribution of an open voting round: how many members are invited and how many voted.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MotionService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VotingRoundResults;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;

/**
 * distribution() answers invited and voted and nothing else; a member who left is not invited.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
class VotingRoundResultsDistributionTest extends TestCase {

	/**
	 * Build the results service over a round of motion-1 in meeting m-1.
	 *
	 * @param array<string,mixed>|null       $round        The round, or null when unreadable
	 * @param array<int,array<string,mixed>> $ballots      The vote objects
	 * @param array<int,array<string,mixed>> $participants The meeting's participants
	 *
	 * @return VotingRoundResults
	 */
	private function results(?array $round, array $ballots, array $participants): VotingRoundResults {
		$objects = ['round-1' => $round, 'motion-1' => ['id' => 'motion-1', 'decisionType' => 'motion', 'meeting' => 'm-1']];
		$objectService = $this->createMock(type: ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('find')->willReturnCallback(
			fn (mixed $id): ?ObjectEntity => (isset($objects[(string)$id]) === true ? $this->entity(object: $objects[(string)$id]) : null)
		);
		$objectService->method('findAll')->willReturn(array_map(fn (array $b): ObjectEntity => $this->entity(object: $b), $ballots));

		$resolver = $this->createMock(type: ParticipantResolver::class);
		$resolver->method('resolveMeetingParticipants')->willReturn($participants);

		return new VotingRoundResults(
			motionService: $this->createMock(type: MotionService::class),
			participantResolver: $resolver,
			objectService: $objectService,
		);

	}//end results()

	/**
	 * Wrap a payload in an ObjectEntity double.
	 *
	 * @param array<string,mixed> $object The payload
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $object): ObjectEntity {
		$entity = $this->getMockBuilder(className: ObjectEntity::class)
			->disableOriginalConstructor()
			->onlyMethods(['jsonSerialize'])
			->getMock();
		$entity->method('jsonSerialize')->willReturn($object);
		return $entity;

	}//end entity()

	/**
	 * A ballot in the given round.
	 *
	 * @param string $value The vote value
	 * @param string $round The round the ballot belongs to
	 *
	 * @return array<string,mixed>
	 */
	private static function ballot(string $value, string $round='round-1'): array {
		return ['value' => $value, 'weight' => 1, 'relations' => [['schema' => 'voting-round', 'id' => $round]]];

	}//end ballot()

	/**
	 * The round of motion-1.
	 *
	 * @return array<string,mixed>
	 */
	private static function round(): array {
		return ['id' => 'round-1', 'votingMethod' => 'for-against-abstain', 'relations' => [['schema' => 'motion', 'id' => 'motion-1']]];

	}//end round()

	/**
	 * Invited members who stayed and the ballots of this round are counted; nothing else is answered.
	 *
	 * @return void
	 */
	public function testCountsInvitedMembersWhoStayedAndTheBallotsCast(): void {
		$service = $this->results(
			round: self::round(),
			ballots: [self::ballot(value: 'for'), self::ballot(value: 'against'), self::ballot(value: 'abstain'), self::ballot(value: 'for', round: 'round-2')],
			participants: [['leftAt' => null], ['leftAt' => null], ['leftAt' => '2027-01-02T10:00:00Z'], ['leftAt' => null]],
		);

		self::assertSame(expected: ['invited' => 3, 'voted' => 3], actual: $service->distribution(votingRoundId: 'round-1'));

	}//end testCountsInvitedMembersWhoStayedAndTheBallotsCast()

	/**
	 * A round that cannot be read has no distribution.
	 *
	 * @return void
	 */
	public function testAnUnreadableRoundHasNoDistribution(): void {
		$service = $this->results(round: null, ballots: [], participants: []);

		self::assertNull(actual: $service->distribution(votingRoundId: 'round-1'));

	}//end testAnUnreadableRoundHasNoDistribution()
}//end class
