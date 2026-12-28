<?php

/**
 * Decidiq Voting History Rows
 *
 * Builds the per-round rows of a member's voting history and renders them as CSV.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Pure helpers: one row per vote a member cast in a closed round, and the CSV of those rows.
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
final class VotingHistoryRows {

	/**
	 * The CSV columns, in the order the export writes them.
	 *
	 * @var string[]
	 */
	public const COLUMNS = ['round_date', 'motion_title', 'motion_type', 'vote_value', 'is_proxy', 'delegator_name'];

	/**
	 * One history row for a vote cast in a round of a motion.
	 *
	 * @param array<string,mixed> $round  The closed voting round.
	 * @param array<string,mixed> $motion The motion the round belongs to.
	 * @param array<string,mixed> $vote   The vote the member cast in the round.
	 *
	 * @return array<string,mixed> The row, keyed by COLUMNS plus the motion id for the link.
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 */
	public static function row(array $round, array $motion, array $vote): array {
		$isProxy   = (bool)($vote['isProxy'] ?? false);
		$delegator = '';
		if ($isProxy === true) {
			$delegator = self::delegatorName(relations: ($vote['relations'] ?? []));
		}

		return [
			'round_date'     => (string)($round['closedAt'] ?? ''),
			'motion_title'   => (string)($motion['title'] ?? ''),
			'motion_type'    => (string)($motion['motionType'] ?? ''),
			'vote_value'     => (string)($vote['value'] ?? ''),
			'is_proxy'       => $isProxy,
			'delegator_name' => $delegator,
			'motion_id'      => (string)($motion['id'] ?? ($motion['uuid'] ?? '')),
		];
	}//end row()

	/**
	 * Order rows newest round first.
	 *
	 * @param array<int,array<string,mixed>> $rows The history rows.
	 *
	 * @return array<int,array<string,mixed>> The rows sorted by round date, newest first.
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 */
	public static function newestFirst(array $rows): array {
		usort($rows, static fn (array $a, array $b): int => strcmp((string)$b['round_date'], (string)$a['round_date']));

		return $rows;
	}//end newestFirst()

	/**
	 * Render rows as CSV: a header line, then one line per row, fields quoted when they need it.
	 *
	 * @param array<int,array<string,mixed>> $rows The history rows.
	 *
	 * @return string The CSV text.
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 */
	public static function toCsv(array $rows): string {
		$lines = [implode(',', self::COLUMNS)];
		foreach ($rows as $row) {
			$fields = [];
			foreach (self::COLUMNS as $column) {
				$fields[] = self::field(value: self::text(value: ($row[$column] ?? '')));
			}

			$lines[] = implode(',', $fields);
		}

		return implode("\r\n", $lines)."\r\n";
	}//end toCsv()

	/**
	 * A cell value as text: booleans as the words true and false.
	 *
	 * @param mixed $value The cell value.
	 *
	 * @return string The text.
	 */
	private static function text(mixed $value): string {
		if (is_bool($value) === true) {
			if ($value === true) {
				return 'true';
			}

			return 'false';
		}

		return (string)$value;
	}//end text()

	/**
	 * Quote a CSV field when it holds a comma, quote or line break, and defuse a spreadsheet formula.
	 *
	 * @param string $value The raw field.
	 *
	 * @return string The field as written to the CSV.
	 */
	private static function field(string $value): string {
		// A leading = + - @ is read as a formula by spreadsheets; a leading quote makes it text.
		if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) === true) {
			$value = "'".$value;
		}

		if (preg_match('/[",\r\n]/', $value) === 1) {
			return '"'.str_replace('"', '""', $value).'"';
		}

		return $value;
	}//end field()

	/**
	 * The name of the participant a proxy ballot was cast for, from its delegator relation.
	 *
	 * @param mixed $relations The relations of the vote.
	 *
	 * @return string The delegator's name, or an empty string when none is named.
	 */
	private static function delegatorName(mixed $relations): string {
		foreach (($relations ?? []) as $relation) {
			if (is_array($relation) === true && ($relation['type'] ?? '') === 'delegator') {
				return (string)($relation['name'] ?? ($relation['title'] ?? ''));
			}
		}

		return '';
	}//end delegatorName()
}//end class
