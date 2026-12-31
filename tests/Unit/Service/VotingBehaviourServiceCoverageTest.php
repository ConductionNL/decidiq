<?php

/**
 * Unit tests for VotingBehaviourService's register lookup, rounds without id
 * and proxies received.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VotingBehaviourService;
use OCA\Decidiq\Tests\Unit\Support\FakeSlugResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\VotingBehaviourService::class)]
class VotingBehaviourServiceCoverageTest extends TestCase {

	/**
	 * The rounds whose proxy votes were read.
	 *
	 * @var list<string>
	 */
	private array $proxyRounds = [];

	/**
	 * An entity serialising to $data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return object The entity.
	 */
	private static function entity(array $data): object {
		return new class($data) {
			public function __construct(private array $data) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * An object service answering findAll by the last schema set and, for votes, by the proxy filter.
	 *
	 * @param array<string, list<object>> $bySchema The entities by schema; 'proxy' for the proxy-vote read.
	 * @param list<string>                $slugs    The registers the instance has.
	 *
	 * @return VotingBehaviourService The service.
	 */
	private function service(array $bySchema, array $slugs = ['decidiq']): VotingBehaviourService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$schema  = '';
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(function (string $s) use (&$schema, $objects) {
			$schema = $s;
			return $objects;
		});
		$objects->method('findAll')->willReturnCallback(function (array $config) use (&$schema, $bySchema): array {
			if (($config['filters']['isProxy'] ?? false) === true) {
				$this->proxyRounds[] = $config['filters']['_relations.voting-round'];
				return ($bySchema['proxy'] ?? []);
			}

			return ($bySchema[$schema] ?? []);
		});

		return new VotingBehaviourService($objects, new FakeSlugResolver($slugs));
	}//end service()

	public function testAnInstanceWithoutTheRegisterIsRefusedByName(): void {
		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);
		$this->expectExceptionMessage('The decidiq register is not on this instance under any of its known slugs (decidiq, decidesk).');

		$this->service([], slugs: [])->getStats('p-1', 'body-1');
	}//end testAnInstanceWithoutTheRegisterIsRefusedByName()

	public function testProxiesNamingTheParticipantAsDelegatorAreReceived(): void {
		$stats = $this->service([
			'decision'     => [self::entity(['id' => 'motion-1']), self::entity(['title' => 'no id'])],
			'voting-round' => [
				self::entity(['uuid' => 'round-1', 'closedAt' => '2026-01-02T00:00:00Z']),
				self::entity(['closedAt' => '2026-01-03T00:00:00Z']),
			],
			'proxy'        => [
				self::entity(['relations' => [['schema' => 'participant', 'id' => 'p-1', 'type' => 'delegator']]]),
				self::entity(['relations' => ['x' => ['type' => 'delegator', 'id' => 'p-1', 'schema' => 'participant']]]),
				self::entity(['relations' => [['schema' => 'participant', 'id' => 'p-1', 'type' => 'proxy'], 'junk']]),
				self::entity(['relations' => [['schema' => 'participant', 'id' => 'p-2', 'type' => 'delegator']]]),
				self::entity(['relations' => [['schema' => 'motion', 'id' => 'p-1', 'type' => 'delegator']]]),
				self::entity([]),
			],
		])->getStats('p-1', 'body-1');

		$this->assertSame(2, $stats['totalRounds']);
		$this->assertSame(2, $stats['proxiesReceived']);
		$this->assertSame(['round-1'], $this->proxyRounds);
		$this->assertSame(0, $stats['participated']);
	}//end testProxiesNamingTheParticipantAsDelegatorAreReceived()
}//end class
