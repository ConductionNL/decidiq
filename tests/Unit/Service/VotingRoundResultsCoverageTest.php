<?php

/**
 * Tests for VotingRoundResults: show-of-hands counts against attendance, an
 * unknown round, and a tally of a round that does not exist.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-system/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MotionService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VotingRoundResults;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Show-of-hands attendance checks and missing rounds.
 */
#[CoversClass(\OCA\Decidiq\Service\VotingRoundResults::class)]
#[UsesClass(\OCA\Decidiq\Service\AmendmentOrderService::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRelationFilter::class)]
#[UsesClass(\OCA\Decidiq\Service\SavedObjectNormaliser::class)]
#[UsesClass(\OCA\Decidiq\Service\VotingResultCalculator::class)]
#[UsesClass(\OCA\Decidiq\Service\EffectiveVoteRules::class)]
#[UsesClass(\OCA\Decidiq\Service\VoteTally::class)]
#[UsesClass(RegisterOptions::class)]
class VotingRoundResultsCoverageTest extends TestCase {

	/**
	 * Saved objects.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The participant resolver.
	 *
	 * @var ParticipantResolver&MockObject
	 */
	private ParticipantResolver&MockObject $participants;

	/**
	 * The `_rbac` flag of each save, in order.
	 *
	 * @var array<int, bool>
	 */
	private array $savedRbac = [];

	/**
	 * A show-of-hands round voting on motion mo-1.
	 *
	 * @return array<string, mixed>
	 */
	private static function round(): array {
		return [
			'id' => 'round-1',
			'votingMethod' => 'show-of-hands',
			'voteThreshold' => 'simple-majority',
			'abstentionHandling' => 'exclude',
			'tieBreakRule' => 'rejected',
			'relations' => [['schema' => 'motion', 'id' => 'mo-1']],
		];
	}//end round()

	/**
	 * An entity serialising to the given data.
	 *
	 * @param array<string, mixed> $data The data
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * The service over a stored round (or none) and a motion in meeting meet-1.
	 *
	 * @param array<string, mixed>|null $round The stored round
	 * @param IL10N|null                $l10n  The translator
	 *
	 * @return VotingRoundResults
	 */
	private function results(?array $round, ?IL10N $l10n=null): VotingRoundResults {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			fn (int|string $id) => match ($id) {
				'round-1' => ($round === null ? null : $this->entity($round)),
				'mo-1' => $this->entity(['id' => 'mo-1', 'meeting' => 'meet-1']),
				default => null,
			}
		);
		$objects->method('findAll')->willReturn([]);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, mixed $options=null, bool $_rbac=true): ObjectEntity {
				$this->saved[] = $object;
				$this->savedRbac[] = $_rbac;
				return $this->entity($object);
			}
		);

		$this->participants = $this->createMock(ParticipantResolver::class);

		return new VotingRoundResults(
			motionService: $this->createMock(MotionService::class),
			participantResolver: $this->participants,
			objectService: $objects,
			l10n: $l10n
		);
	}//end results()

	/**
	 * Saving counts on an unknown round is refused.
	 *
	 * @return void
	 */
	public function testShowOfHandsOnAnUnknownRoundIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Voting round not found.');

		$this->results(round: null)->saveShowOfHands(votingRoundId: 'round-1', votesFor: 1, votesAgainst: 0, votesAbstain: 0);
	}//end testShowOfHandsOnAnUnknownRoundIsRefused()

	/**
	 * Counts above the active participants (those without leftAt) are refused, in English without a translator.
	 *
	 * @return void
	 */
	public function testCountsAboveActiveAttendanceAreRefused(): void {
		$results = $this->results(round: self::round());
		$this->participants->expects($this->once())->method('resolveMeetingParticipants')->with('meet-1')->willReturn(
			[['id' => 'a'], ['id' => 'b', 'leftAt' => null], ['id' => 'c', 'leftAt' => '2026-01-01T10:00:00Z']]
		);

		try {
			$results->saveShowOfHands(votingRoundId: 'round-1', votesFor: 2, votesAgainst: 1, votesAbstain: 0);
			$this->fail('Expected a refusal.');
		} catch (RuntimeException $e) {
			$this->assertSame('The entered counts (3) exceed the number of active participants (2)', $e->getMessage());
		}

		$this->assertSame([], $this->saved);
	}//end testCountsAboveActiveAttendanceAreRefused()

	/**
	 * The refusal goes through the translator when there is one.
	 *
	 * @return void
	 */
	public function testTheRefusalIsTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())->method('t')
			->with('The entered counts (%1$d) exceed the number of active participants (%2$d)', [5, 1])
			->willReturn('Vertaald');
		$results = $this->results(round: self::round(), l10n: $l10n);
		$this->participants->method('resolveMeetingParticipants')->willReturn([['id' => 'a']]);

		$this->expectExceptionMessage('Vertaald');
		$results->saveShowOfHands(votingRoundId: 'round-1', votesFor: 5, votesAgainst: 0, votesAbstain: 0);
	}//end testTheRefusalIsTranslated()

	/**
	 * Counts equal to the active attendance are saved with the computed result.
	 *
	 * @return void
	 */
	public function testCountsWithinAttendanceAreSaved(): void {
		$results = $this->results(round: self::round());
		$this->participants->method('resolveMeetingParticipants')->willReturn([['id' => 'a'], ['id' => 'b'], ['id' => 'c', 'leftAt' => 'x']]);

		$saved = $results->saveShowOfHands(votingRoundId: 'round-1', votesFor: 2, votesAgainst: 0, votesAbstain: 0);

		$this->assertSame(2, $saved['votesFor']);
		$this->assertSame('adopted', $saved['result']);
		$this->assertCount(1, $this->saved);
		// The meeting's secretary enters the tally on a round the chair opened:
		// VotingRoundGuard decided, so the save skips OpenRegister's RBAC.
		$this->assertSame([false], $this->savedRbac);
	}//end testCountsWithinAttendanceAreSaved()

	/**
	 * With no active participants at all there is nothing to check against.
	 *
	 * @return void
	 */
	public function testNoActiveParticipantsSkipsTheCheck(): void {
		$results = $this->results(round: self::round());
		$this->participants->method('resolveMeetingParticipants')->willReturn([['id' => 'c', 'leftAt' => 'x']]);

		$saved = $results->saveShowOfHands(votingRoundId: 'round-1', votesFor: 9, votesAgainst: 0, votesAbstain: 0);
		$this->assertSame(9, $saved['votesFor']);
	}//end testNoActiveParticipantsSkipsTheCheck()

	/**
	 * Tallying a round that does not exist computes from no votes and saves nothing.
	 *
	 * @return void
	 */
	public function testTallyOfAnUnknownRoundSavesNothing(): void {
		$tally = $this->results(round: null)->tally(votingRoundId: 'round-1');

		$this->assertSame(0, $tally['total']);
		$this->assertSame([], $this->saved);
	}//end testTallyOfAnUnknownRoundSavesNothing()
}//end class
