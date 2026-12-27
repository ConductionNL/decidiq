<?php

/**
 * Decidiq AgendaCsv
 *
 * Renders the agenda items of one meeting as CSV: one row per item, in
 * agenda order, with the columns of the agenda export.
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
 * @spec openspec/specs/agenda-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * The agenda as CSV.
 *
 * @spec openspec/specs/agenda-publication/spec.md
 */
final class AgendaCsv {

	/**
	 * The column headings, in order.
	 *
	 * @var array<int, string>
	 */
	public const COLUMNS = ['Nummer', 'Titel', 'Type', 'Duur (min)', 'Spreker', 'Bijlagen'];

	/**
	 * Escapes each cell so a spreadsheet never reads one as a formula.
	 *
	 * @var CsvCell
	 */
	private readonly CsvCell $cells;

	/**
	 * Constructor.
	 *
	 * @param CsvCell|null $cells The cell escaper
	 */
	public function __construct(?CsvCell $cells=null) {
		$this->cells = ($cells ?? new CsvCell());
	}//end __construct()

	/**
	 * The agenda as CSV text.
	 *
	 * @param array<int, array<string, mixed>> $items       The agenda items of one meeting
	 * @param array<string, array<int, string>> $attachments The attachment file names, by agenda item id
	 *
	 * @return string The CSV, a heading row first, lines ended by CRLF
	 *
	 * @spec openspec/specs/agenda-publication/spec.md
	 */
	public function render(array $items, array $attachments=[]): string {
		usort($items, static fn (array $a, array $b): int => ((int)($a['orderNumber'] ?? 0) <=> (int)($b['orderNumber'] ?? 0)));

		$rows = [self::COLUMNS];
		foreach ($items as $item) {
			$rows[] = $this->row(item: $item, attachments: $attachments);
		}

		return implode("\r\n", array_map(fn (array $row): string => $this->line(row: $row), $rows)) . "\r\n";
	}//end render()

	/**
	 * One agenda item as its cells.
	 *
	 * @param array<string, mixed>              $item        The agenda item
	 * @param array<string, array<int, string>> $attachments The attachment names by item id
	 *
	 * @return array<int, string>
	 */
	private function row(array $item, array $attachments): array {
		$id = (string)($item['id'] ?? ($item['@self']['id'] ?? ''));
		return [
			(string)($item['orderNumber'] ?? ''),
			self::plainTitle(title: (string)($item['title'] ?? '')),
			(string)($item['itemType'] ?? ''),
			(string)($item['estimatedDuration'] ?? ''),
			self::spokesperson(item: $item),
			implode('; ', ($attachments[$id] ?? [])),
		];
	}//end row()

	/**
	 * Cells joined into one CSV line.
	 *
	 * @param array<int, string> $row The cells
	 *
	 * @return string
	 */
	private function line(array $row): string {
		return implode(',', array_map(fn (string $cell): string => $this->cells->escape(cell: $cell), $row));
	}//end line()

	/**
	 * The title without a leading item number such as "3." or "3.1.".
	 *
	 * @param string $title The title as stored
	 *
	 * @return string The title without the numbering
	 *
	 * @spec openspec/specs/agenda-publication/spec.md
	 */
	public static function plainTitle(string $title): string {
		return trim((string)preg_replace('/^\s*\d+(\.\d+)*\.\s+/', '', $title));
	}//end plainTitle()

	/**
	 * The name of the item's spokesperson, or an empty string.
	 *
	 * @param array<string, mixed> $item The agenda item
	 *
	 * @return string
	 */
	private static function spokesperson(array $item): string {
		$owner = ($item['relations']['spokesperson'][0]['owner'] ?? '');
		if (is_string($owner) === true) {
			return $owner;
		}

		return '';
	}//end spokesperson()
}//end class
