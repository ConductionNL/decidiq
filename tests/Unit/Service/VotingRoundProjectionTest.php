<?php

/**
 * What the public projection of a voting round shows, and when it shows nothing.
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

use OCA\Decidiq\Service\VotingRoundProjection;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\VotingRoundProjection::class)]
#[UsesClass(RegisterOptions::class)]
class VotingRoundProjectionTest extends TestCase {

	/**
	 * Every find(): "register:schema/id".
	 *
	 * @var list<string>
	 */
	private array $finds = [];

	/**
	 * The projection over stored objects.
	 *
	 * @param array<string, array> $objects Object data by "schema/id".
	 *
	 * @return VotingRoundProjection The projection.
	 */
	private function projection(array $objects): VotingRoundProjection {
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('find')->willReturnCallback(
			function (string|int $id, ?ObjectFindOptions $options = null) use ($objects): ?ObjectEntity {
				$extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$this->finds[] = $register . ':' . $schema . '/' . $id;
				if (isset($objects[$schema . '/' . $id]) === false) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setObject($objects[$schema . '/' . $id]);

				return $entity;
			}
		);

		return new VotingRoundProjection($store);
	}//end projection()

	/**
	 * A published open round shows its motion title, tallies and leading option.
	 *
	 * @return void
	 */
	public function testAPublishedRoundShowsItsTallyAndMotion(): void {
		$state = $this->projection([
			'voting-round/r-1' => [
				'lifecycle' => 'published',
				'votingMethod' => 'show-of-hands',
				'votesFor' => '7',
				'votesAgainst' => 3,
				'votesAbstain' => 1,
				'openedAt' => '2026-09-01T10:00:00Z',
				'relations' => [['schema' => 'agenda-item', 'id' => 'ai-1'], ['schema' => 'motion', 'id' => 'mo-1']],
			],
			'decision/mo-1' => ['title' => 'Motion on parking'],
		])->publicState('r-1');

		self::assertSame(
			[
				'motionTitle' => 'Motion on parking',
				'votingMethod' => 'show-of-hands',
				'isOpen' => true,
				'votesFor' => 7,
				'votesAgainst' => 3,
				'votesAbstain' => 1,
				'preselectedOption' => 'for',
				'openedAt' => '2026-09-01T10:00:00Z',
			],
			$state
		);
		self::assertSame(['decidiq:voting-round/r-1', 'decidiq:decision/mo-1'], $this->finds);
	}//end testAPublishedRoundShowsItsTallyAndMotion()

	/**
	 * Secret, unpublished and missing rounds show nothing.
	 *
	 * @return void
	 */
	public function testSecretUnpublishedAndMissingRoundsShowNothing(): void {
		$projection = $this->projection([
			'voting-round/secret' => ['lifecycle' => 'published', 'isSecret' => true],
			'voting-round/open' => ['lifecycle' => 'open'],
			'voting-round/status' => ['status' => 'published', 'closedAt' => '2026-09-01T11:00:00Z'],
		]);

		self::assertNull($projection->publicState('secret'));
		self::assertNull($projection->publicState('open'));
		self::assertNull($projection->publicState('gone'));

		$state = $projection->publicState('status');
		self::assertNotNull($state, 'a status of published counts when there is no lifecycle');
		self::assertFalse($state['isOpen']);
		self::assertSame('', $state['motionTitle']);
		self::assertSame('', $state['votingMethod']);
		self::assertNull($state['openedAt']);
	}//end testSecretUnpublishedAndMissingRoundsShowNothing()

	/**
	 * Only a strict leader is preselected.
	 *
	 * @return void
	 */
	public function testOnlyAStrictLeaderIsPreselected(): void {
		$projection = $this->projection([
			'voting-round/against' => ['lifecycle' => 'published', 'votesFor' => 1, 'votesAgainst' => 4, 'votesAbstain' => 2],
			'voting-round/abstain' => ['lifecycle' => 'published', 'votesFor' => 1, 'votesAgainst' => 1, 'votesAbstain' => 2],
			'voting-round/tie' => ['lifecycle' => 'published', 'votesFor' => 3, 'votesAgainst' => 3, 'votesAbstain' => 1],
			'voting-round/none' => ['lifecycle' => 'published'],
		]);

		self::assertSame('against', $projection->publicState('against')['preselectedOption']);
		self::assertSame('abstain', $projection->publicState('abstain')['preselectedOption']);
		self::assertNull($projection->publicState('tie')['preselectedOption']);
		self::assertNull($projection->publicState('none')['preselectedOption']);
	}//end testOnlyAStrictLeaderIsPreselected()

	/**
	 * Scenario "Preselection does not reveal individual vote identity"
	 * (live-voting-projection): with Voor 18 a new vote changes only the counts
	 * and the preselection; no participant name, uid or single vote is sent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/live-voting-projection/spec.md
	 */
	public function testThePreselectionRevealsNoVoterIdentity(): void {
		$round = [
			'lifecycle' => 'published',
			'votesFor' => 18,
			'votesAgainst' => 5,
			'votesAbstain' => 2,
			'votes' => [['participant' => 'p-anna', 'userId' => 'anna.devries', 'name' => 'Anna de Vries', 'value' => 'for']],
			'participants' => ['anna.devries', 'bert.jansen'],
		];
		$before = $this->projection(['voting-round/r-9' => $round])->publicState('r-9');
		$round['votesAgainst'] = 6;
		$round['votes'][] = ['participant' => 'p-bert', 'userId' => 'bert.jansen', 'name' => 'Bert Jansen', 'value' => 'against'];
		$after = $this->projection(['voting-round/r-9' => $round])->publicState('r-9');

		$allowed = ['motionTitle', 'votingMethod', 'isOpen', 'votesFor', 'votesAgainst', 'votesAbstain', 'preselectedOption', 'openedAt'];
		self::assertSame($allowed, array_keys($after));
		self::assertSame(['votesAgainst' => 6], array_diff_assoc($after, $before), 'only the aggregate count changed');
		self::assertSame('for', $after['preselectedOption']);
		foreach (['anna', 'bert', 'p-anna', 'Jansen'] as $identity) {
			self::assertStringNotContainsStringIgnoringCase($identity, (string)json_encode($after));
		}
	}//end testThePreselectionRevealsNoVoterIdentity()

	/**
	 * A motion relation without an id, or a motion that is gone, gives an empty title.
	 *
	 * @return void
	 */
	public function testAnUnresolvableMotionGivesAnEmptyTitle(): void {
		$projection = $this->projection([
			'voting-round/no-id' => ['lifecycle' => 'published', 'relations' => [['schema' => 'motion'], ['schema' => 'motion', 'id' => 'mo-2']]],
			'voting-round/gone' => ['lifecycle' => 'published', 'relations' => [['schema' => 'motion', 'id' => 'mo-9']]],
		]);

		self::assertSame('', $projection->publicState('no-id')['motionTitle']);
		self::assertSame('', $projection->publicState('gone')['motionTitle']);
		self::assertSame(
			['decidiq:voting-round/no-id', 'decidiq:voting-round/gone', 'decidiq:decision/mo-9'],
			$this->finds,
			'the first motion relation decides; one without an id is not looked up'
		);
	}//end testAnUnresolvableMotionGivesAnEmptyTitle()

	/**
	 * A round the chair showed on the projector is visible, a secret one never is.
	 *
	 * @return void
	 */
	public function testARoundTheChairShowedOnTheProjectorIsVisible(): void {
		$projection = $this->projection([
			'voting-round/shown' => ['lifecycle' => 'open', 'projectionPublished' => true, 'votesFor' => 3],
			'voting-round/secret' => ['lifecycle' => 'open', 'projectionPublished' => true, 'isSecret' => true],
		]);

		$state = $projection->publicState('shown');
		self::assertNotNull($state);
		self::assertSame(3, $state['votesFor']);
		self::assertNull($projection->publicState('secret'));
	}//end testARoundTheChairShowedOnTheProjectorIsVisible()

	/**
	 * Publishing for the projector saves the flag, and refuses a secret or unknown round.
	 *
	 * @return void
	 */
	public function testPublishingForTheProjectorSavesTheFlagAndRefusesSecretRounds(): void {
		$saved = [];
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('find')->willReturnCallback(
			function (string|int $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$data = match ((string)$id) {
					'open' => ['id' => 'open', 'lifecycle' => 'open'],
					'secret' => ['id' => 'secret', 'isSecret' => true],
					default => null,
				};
				if ($data === null) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setObject($data);
				return $entity;
			}
		);
		$store->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object) use (&$saved): ObjectEntity {
				$saved[] = $object;
				return new ObjectEntity();
			}
		);
		$projection = new VotingRoundProjection(objectService: $store);

		self::assertTrue($projection->publishForProjection('open'));
		self::assertFalse($projection->publishForProjection('secret'));
		self::assertFalse($projection->publishForProjection('gone'));
		self::assertCount(1, $saved);
		self::assertTrue($saved[0]['projectionPublished']);
	}//end testPublishingForTheProjectorSavesTheFlagAndRefusesSecretRounds()
}//end class
