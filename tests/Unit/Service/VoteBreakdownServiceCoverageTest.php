<?php

/**
 * Unit tests for VoteBreakdownService's edge ballots: no voter, a ranking, a
 * member without faction or name, a blank value, and readable rounds.
 *
 * @spec openspec/specs/motion-and-voting/spec.md#requirement-req-vrf-001-results-per-faction-and-per-member
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ObjectRelationFilter;
use OCA\Decidiq\Service\VoteBreakdownService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\VoteBreakdownService::class)]
class VoteBreakdownServiceCoverageTest extends TestCase {

	/**
	 * An entity whose object is $data.
	 *
	 * @param array<string, mixed> $data The object.
	 *
	 * @return ObjectEntity The entity.
	 */
	private static function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * A service over round 'r-1', the given ballots and participants.
	 *
	 * @param list<array<string, mixed>>          $ballots The ballots.
	 * @param array<string, array<string, mixed>> $people  The participants by id.
	 *
	 * @return VoteBreakdownService The service.
	 */
	private function service(array $ballots, array $people = []): VoteBreakdownService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(static function (int|string $id, ?ObjectFindOptions $options = null) use ($people): ?ObjectEntity {
			if ($options?->schema === 'voting-round') {
				return ($id === 'r-1') ? self::entity(['votesFor' => 2]) : null;
			}

			return isset($people[$id]) ? self::entity($people[$id]) : null;
		});
		$objects->method('findAll')->willReturn(array_map(static fn (array $b): object => new class($b) {
			public function __construct(private array $data) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		}, $ballots));

		$filter = $this->createMock(ObjectRelationFilter::class);
		$filter->method('filterFor')->willReturn([]);
		$filter->method('matching')->willReturnArgument(0);

		return new VoteBreakdownService($objects, $filter);
	}//end service()

	public function testOnlyAnExistingRoundCanBeRead(): void {
		$service = $this->service([]);

		$this->assertTrue($service->canReadRound('r-1'));
		$this->assertFalse($service->canReadRound('r-9'));
	}//end testOnlyAnExistingRoundCanBeRead()

	public function testEdgeBallotsAreShownWithoutInventingAFaction(): void {
		$breakdown = $this->service(
			[
				['value' => 'for', 'relations' => [['schema' => 'motion', 'id' => 'm-1']]],
				['value' => 'for', 'ranking' => ['b' => 'opt-2', 'a' => 'opt-1'], 'relations' => 'broken', '@self' => ['relations' => [['schema' => 'participant', 'id' => 'p-anna']]]],
				['value' => '', 'weight' => 3, 'relations' => [['schema' => 'participant', 'id' => 'p-bas']]],
				['value' => 'against', 'relations' => [['schema' => 'participant', 'id' => 'p-ghost']]],
			],
			['p-anna' => ['name' => 'Anna de Boer', 'party' => '  '], 'p-bas' => ['displayName' => 'Bas Smit', 'party' => 'VVD']]
		)->forRound('r-1');

		$this->assertSame(['for' => 2, 'against' => 0, 'abstain' => 0], $breakdown['totals']);
		$this->assertSame(
			[
				['participant' => 'p-anna', 'name' => 'Anna de Boer', 'faction' => null, 'value' => 'for', 'weight' => 1, 'castBy' => null, 'castAt' => null, 'ranking' => ['opt-2', 'opt-1']],
				['participant' => 'p-bas', 'name' => 'Bas Smit', 'faction' => 'VVD', 'value' => null, 'weight' => 3, 'castBy' => null, 'castAt' => null, 'ranking' => null],
				['participant' => 'p-ghost', 'name' => 'p-ghost', 'faction' => null, 'value' => 'against', 'weight' => 1, 'castBy' => null, 'castAt' => null, 'ranking' => null],
			],
			$breakdown['members']
		);
		$this->assertSame([['faction' => 'VVD', 'for' => 0, 'against' => 0, 'abstain' => 0]], $breakdown['factions']);
	}//end testEdgeBallotsAreShownWithoutInventingAFaction()
}//end class
