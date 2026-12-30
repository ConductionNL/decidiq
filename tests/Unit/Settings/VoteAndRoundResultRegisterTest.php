<?php

/**
 * Register test: a voting round records its result and a vote keeps its typed fields.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The shipped voting round and vote schemas accept a recorded result and refuse a wrongly typed count or value.
 *
 * @spec openspec/specs/schemas-and-data-model/spec.md
 */
class VoteAndRoundResultRegisterTest extends TestCase {

	/**
	 * Scenario "VotingRound result recorded": counts are integers and the result is an enum value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-007-votinground-schema
	 */
	public function testAVotingRoundResultKeepsIntegerCountsAndAnEnumResult(): void {
		$round = [
			'votingMethod' => 'for-against-abstain',
			'isSecret'     => true,
			'result'       => 'adopted',
			'votesFor'     => 28,
			'votesAgainst' => 3,
			'votesAbstain' => 2,
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'voting-round', payload: $round));

		$wrongCount = $round;
		$wrongCount['votesFor'] = '28';
		self::assertSame(
			['votesFor is not of type integer'],
			MergedRegisterSchema::violations(slug: 'voting-round', payload: $wrongCount)
		);

		$wrongResult = $round;
		$wrongResult['result'] = 'approved';
		self::assertSame(
			['result is not one of the enum values'],
			MergedRegisterSchema::violations(slug: 'voting-round', payload: $wrongResult)
		);

	}//end testAVotingRoundResultKeepsIntegerCountsAndAnEnumResult()

	/**
	 * Scenarios "Vote cast in a VotingRound" and "Proxy vote recorded": the value is an enum and isProxy a boolean.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-008-vote-schema
	 */
	public function testAVoteKeepsAnEnumValueAndABooleanProxyFlag(): void {
		$vote = ['value' => 'for', 'castAt' => '2026-12-01T10:00:00+00:00', 'isProxy' => true];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'vote', payload: $vote));

		$wrongValue = $vote;
		$wrongValue['value'] = 'maybe';
		self::assertSame(
			['value is not one of the enum values'],
			MergedRegisterSchema::violations(slug: 'vote', payload: $wrongValue)
		);

		$wrongProxy = $vote;
		$wrongProxy['isProxy'] = 'true';
		self::assertSame(
			['isProxy is not of type boolean'],
			MergedRegisterSchema::violations(slug: 'vote', payload: $wrongProxy)
		);

	}//end testAVoteKeepsAnEnumValueAndABooleanProxyFlag()

}//end class
