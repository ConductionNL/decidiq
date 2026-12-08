<?php

/**
 * Unit tests for the ballot weight VoteBallotFactory stamps (vot-09, #1376).
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-system/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Decidiq\Service\ParticipantToPersonMembershipResolver;
use OCA\Decidiq\Service\VoteBallotFactory;
use OCA\Decidiq\Service\VoteCast;
use OCA\Decidiq\Service\VoterTokenSecret;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A weighted round counts each ballot with the member's voting weight; every
 * other method counts one.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
class VoteBallotFactoryWeightTest extends TestCase {

	/**
	 * Build a factory over participants, memberships and a crosswalk map.
	 *
	 * @param array<string, array<string, mixed>> $objects     Objects by id: ['schema' => ..., 'object' => [...]]
	 * @param array<string, string>               $memberships Participant id => Membership id
	 *
	 * @return VoteBallotFactory
	 */
	private function factory(array $objects, array $memberships = []): VoteBallotFactory {
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options = null) use ($objects): ?ObjectEntity {
				$schema = $options?->schema;
				$row = ($objects[(string)$id] ?? null);
				if ($row === null || $row['schema'] !== $schema) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid((string)$id);
				$entity->setObject($row['object']);
				return $entity;
			}
		);

		$crosswalk = $this->createMock(originalClassName: ParticipantToPersonMembershipResolver::class);
		$crosswalk->method('resolve')->willReturnCallback(
			static function (string $participantId) use ($memberships): ?array {
				if (isset($memberships[$participantId]) === false) {
					return null;
				}

				return ['person' => 'person-' . $participantId, 'membership' => $memberships[$participantId]];
			}
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn(str_repeat('ab', 32));

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $crosswalk, $appConfig): object {
				if ($id === 'OCA\OpenRegister\Service\ObjectService') {
					return $objectService;
				}

				if ($id === IAppConfig::class) {
					return $appConfig;
				}

				if ($id === ParticipantToPersonMembershipResolver::class) {
					return $crosswalk;
				}

				throw new \RuntimeException('not wired in test: ' . $id);
			}
		);

		return new VoteBallotFactory(container: $container, logger: new NullLogger(), tokens: new VoterTokenSecret(container: $container));
	}//end factory()

	/**
	 * Build a ballot for a participant.
	 *
	 * @param VoteBallotFactory $factory      The factory
	 * @param string            $votingMethod The round's votingMethod
	 * @param bool              $isSecret     Whether the round is secret
	 * @param string|null       $delegatorId  The member a proxy votes for
	 *
	 * @return array<string, mixed>
	 */
	private static function build(VoteBallotFactory $factory, string $votingMethod, bool $isSecret = false, ?string $delegatorId = null): array {
		$cast = (new VoteCast(votingRoundId: 'round-1', participantId: 'p-anna', value: 'for'))->forRound(value: 'for', isSecret: $isSecret);
		if ($delegatorId !== null) {
			$cast = $cast->asProxy(delegatorId: $delegatorId);
		}

		return $factory->buildVote(cast: $cast, existingVote: null, votingMethod: $votingMethod);
	}//end build()

	/**
	 * The Membership's weight wins on a weighted round.
	 *
	 * @return void
	 */
	public function testAWeightedRoundUsesTheMembershipWeight(): void {
		$factory = $this->factory(
			objects: [
				'p-anna' => ['schema' => 'participant', 'object' => ['votingWeight' => 5]],
				'm-anna' => ['schema' => 'membership', 'object' => ['votingWeight' => 250]],
			],
			memberships: ['p-anna' => 'm-anna']
		);

		self::assertSame(expected: 250, actual: self::build(factory: $factory, votingMethod: VoteBallotFactory::WEIGHTED_METHOD)['weight']);
	}//end testAWeightedRoundUsesTheMembershipWeight()

	/**
	 * Without a Membership weight the Participant's own weight applies.
	 *
	 * @return void
	 */
	public function testAWeightedRoundFallsBackToTheParticipantWeight(): void {
		$factory = $this->factory(
			objects: [
				'p-anna' => ['schema' => 'participant', 'object' => ['votingWeight' => 5]],
				'm-anna' => ['schema' => 'membership', 'object' => []],
			],
			memberships: ['p-anna' => 'm-anna']
		);

		self::assertSame(expected: 5, actual: self::build(factory: $factory, votingMethod: VoteBallotFactory::WEIGHTED_METHOD)['weight']);
	}//end testAWeightedRoundFallsBackToTheParticipantWeight()

	/**
	 * No usable weight anywhere counts as one; negative or fractional
	 * weights are not used.
	 *
	 * @return void
	 */
	public function testAWeightedRoundWithoutAUsableWeightCountsOne(): void {
		$factory = $this->factory(
			objects: [
				'p-anna' => ['schema' => 'participant', 'object' => ['votingWeight' => -3]],
				'm-anna' => ['schema' => 'membership', 'object' => ['votingWeight' => 1.5]],
			],
			memberships: ['p-anna' => 'm-anna']
		);

		self::assertSame(expected: 1, actual: self::build(factory: $factory, votingMethod: VoteBallotFactory::WEIGHTED_METHOD)['weight']);
	}//end testAWeightedRoundWithoutAUsableWeightCountsOne()

	/**
	 * Any other method is one member, one vote, whatever the weight.
	 *
	 * @return void
	 */
	public function testAnUnweightedRoundCountsOne(): void {
		$factory = $this->factory(
			objects: ['m-anna' => ['schema' => 'membership', 'object' => ['votingWeight' => 250]]],
			memberships: ['p-anna' => 'm-anna']
		);

		self::assertSame(expected: 1, actual: self::build(factory: $factory, votingMethod: 'for-against-abstain')['weight']);
	}//end testAnUnweightedRoundCountsOne()

	/**
	 * A proxy ballot counts with the delegator's weight, not the proxy's.
	 *
	 * @return void
	 */
	public function testAProxyBallotCarriesTheDelegatorWeight(): void {
		$factory = $this->factory(
			objects: [
				'm-anna' => ['schema' => 'membership', 'object' => ['votingWeight' => 2]],
				'm-bas' => ['schema' => 'membership', 'object' => ['votingWeight' => 40]],
			],
			memberships: ['p-anna' => 'm-anna', 'p-bas' => 'm-bas']
		);

		$ballot = self::build(factory: $factory, votingMethod: VoteBallotFactory::WEIGHTED_METHOD, delegatorId: 'p-bas');
		self::assertSame(expected: 40, actual: $ballot['weight']);
	}//end testAProxyBallotCarriesTheDelegatorWeight()

	/**
	 * A secret weighted ballot is weighted but still names no participant.
	 *
	 * @return void
	 */
	public function testASecretWeightedBallotStaysAnonymous(): void {
		$factory = $this->factory(
			objects: ['m-anna' => ['schema' => 'membership', 'object' => ['votingWeight' => 7]]],
			memberships: ['p-anna' => 'm-anna']
		);

		$vote = self::build(factory: $factory, votingMethod: VoteBallotFactory::WEIGHTED_METHOD, isSecret: true);

		self::assertSame(expected: 7, actual: $vote['weight']);
		self::assertSame(expected: [['register' => 'decidiq', 'schema' => 'voting-round', 'id' => 'round-1']], actual: $vote['relations']);
		self::assertStringNotContainsString(needle: 'p-anna', haystack: json_encode($vote));
	}//end testASecretWeightedBallotStaysAnonymous()

	/**
	 * A factory over a hand-made object service and crosswalk, with a logger that records debug lines.
	 *
	 * @param object $objectService The object service
	 * @param object $crosswalk     The membership crosswalk
	 * @param array<int, array{0: string, 1: array<string, mixed>}> $debug Debug lines, by reference
	 *
	 * @return VoteBallotFactory
	 */
	private function rawFactory(object $objectService, object $crosswalk, array &$debug): VoteBallotFactory {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn(str_repeat('ab', 32));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Service\ObjectService' => $objectService,
				ParticipantToPersonMembershipResolver::class => $crosswalk,
				default => $appConfig,
			}
		);
		$logger = $this->createMock(originalClassName: \Psr\Log\LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			static function (string $message, array $context=[]) use (&$debug): void {
				$debug[] = [$message, $context];
			}
		);

		return new VoteBallotFactory(container: $container, logger: $logger);
	}//end rawFactory()

	/**
	 * A failing crosswalk is logged and the participant's weight, read as a raw array, applies.
	 *
	 * @return void
	 */
	public function testAFailingCrosswalkFallsBackToARawParticipantRow(): void {
		$crosswalk = new class {
			/**
			 * @param string $participantId The participant.
			 * @return array<string, string>
			 */
			public function resolve(string $participantId): array {
				throw new \RuntimeException('no crosswalk');
			}
		};
		$objects = new class {
			/**
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 * @return array<string, mixed>
			 */
			public function find(string $id, mixed $options=null): array {
				return ['votingWeight' => '4'];
			}
		};
		$debug = [];

		$vote = self::build($this->rawFactory($objects, $crosswalk, $debug), 'weighted');

		self::assertSame(4, $vote['weight']);
		self::assertSame(['Decidiq: membership lookup for vote weight failed', ['error' => 'no crosswalk']], $debug[0]);
	}//end testAFailingCrosswalkFallsBackToARawParticipantRow()

	/**
	 * A crosswalk without a membership, and an object service that throws, count one and log the lookup.
	 *
	 * @return void
	 */
	public function testNoMembershipAndAFailingLookupCountOne(): void {
		$crosswalk = new class {
			/**
			 * @param string $participantId The participant.
			 * @return array<string, string>
			 */
			public function resolve(string $participantId): array {
				return ['person' => 'x', 'membership' => ''];
			}
		};
		$objects = new class {
			/**
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 * @return array<string, mixed>
			 */
			public function find(string $id, mixed $options=null): array {
				throw new \RuntimeException('db down');
			}
		};
		$debug = [];

		$vote = self::build($this->rawFactory($objects, $crosswalk, $debug), 'weighted');

		self::assertSame(1, $vote['weight']);
		self::assertSame([['Decidiq: vote weight lookup failed', ['schema' => 'participant', 'error' => 'db down']]], array_values(array_filter($debug, static fn (array $line): bool => $line[0] === 'Decidiq: vote weight lookup failed')));
	}//end testNoMembershipAndAFailingLookupCountOne()
}//end class
