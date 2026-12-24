<?php

/**
 * Threshold tests for VotingResultCalculator written rounds.
 *
 * @category Tests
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VotingResultCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Three-quarters, unanimous and weightless written rounds under the threshold rule.
 */
#[CoversClass(\OCA\Decidiq\Service\VotingResultCalculator::class)]
class VotingResultCalculatorCoverageTest extends TestCase {

	/**
	 * A threshold round with four members of the given weight.
	 *
	 * @param string $threshold The vote threshold.
	 * @param float  $weight    Every member's voting weight.
	 *
	 * @return array<string, mixed>
	 */
	private static function round(string $threshold, float $weight=1.0): array {
		$electorate = [];
		foreach (['m1', 'm2', 'm3', 'm4'] as $membership) {
			$electorate[] = ['membership' => $membership, 'votingWeight' => $weight];
		}

		return ['electorate' => $electorate, 'writtenRule' => 'threshold', 'voteThreshold' => $threshold];
	}//end round()

	/**
	 * Three of four is exactly three quarters; with two against it can no longer be reached.
	 *
	 * @return void
	 */
	public function testThreeQuartersIsMetAtExactlyThreeQuarters(): void {
		$calculator = new VotingResultCalculator();
		$round = self::round(threshold: 'qualified-majority-three-quarters');

		$adopted = $calculator->computeWritten(round: $round, answers: ['m1' => 'for', 'm2' => 'for', 'm3' => 'for', 'm4' => 'against']);
		self::assertSame('adopted', $adopted['result']);

		$rejected = $calculator->computeWritten(round: $round, answers: ['m1' => 'for', 'm2' => 'against', 'm3' => 'against']);
		self::assertSame('rejected', $rejected['result']);
		self::assertSame('outcome-settled', $rejected['closeReason']);
	}//end testThreeQuartersIsMetAtExactlyThreeQuarters()

	/**
	 * Two of three is exactly two thirds; one of three is not.
	 *
	 * @return void
	 */
	public function testTwoThirdsIsMetAtExactlyTwoThirds(): void {
		$calculator = new VotingResultCalculator();
		$round = self::round(threshold: 'qualified-majority-two-thirds');
		array_pop($round['electorate']);

		$adopted = $calculator->computeWritten(round: $round, answers: ['m1' => 'for', 'm2' => 'for', 'm3' => 'against']);
		self::assertSame('adopted', $adopted['result']);

		$rejected = $calculator->computeWritten(round: $round, answers: ['m1' => 'for', 'm2' => 'against', 'm3' => 'against']);
		self::assertSame('rejected', $rejected['result']);
	}//end testTwoThirdsIsMetAtExactlyTwoThirds()

	/**
	 * A unanimous threshold needs the whole electorate's weight.
	 *
	 * @return void
	 */
	public function testAUnanimousThresholdNeedsEveryWeight(): void {
		$calculator = new VotingResultCalculator();
		$round = self::round(threshold: 'unanimous');

		$all = $calculator->computeWritten(round: $round, answers: ['m1' => 'for', 'm2' => 'for', 'm3' => 'for', 'm4' => 'for']);
		self::assertSame('adopted', $all['result']);

		$one = $calculator->computeWritten(round: $round, answers: ['m1' => 'for', 'm2' => 'for', 'm3' => 'for', 'm4' => 'against']);
		self::assertSame('rejected', $one['result']);
	}//end testAUnanimousThresholdNeedsEveryWeight()

	/**
	 * An electorate without any weight never adopts.
	 *
	 * @return void
	 */
	public function testAWeightlessElectorateNeverAdopts(): void {
		$calculator = new VotingResultCalculator();

		$result = $calculator->computeWritten(
			round: self::round(threshold: 'simple-majority', weight: 0.0),
			answers: ['m1' => 'for', 'm2' => 'for', 'm3' => 'for', 'm4' => 'for']
		);

		self::assertSame('rejected', $result['result']);
		self::assertSame(0.0, $result['base']);
	}//end testAWeightlessElectorateNeverAdopts()
}//end class
