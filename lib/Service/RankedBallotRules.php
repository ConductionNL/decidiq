<?php

/**
 * Decidiq Ranked Ballot Rules
 *
 * What a ranked preference round and a ranked ballot must look like
 * (voting-ranked-preference-ballot, REQ-PRF-001 and REQ-PRF-002, issue #1419).
 * Pure: the opener and the caster hand it the request and the round, and it
 * answers with the cleaned options or throws the reason.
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
 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;

/**
 * Options of a ranked round, and the ranking a ballot on it must hold.
 *
 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md
 */
class RankedBallotRules {

	/**
	 * The voting method of a ranked preference round.
	 *
	 * @var string
	 */
	public const METHOD = 'ranked-choice';

	/**
	 * The Vote.value of a ranked ballot.
	 *
	 * @var string
	 */
	public const VALUE = 'ranked';

	/**
	 * The fewest options a ranked round can have.
	 *
	 * @var int
	 */
	private const MIN_OPTIONS = 2;

	/**
	 * The most options a ranked round can have.
	 *
	 * @var int
	 */
	private const MAX_OPTIONS = 20;

	/**
	 * Check the options a round opens with, and clean them.
	 *
	 * A ranked round needs two to twenty options with unique keys and a
	 * label each, and cannot use the tie-break rule chair-decides, because a
	 * casting vote is for or against and cannot name an option. Any other
	 * method takes no options.
	 *
	 * @param string $votingMethod The round's voting method.
	 * @param array<int, mixed> $options The options as requested.
	 * @param string $tieBreakRule The round's resolved tie-break rule.
	 *
	 * @return array<int, array{key: string, label: string, person?: string}> The options to store.
	 *
	 * @throws InvalidArgumentException With the reason, when the options do not fit the method.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
	 */
	public function openingOptions(string $votingMethod, array $options, string $tieBreakRule): array {
		if ($votingMethod !== self::METHOD) {
			return $this->noOptionsOrRefuse(options: $options);
		}

		$this->assertRankedRound(options: $options, tieBreakRule: $tieBreakRule);

		return $this->uniqueOptions(options: $options);
	}//end openingOptions()

	/**
	 * Answer no options for a non-ranked round, refusing any that were given.
	 *
	 * @param array<int, mixed> $options The options as requested.
	 *
	 * @return array<int, mixed> Always empty.
	 *
	 * @throws InvalidArgumentException When options were given.
	 */
	private function noOptionsOrRefuse(array $options): array {
		if ($options !== []) {
			throw new InvalidArgumentException(message: 'Options can only be given for a ranked-choice round');
		}

		return [];

	}//end noOptionsOrRefuse()

	/**
	 * Refuse a ranked round whose tie-break rule or option count does not fit.
	 *
	 * @param array<int, mixed> $options      The options as requested.
	 * @param string            $tieBreakRule The round's resolved tie-break rule.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException With the reason.
	 */
	private function assertRankedRound(array $options, string $tieBreakRule): void {
		if ($tieBreakRule === 'chair-decides') {
			throw new InvalidArgumentException(message: 'In a ranked-choice round the chair cannot break a tie');
		}

		if (count($options) < self::MIN_OPTIONS) {
			throw new InvalidArgumentException(message: 'A ranked-choice round needs at least two options');
		}

		if (count($options) > self::MAX_OPTIONS) {
			throw new InvalidArgumentException(message: 'A ranked-choice round can have at most twenty options');
		}

	}//end assertRankedRound()

	/**
	 * Clean each option and refuse a repeated key.
	 *
	 * @param array<int, mixed> $options The options as requested.
	 *
	 * @return array<int, array{key: string, label: string, person?: string}> The options to store.
	 *
	 * @throws InvalidArgumentException When two options share a key.
	 */
	private function uniqueOptions(array $options): array {
		$clean = [];
		foreach ($options as $option) {
			$entry = $this->option(option: $option);
			if (isset($clean[$entry['key']]) === true) {
				throw new InvalidArgumentException(message: 'Every option of a ranked-choice round needs its own key');
			}

			$clean[$entry['key']] = $entry;
		}

		return array_values($clean);

	}//end uniqueOptions()

