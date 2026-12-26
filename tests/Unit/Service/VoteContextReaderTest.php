<?php

/**
 * Unit tests for VoteContextReader: the member, round, decision and body a
 * vote belongs to, and what it answers when a link is missing.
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

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VoteContextReader;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A missing link answers null, never a guess.
 */
#[CoversClass(\OCA\Decidiq\Service\VoteContextReader::class)]
class VoteContextReaderTest extends TestCase {

	/**
	 * A reader over objects by schema and id, with the given stage search answer.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $objects Objects by schema and id
	 * @param list<array<string, mixed>>                         $stages  What the stage search answers
	 *
	 * @return VoteContextReader
	 */
	private function reader(array $objects, array $stages=[]): VoteContextReader {
		$service = $this->createMock(type: ObjectServiceInterface::class);
		$service->method('find')->willReturnCallback(
			function (int|string $id, ObjectFindOptions $options) use ($objects): ?ObjectEntityInterface {
				if ($id === 'throws') {
					throw new DoesNotExistException('gone');
				}

				$data = ($objects[(string)$options->schema][(string)$id] ?? null);
				if ($data === null) {
					return null;
				}

				return $this->entity(data: $data);
			}
		);
		$service->method('findAll')->willReturn(array_map(fn (array $s): ObjectEntityInterface => $this->entity(data: $s), $stages));

		return new VoteContextReader(objectService: $service);
	}//end reader()

	/**
	 * An entity serialising to the payload.
	 *
	 * @param array<string, mixed> $data The payload
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(type: ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A vote without a participant has no member; a delegator beats the participant.
	 *
	 * @return void
	 */
	public function testTheMemberOfAVote(): void {
		$reader = $this->reader(objects: []);

		self::assertNull(actual: $reader->memberOf(vote: ['relations' => 'not a list', 'participant' => '']));
		self::assertSame(
			expected: 'p-delegator',
			actual: $reader->memberOf(
				vote: [
					'relations' => [['schema' => 'participant', 'id' => 'p-voter'], 'junk'],
					'@self'     => ['relations' => [['schema' => 'participant', 'id' => 'p-delegator', 'type' => 'delegator']]],
				]
			)
		);
		self::assertSame(
			expected: 'p-delegator',
			actual: $reader->memberOf(
				vote: [
					'relations' => [
						['schema' => 'participant', 'id' => 'p-delegator', 'type' => 'delegator'],
						['schema' => 'participant', 'id' => 'p-voter'],
					],
				]
			)
		);
	}//end testTheMemberOfAVote()

	/**
	 * A vote without a round, or naming one that is gone, has no round.
	 *
	 * @return void
	 */
	public function testTheRoundOfAVote(): void {
		$reader = $this->reader(objects: ['voting-round' => ['r-1' => ['title' => 'Round']]]);

		self::assertNull(actual: $reader->roundOf(vote: ['votingRound' => '']));
		self::assertNull(actual: $reader->roundOf(vote: ['votingRound' => 'r-gone']));
		self::assertNull(actual: $reader->roundOf(vote: ['votingRound' => 'throws']));
		self::assertSame(
			expected: ['r-1', ['title' => 'Round']],
			actual: $reader->roundOf(vote: ['relations' => [['schema' => 'voting-round', 'id' => 'r-1']]])
		);
	}//end testTheRoundOfAVote()

	/**
	 * A round's decision comes from its stage, found by id or by search; a
	 * stage naming a decision that is gone, or no stage, gives none.
	 *
	 * @return void
	 */
	public function testTheDecisionOfARound(): void {
		$objects = [
			'decision-stage' => ['s-1' => ['decision' => 'd-1'], 's-2' => ['decision' => 'd-gone']],
			'decision'       => ['d-1' => ['meeting' => 'm-1']],
		];

		self::assertSame(expected: ['d-1', ['meeting' => 'm-1']], actual: $this->reader(objects: $objects)->decisionOf(roundId: 'r-1', round: ['decisionStage' => 's-1']));
		self::assertNull(actual: $this->reader(objects: $objects)->decisionOf(roundId: 'r-1', round: ['decisionStage' => 's-2']));
		self::assertNull(actual: $this->reader(objects: $objects)->decisionOf(roundId: 'r-1', round: []));
		self::assertSame(
			expected: ['d-1', ['meeting' => 'm-1']],
			actual: $this->reader(objects: $objects, stages: [['decision' => 'd-1']])->decisionOf(roundId: 'r-1', round: ['decisionStage' => 's-missing'])
		);
	}//end testTheDecisionOfARound()

	/**
	 * A round whose stage reference is an empty string is looked up by its id, never by that reference.
	 *
	 * @return void
	 */
	public function testAnEmptyStageReferenceIsNeverLookedUp(): void {
		$objects = [
			'decision-stage' => ['' => ['decision' => 'd-wrong']],
			'decision'       => ['d-wrong' => ['meeting' => 'm-wrong'], 'd-1' => ['meeting' => 'm-1']],
		];

		self::assertSame(
			expected: ['d-1', ['meeting' => 'm-1']],
			actual: $this->reader(objects: $objects, stages: [['decision' => 'd-1']])
				->decisionOf(roundId: 'r-1', round: ['decisionStage' => ''])
		);
	}//end testAnEmptyStageReferenceIsNeverLookedUp()

	/**
	 * The body comes from the decision's meeting, else from the stage's
	 * assigned body; without either there is none.
	 *
	 * @return void
	 */
	public function testTheBodyOfARound(): void {
		$objects = [
			'meeting'        => ['m-1' => ['governanceBody' => 'body-raad'], 'm-2' => ['governanceBody' => '']],
			'decision-stage' => ['s-1' => ['assignedBody' => 'body-college'], 's-2' => ['assignedBody' => '']],
		];
		$reader = $this->reader(objects: $objects);

		self::assertSame(expected: 'body-raad', actual: $reader->bodyOfRound(roundId: 'r', round: [], decision: ['meeting' => 'm-1']));
		self::assertNull(actual: $reader->bodyOf(decision: ['meeting' => 'm-2']));
		self::assertSame(expected: 'body-college', actual: $reader->bodyOfRound(roundId: 'r', round: ['decisionStage' => 's-1'], decision: ['meeting' => 'm-2']));
		self::assertNull(actual: $reader->bodyOfRound(roundId: 'r', round: ['decisionStage' => 's-2'], decision: []));
	}//end testTheBodyOfARound()

	/**
	 * A vote whose round reference is not a string has no round.
	 *
	 * @return void
	 */
	public function testAVoteWithANonStringRoundReferenceHasNoRound(): void {
		$reader = $this->reader(objects: ['voting-round' => ['r-1' => ['title' => 'Round']]]);

		self::assertNull(actual: $reader->roundOf(vote: ['votingRound' => 5]));
		self::assertNull(actual: $reader->roundOf(vote: ['votingRound' => ['r-1']]));
	}//end testAVoteWithANonStringRoundReferenceHasNoRound()
}
