<?php

/**
 * Decidiq Borda Count
 *
 * Counts the ballots of a ranked preference round (voting-ranked-preference-
 * ballot, REQ-PRF-003, issue #1419). With N options a first place earns N
 * minus 1 points and a last place 0. The option with the most points wins;
 * when two or more share the top score the round is tied, and a round with no
 * ballots is invalid.
 *
 * Pure on purpose: no OpenRegister, no container. The tally hands it the
 * round's options and ballots, and it answers with the points, ranks and
 * result.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * A Borda count over full rankings.
 *
 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
 */
class BordaCount {

	/**
	 * Count the ballots.
	 *
	 * A ballot that is not a full ranking of the round's options (it leaves
	 * one out, names one twice, or names one the round does not have) is
	 * skipped: the cast endpoint already refuses such a ballot, so one here
	 * can only have been written around it, and counting it would change
	 * what the others mean.
	 *
	 * @param array<int, array{key: string, label?: string}> $options The round's options.
	 * @param array<int, array<int, string>> $ballots Each ballot's ranking, first preference first.
	 *
	 * @return array{
	 *     rankingResult: array<int, array{key: string, label: string, points: int, rank: int}>,
	 *     winningOption: string,
	 *     tiedOptions: array<int, string>,
	 *     result: string,
	 *     counted: int
	 * } The ranking, the winner ('' on a tie or with no ballots) and the result.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
	 */
	public function count(array $options, array $ballots): array {
		[$labels, $points] = $this->zeroedPoints(options: $options);
		[$points, $counted] = $this->tally(points: $points, ballots: $ballots);

		$ranking = $this->rankRows(labels: $labels, points: $points);

		return $this->outcomeOf(ranking: $ranking, counted: $counted);
	}//end count()

	/**
	 * The label and a zero point total for every option, both keyed by option key.
	 *
	 * @param array<int, array{key: string, label?: string}> $options The ballot options.
	 *
	 * @return array{0: array<string, string>, 1: array<string, int>} The labels and the zeroed points.
	 */
	private function zeroedPoints(array $options): array {
		$labels = [];
		$points = [];
		foreach ($options as $option) {
			$key = (string)$option['key'];
			$labels[$key] = (string)($option['label'] ?? $key);
			$points[$key] = 0;
		}

		return [$labels, $points];
	}//end zeroedPoints()

	/**
	 * Add the Borda points of every full ranking to the totals.
	 *
	 * @param array<string, int>   $points  The point total per option key.
	 * @param array<int, string[]> $ballots The rankings, best option first.
	 *
	 * @return array{0: array<string, int>, 1: int} The points and how many ballots counted.
	 */
	private function tally(array $points, array $ballots): array {
		$optionCount = count($points);
		$counted     = 0;
		foreach ($ballots as $ranking) {
			if ($this->isFullRanking(ranking: $ranking, keys: array_keys($points)) === false) {
				continue;
			}

			$counted++;
			foreach (array_values($ranking) as $position => $key) {
				$points[$key] += ($optionCount - 1 - $position);
			}
		}

		return [$points, $counted];
	}//end tally()

	/**
	 * Whether a ranking names every option exactly once and nothing else.
	 *
	 * @param mixed $ranking The ranking.
	 * @param array<int, string> $keys The round's option keys.
	 *
	 * @return bool True for a full ranking.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-002-members-rank-candidates-in-order-of-preference-when-voting
	 */
	public function isFullRanking(mixed $ranking, array $keys): bool {
		if (is_array($ranking) === false || count($ranking) !== count($keys)) {
			return false;
		}

		$named = self::rankedKeys(ranking: $ranking);
		if ($named === null) {
			return false;
		}

		return self::namesEveryKeyOnce(named: $named, keys: $keys);
	}//end isFullRanking()

	/**
	 * The ranking's entries as option keys, or null when one is not a scalar.
	 *
	 * @param array<mixed> $ranking The submitted ranking.
	 *
	 * @return array<int, string>|null The keys in ranking order.
	 */
	private static function rankedKeys(array $ranking): ?array {
		$named = [];
		foreach (array_values($ranking) as $key) {
			if (is_scalar($key) === false) {
				return null;
			}

			$named[] = (string)$key;
		}

		return $named;
	}//end rankedKeys()

	/**
	 * Whether the named keys are the round's option keys, each exactly once.
	 *
	 * @param array<int, string> $named The keys the ranking names.
	 * @param array<int, string> $keys  The round's option keys.
	 *
	 * @return bool True when the two sets match without repeats.
	 */
	private static function namesEveryKeyOnce(array $named, array $keys): bool {
		return count(array_unique($named)) === count($named)
			&& array_diff($named, $keys) === []
			&& array_diff($keys, $named) === [];
	}//end namesEveryKeyOnce()

	/**
	 * The options in ranking order: most points first, and equal points in the
	 * order the options were declared in.
	 *
	 * @param array<string, int> $points The points per option key, in declared order.
	 *
	 * @return array<int, string> The option keys in ranking order.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
	 */
	private function orderByPoints(array $points): array {
		// Stable: equal points keep the order the options were declared in.
		$declared = array_flip(array_keys($points));
		$order = array_keys($points);
		usort(
			$order,
			static function (string $left, string $right) use ($points, $declared): int {
				$byPoints = ($points[$right] <=> $points[$left]);
				if ($byPoints !== 0) {
					return $byPoints;
				}

				return ($declared[$left] <=> $declared[$right]);
			}
		);

		return $order;
	}//end orderByPoints()

	/**
	 * The ranking rows; options on equal points share the rank of the first of them.
	 *
	 * @param array<string, string> $labels The label per option key.
	 * @param array<string, int>    $points The points per option key.
	 *
	 * @return array<int, array{key: string, label: string, points: int, rank: int}> The rows, first rank first.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
	 */
	private function rankRows(array $labels, array $points): array {
		$ranking = [];
		$rank = 0;
		$previous = null;
		foreach ($this->orderByPoints(points: $points) as $position => $key) {
			if ($points[$key] !== $previous) {
				$rank = ($position + 1);
				$previous = $points[$key];
			}

			$ranking[] = ['key' => $key, 'label' => $labels[$key], 'points' => $points[$key], 'rank' => $rank];
		}

		return $ranking;
	}//end rankRows()

	/**
	 * Decide the result from the ranking: invalid without ballots, tied when
	 * more than one option ranks first, adopted otherwise.
	 *
	 * @param array<int, array{key: string, label: string, points: int, rank: int}> $ranking The ranking rows.
	 * @param int                                                                    $counted How many ballots were counted.
	 *
	 * @return array{
	 *     rankingResult: array<int, array{key: string, label: string, points: int, rank: int}>,
	 *     winningOption: string,
	 *     tiedOptions: array<int, string>,
	 *     result: string,
	 *     counted: int
	 * } The outcome.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
	 */
	private function outcomeOf(array $ranking, int $counted): array {
		$outcome = ['rankingResult' => $ranking, 'winningOption' => '', 'tiedOptions' => [], 'result' => 'invalid', 'counted' => $counted];
		if ($counted === 0 || $ranking === []) {
			return $outcome;
		}

		$top = array_values(array_filter($ranking, static fn (array $row): bool => $row['rank'] === 1));
		if (count($top) > 1) {
			$outcome['tiedOptions'] = array_column($top, 'key');
			$outcome['result'] = 'tied';
			return $outcome;
		}

		$outcome['winningOption'] = $top[0]['key'];
		$outcome['result'] = 'adopted';

		return $outcome;
	}//end outcomeOf()
}//end class
