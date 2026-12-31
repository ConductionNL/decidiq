<?php

/**
 * A member's voting history, worked out from the rounds of a body: the
 * example of the spec, with ballots per round and a proxy received.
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

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Decidiq\Service\VotingBehaviourService;
use OCA\Decidiq\Tests\Unit\Support\FakeSlugResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * Scenario tests for member-voting-behaviour-tracking.
 */
class VotingHistoryScenarioTest extends TestCase {

	/**
	 * Four closed rounds: the member voted in three (for, against, abstain),
	 * cast one of those as a proxy, and was the delegator of a proxy in the
	 * fourth. Another member's ballots do not count.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md#requirement-req-mvb-001-vote-behaviour-statistics-are-aggregated-per-participant-across-closed-votingrounds
	 */
	public function testAMembersHistoryCountsRoundsBallotsAndProxies(): void {
		$stats = $this->service()->getStats('anna', 'body-1');

		self::assertSame(expected: 'anna', actual: $stats['participantId']);
		self::assertSame(expected: 'body-1', actual: $stats['governanceBodyId']);
		self::assertSame(expected: 4, actual: $stats['totalRounds']);
		self::assertSame(expected: 3, actual: $stats['participated']);
		self::assertSame(expected: 75.0, actual: $stats['participationRate']);
		self::assertSame(expected: 1, actual: $stats['votesFor']);
		self::assertSame(expected: 1, actual: $stats['votesAgainst']);
		self::assertSame(expected: 1, actual: $stats['votesAbstain']);
		self::assertSame(expected: 1, actual: $stats['proxiesGiven']);
		self::assertSame(expected: 1, actual: $stats['proxiesReceived']);

	}//end testAMembersHistoryCountsRoundsBallotsAndProxies()

	/**
	 * The same history, asked for another member, shows that member's own
	 * numbers and nothing of the first member's.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md#requirement-req-mvb-001-vote-behaviour-statistics-are-aggregated-per-participant-across-closed-votingrounds
	 */
	public function testAnotherMembersHistoryIsTheirOwn(): void {
		$stats = $this->service()->getStats('bram', 'body-1');

		self::assertSame(expected: 4, actual: $stats['totalRounds']);
		self::assertSame(expected: 1, actual: $stats['participated']);
		self::assertSame(expected: 25.0, actual: $stats['participationRate']);
		self::assertSame(expected: 1, actual: $stats['votesFor']);
		self::assertSame(expected: 0, actual: $stats['votesAgainst']);
		self::assertSame(expected: 0, actual: $stats['proxiesReceived']);

	}//end testAnotherMembersHistoryIsTheirOwn()

	/**
	 * The service over a body with one motion, four closed rounds and a
	 * fifth round still open.
	 *
	 * @return VotingBehaviourService
	 */
	private function service(): VotingBehaviourService {
		$schema = '';
		$stub   = $this->createStub(ObjectServiceInterface::class);
		$stub->method('setRegister')->willReturnSelf();
		$stub->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $stub) {
				$schema = $name;
				return $stub;
			}
		);
		$stub->method('findAll')->willReturnCallback(
			function (array $query) use (&$schema): array {
				return $this->answer(schema: $schema, filters: ($query['filters'] ?? []));
			}
		);

		return new VotingBehaviourService($stub, new FakeSlugResolver(['decidiq']));

	}//end service()

	/**
	 * What OpenRegister answers for one query.
	 *
	 * @param string               $schema  The schema asked.
	 * @param array<string, mixed> $filters The filters asked.
	 *
	 * @return array<int, JsonSerializable>
	 */
	private function answer(string $schema, array $filters): array {
		if ($schema === 'decision') {
			return [$this->entity(['id' => 'motion-1'])];
		}

		if ($schema === 'voting-round') {
			$rounds = [];
			foreach (['r1', 'r2', 'r3', 'r4'] as $id) {
				$rounds[] = $this->entity(['id' => $id, 'closedAt' => '2026-01-02T00:00:00Z']);
			}

			$rounds[] = $this->entity(['id' => 'r5']);
			return $rounds;
		}

		$round = $filters['_relations.voting-round'];
		if (($filters['isProxy'] ?? false) === true) {
			// The proxy ballot of round four names anna as its delegator.
			return ($round === 'r4') ? [$this->entity(['isProxy' => true, 'relations' => [['schema' => 'participant', 'id' => 'anna', 'type' => 'delegator']]])] : [];
		}

		$ballots = [
			'anna' => ['r1' => ['value' => 'for'], 'r2' => ['value' => 'against'], 'r3' => ['value' => 'abstain', 'isProxy' => true]],
			'bram' => ['r1' => ['value' => 'for']],
		];
		$ballot  = ($ballots[$filters['_relations.participant']][$round] ?? null);
		return ($ballot === null) ? [] : [$this->entity($ballot)];

	}//end answer()

	/**
	 * An object entity that serialises to the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return JsonSerializable
	 */
	private function entity(array $data): JsonSerializable {
		$entity = $this->createStub(JsonSerializable::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;

	}//end entity()
}//end class