	/**
	 * Check a ballot against its round and answer the Vote.value to store.
	 *
	 * On a ranked round the ballot must rank every option exactly once. On
	 * any other round a ranking is refused, and so is the value `ranked`.
	 *
	 * @param array<string, mixed> $round The open round.
	 * @param string $value The value cast.
	 * @param array<int, mixed>|null $ranking The ranking cast, or null.
	 *
	 * @return string The value to store.
	 *
	 * @throws InvalidArgumentException With the reason, when the ballot does not fit the round.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-002-members-rank-candidates-in-order-of-preference-when-voting
	 */
	public function ballotValue(array $round, string $value, ?array $ranking): string {
		if ($this->isRanked(round: $round) === false) {
			if ($ranking !== null || $value === self::VALUE) {
				throw new InvalidArgumentException(message: 'A ranking can only be cast on a ranked-choice round');
			}

			return $value;
		}

		$this->assertFullRanking(round: $round, ranking: $ranking);

		return self::VALUE;
	}//end ballotValue()

	/**
	 * Refuse a ranking that does not rank every option of the round exactly once.
	 *
	 * @param array<string, mixed>     $round   The voting round.
	 * @param array<int, string>|null  $ranking The submitted ranking.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the ranking is missing or not a full ranking.
	 */
	private function assertFullRanking(array $round, ?array $ranking): void {
		if ($ranking === null || (new BordaCount())->isFullRanking(ranking: $ranking, keys: $this->optionKeys(round: $round)) === false) {
			throw new InvalidArgumentException(message: 'Every option must be ranked exactly once');
		}
	}//end assertFullRanking()

	/**
	 * The option keys of a round, in their stored order.
	 *
	 * @param array $round The voting round
	 *
	 * @return string[]
	 */
	private function optionKeys(array $round): array {
		$keys = [];
		foreach ((array)($round['options'] ?? []) as $option) {
			if (is_array($option) === true) {
				$keys[] = (string)($option['key'] ?? '');
			}
		}

		return $keys;
	}//end optionKeys()

	/**
	 * Whether a round is counted as a ranked ballot: a ranked-choice round
	 * that carries its options. A ranked-choice round opened before rounds
	 * had options holds for, against and abstain votes, and keeps being
	 * cast and counted that way.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return bool True for a ranked ballot round.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-002-members-rank-candidates-in-order-of-preference-when-voting
	 */
	public function isRanked(array $round): bool {
		return ($round['votingMethod'] ?? '') === self::METHOD && (array)($round['options'] ?? []) !== [];
	}//end isRanked()

	/**
	 * Count the ranked ballots of a round with the Borda count.
	 *
	 * Only votes cast as a ranking count; a for, against or abstain vote left
	 * over from before the round had options is not a ranking and is skipped.
	 *
	 * @param array<string, mixed>       $round The round, with its options.
	 * @param array<int, array<mixed>>   $votes The serialised votes of the round.
	 *
	 * @return array<string, mixed> The Borda outcome: result, rankingResult, winningOption, tiedOptions and counted.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-003-borda-count-tallying-determines-the-winner
	 */
	public function countRankings(array $round, array $votes): array {
		$ballots = [];
		foreach ($votes as $vote) {
			if (($vote['value'] ?? '') === self::VALUE && is_array($vote['ranking'] ?? null) === true) {
				$ballots[] = $vote['ranking'];
			}
		}

		return (new BordaCount())->count(options: (array)($round['options'] ?? []), ballots: $ballots);
	}//end countRankings()

	/**
	 * Clean one option.
	 *
	 * @param mixed $option The option as requested.
	 *
	 * @return array{key: string, label: string, person?: string} The option.
	 *
	 * @throws InvalidArgumentException When it has no key or no label.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-prf-001-chair-can-open-a-votinground-with-method-ranked-choice
	 */
	private function option(mixed $option): array {
		$key = '';
		$label = '';
		$person = '';
		if (is_array($option) === true) {
			$key = trim((string)($option['key'] ?? ''));
			$label = trim((string)($option['label'] ?? ''));
			$person = trim((string)($option['person'] ?? ''));
		}

		if ($key === '' || $label === '') {
			throw new InvalidArgumentException(message: 'Every option of a ranked-choice round needs a key and a label');
		}

		$entry = ['key' => $key, 'label' => $label];
		if ($person !== '') {
			$entry['person'] = $person;
		}

		return $entry;
	}//end option()
}//end class
