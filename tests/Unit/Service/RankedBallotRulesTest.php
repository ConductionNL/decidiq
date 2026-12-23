<?php

/**
 * Unit tests for RankedBallotRules: cleaning the options of a ranked-choice round.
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
 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\RankedBallotRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Decidiq\Service\BordaCount;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for RankedBallotRules.
 */
#[CoversClass(\OCA\Decidiq\Service\RankedBallotRules::class)]
#[UsesClass(BordaCount::class)]
class RankedBallotRulesTest extends TestCase {

	/**
	 * Options are trimmed and keep the person they name.
	 *
	 * @return void
	 */
	public function testOptionsAreCleanedAndKeepTheirPerson(): void {
		$this->assertSame(
			[['key' => 'a', 'label' => 'Anna', 'person' => 'p-anna'], ['key' => 'b', 'label' => 'Bas']],
			(new RankedBallotRules())->openingOptions(
				RankedBallotRules::METHOD,
				[['key' => ' a ', 'label' => ' Anna ', 'person' => ' p-anna '], ['key' => 'b', 'label' => 'Bas', 'person' => ' ']],
				'revote'
			)
		);
	}//end testOptionsAreCleanedAndKeepTheirPerson()

	/**
	 * An option without a key or a label, or that is no option at all, is refused.
	 *
	 * @return void
	 */
	public function testAnOptionWithoutKeyOrLabelIsRefused(): void {
		foreach ([['key' => 'a'], ['label' => 'Anna'], 'Anna'] as $bad) {
			try {
				(new RankedBallotRules())->openingOptions(RankedBallotRules::METHOD, [['key' => 'b', 'label' => 'Bas'], $bad], 'revote');
				$this->fail('An incomplete option was accepted');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('Every option of a ranked-choice round needs a key and a label', $e->getMessage());
			}
		}
	}//end testAnOptionWithoutKeyOrLabelIsRefused()

	/**
	 * Only ranked votes are counted; a left-over for vote is skipped.
	 *
	 * @return void
	 */
	public function testCountRankingsCountsOnlyRankedVotes(): void {
		$round = ['votingMethod' => RankedBallotRules::METHOD, 'options' => [['key' => 'a', 'label' => 'Anna'], ['key' => 'b', 'label' => 'Bas']]];
		$votes = [
			['value' => RankedBallotRules::VALUE, 'ranking' => ['a', 'b']],
			['value' => RankedBallotRules::VALUE, 'ranking' => ['a', 'b']],
			['value' => 'for'],
		];

		$outcome = (new RankedBallotRules())->countRankings(round: $round, votes: $votes);

		$this->assertSame(expected: 2, actual: $outcome['counted']);
		$this->assertSame(expected: 'a', actual: $outcome['winningOption']);
	}//end testCountRankingsCountsOnlyRankedVotes()

}//end class
