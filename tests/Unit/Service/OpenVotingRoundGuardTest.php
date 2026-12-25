<?php

/**
 * Tests for OpenVotingRoundGuard.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\ObjectRelationFilter;
use OCA\Decidiq\Service\OpenVotingRoundGuard;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A motion or amendment has at most one round taking votes.
 */
#[CoversClass(OpenVotingRoundGuard::class)]
#[UsesClass(ObjectRelationFilter::class)]
class OpenVotingRoundGuardTest extends TestCase {

	/**
	 * A voting round entity double that serialises to the given row, linked to mot-1 unless the row says otherwise.
	 *
	 * @param array<string, mixed> $row The round
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function round(array $row): ObjectEntity&MockObject {
		$entity = $this->createMock(type: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(array_merge(
			['relations' => [['register' => 'decidiq', 'schema' => 'motion', 'id' => 'mot-1']]],
			$row
		));
		return $entity;

	}//end round()

	/**
	 * The guard over an object service that answers these rounds.
	 *
	 * @param array<int, ObjectEntity> $rounds The rounds findAll answers
	 *
	 * @return OpenVotingRoundGuard
	 */
	private function guardOver(array $rounds): OpenVotingRoundGuard {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->once())
			->method('findAll')
			->with(['filters' => ['register' => 'decidiq', 'schema' => 'voting-round', '_relations.relations' => 'mot-1'], 'limit' => 1000])
			->willReturn($rounds);
		return new OpenVotingRoundGuard(objectService: $objects);

	}//end guardOver()

	/**
	 * A motion that already has an open round cannot get a second one.
	 *
	 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
	 *
	 * @return void
	 */
	public function testASecondOpenRoundOnTheSameMotionIsRefused(): void {
		$guard = $this->guardOver(rounds: [$this->round(row: ['openedAt' => '2026-12-23T10:00:00+00:00', 'closedAt' => null, 'result' => null])]);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'There is already an open voting round for this item.');

		$guard->assertNoOpenRound(subjectId: 'mot-1', subjectType: 'motion');

	}//end testASecondOpenRoundOnTheSameMotionIsRefused()

	/**
	 * A round whose close time is still ahead takes votes, so it blocks a new one.
	 *
	 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
	 *
	 * @return void
	 */
	public function testARoundClosingLaterStillBlocksANewOne(): void {
		$future = (new DateTimeImmutable(datetime: '+1 hour'))->format(format: DATE_ATOM);
		$guard = $this->guardOver(rounds: [$this->round(row: ['openedAt' => '2026-12-23T10:00:00+00:00', 'closedAt' => $future, 'result' => null])]);

		$this->expectException(exception: RuntimeException::class);

		$guard->assertNoOpenRound(subjectId: 'mot-1', subjectType: 'motion');

	}//end testARoundClosingLaterStillBlocksANewOne()

	/**
	 * A round with a result, a past or unreadable close time, no opening, or on another subject does not block a new round.
	 *
	 * @spec openspec/specs/voting-round-management/spec.md#requirement-req-vrm-001-chair-opens-a-votinground-for-a-motion-in-lifecycle-voting
	 *
	 * @return void
	 */
	public function testOnlyARoundThatStillTakesVotesBlocksANewOne(): void {
		$guard = $this->guardOver(rounds: [
			$this->round(row: ['openedAt' => '2026-12-23T10:00:00+00:00', 'closedAt' => null, 'result' => 'adopted']),
			$this->round(row: ['openedAt' => '2026-12-23T10:00:00+00:00', 'closedAt' => '2026-12-23T10:05:00+00:00', 'result' => null]),
			$this->round(row: ['openedAt' => null, 'closedAt' => null, 'result' => null]),
			$this->round(row: ['openedAt' => '2026-12-23T10:00:00+00:00', 'closedAt' => 'not a date', 'result' => null]),
			$this->round(row: ['openedAt' => '2026-12-23T10:00:00+00:00', 'result' => null, 'relations' => [['register' => 'decidiq', 'schema' => 'motion', 'id' => 'mot-2']]]),
		]);

		$guard->assertNoOpenRound(subjectId: 'mot-1', subjectType: 'motion');

		$this->addToAssertionCount(count: 1);

	}//end testOnlyARoundThatStillTakesVotesBlocksANewOne()
}//end class
