<?php

/**
 * Decidiq StepDownScheduleDocument
 *
 * @category Service
 * @package  OCA\Decidiq\Service\StepDown
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service\StepDown;

use DateTimeImmutable;
use OCP\IL10N;

/**
 * The HTML of an exported step-down schedule: a header naming the body, the
 * window, the publication date and the depublication date when given, then
 * one table row per line in schedule order. Pure.
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */
final class StepDownScheduleDocument {
	/**
	 * Render the document.
	 *
	 * @param IL10N                            $l10n        The reader's language.
	 * @param string                           $bodyName    The body.
	 * @param string                           $window      The window shown.
	 * @param DateTimeImmutable                $published   Publication date.
	 * @param DateTimeImmutable|null           $depublished Depublication date, or null.
	 * @param array<int, array<string, mixed>> $lines       The schedule lines, in order.
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 *
	 * @return string
	 */
	public function html(
		IL10N $l10n,
		string $bodyName,
		string $window,
		DateTimeImmutable $published,
		?DateTimeImmutable $depublished,
		array $lines,
	): string {
		$facts = $this->facts(l10n: $l10n, window: $window, published: $published, depublished: $depublished);
		$html  = $this->header(l10n: $l10n, bodyName: $bodyName, facts: $facts);
		if ($lines === []) {
			return $html . '<p>' . $this->escape(text: $l10n->t('No terms end in this period.')) . '</p></body></html>';
		}

		return $html . $this->table(l10n: $l10n, lines: $lines) . '</body></html>';
	}//end html()

	/**
	 * The dated facts under the heading: period, publication and, when set, depublication date.
	 *
	 * @param IL10N                  $l10n        The reader's language.
	 * @param string                 $window      The window shown.
	 * @param DateTimeImmutable      $published   Publication date.
	 * @param DateTimeImmutable|null $depublished Depublication date, or null.
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function facts(IL10N $l10n, string $window, DateTimeImmutable $published, ?DateTimeImmutable $depublished): array {
		$windows = [
			'next-12-months' => $l10n->t('Next 12 months'),
			'this-term'      => $l10n->t('This term'),
			'all'            => $l10n->t('All'),
		];

		$facts = [
			[$l10n->t('Period'), ($windows[$window] ?? $window)],
			[$l10n->t('Publication date'), $published->format('Y-m-d')],
		];
		if ($depublished !== null) {
			$facts[] = [$l10n->t('Depublication date'), $depublished->format('Y-m-d')];
		}

		return $facts;
	}//end facts()

	/**
	 * The document head, the heading and the facts list.
	 *
	 * @param IL10N                                   $l10n     The reader's language.
	 * @param string                                  $bodyName The body.
	 * @param array<int, array{0: string, 1: string}> $facts    Label and value pairs.
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 *
	 * @return string
	 */
	private function header(IL10N $l10n, string $bodyName, array $facts): string {
		$html  = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
			. 'body{font-family:sans-serif;font-size:11pt}table{border-collapse:collapse;width:100%}'
			. 'th,td{text-align:left;padding:4pt 6pt;border-bottom:1px solid #999}dl{margin:0 0 12pt}'
			. 'dt{font-weight:bold;display:inline}dd{display:inline;margin:0 12pt 0 4pt}'
			. '</style></head><body>';
		$html .= '<h1>' . $this->escape(text: $l10n->t('Step-down schedule') . ': ' . $bodyName) . '</h1><dl>';
		foreach ($facts as [$label, $value]) {
			$html .= '<dt>' . $this->escape(text: $label) . '</dt><dd data-fact>' . $this->escape(text: $value) . '</dd>';
		}

		return $html . '</dl>';
	}//end header()

	/**
	 * The schedule table: one row per line, in order.
	 *
	 * @param IL10N                            $l10n  The reader's language.
	 * @param array<int, array<string, mixed>> $lines The schedule lines, in order.
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 *
	 * @return string
	 */
	private function table(IL10N $l10n, array $lines): string {
		$html    = '<table><thead><tr>';
		$columns = [$l10n->t('Name'), $l10n->t('Position'), $l10n->t('Term'), $l10n->t('Term end date'), $l10n->t('Reappointable')];
		foreach ($columns as $column) {
			$html .= '<th>' . $this->escape(text: $column) . '</th>';
		}

		$html .= '</tr></thead><tbody>';
		foreach ($lines as $line) {
			$html .= $this->row(l10n: $l10n, line: $line);
		}

		return $html . '</tbody></table>';
	}//end table()

	/**
	 * One table row; a blank name or position falls back to a translated placeholder.
	 *
	 * @param IL10N                $l10n The reader's language.
	 * @param array<string, mixed> $line One schedule line.
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 *
	 * @return string
	 */
	private function row(IL10N $l10n, array $line): string {
		$name = (string) $line['name'];
		if ($name === '') {
			$name = $l10n->t('Unknown person');
		}

		$position = (string) $line['position'];
		if ($position === '') {
			$position = $l10n->t('Member');
		}

		return '<tr><td>' . $this->escape(text: $name) . '</td>'
			. '<td>' . $this->escape(text: $position) . '</td>'
			. '<td>' . $this->escape(text: (string) ($line['termNumber'] ?? '')) . '</td>'
			. '<td>' . $this->escape(text: gmdate('Y-m-d', (int) $line['time'])) . '</td>'
			. '<td>' . $this->escape(text: $this->reappointable(l10n: $l10n, value: (string) $line['reappointable'])) . '</td></tr>';
	}//end row()

	/**
	 * The Herbenoembaar text of a line.
	 *
	 * @param IL10N  $l10n  The reader's language.
	 * @param string $value yes, no or last-term.
	 *
	 * @return string
	 */
	private function reappointable(IL10N $l10n, string $value): string {
		return match ($value) {
			'no'        => $l10n->t('No'),
			'last-term' => $l10n->t('Last term'),
			default     => $l10n->t('Yes'),
		};
	}//end reappointable()

	/**
	 * Escape text for HTML.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private function escape(string $text): string {
		return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}//end escape()
}//end class
