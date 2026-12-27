<?php

/**
 * Unit tests for StepDownScheduleDocument: the dated step-down schedule export.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\StepDown
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\StepDown;

use DateTimeImmutable;
use OCA\Decidiq\Service\StepDown\StepDownScheduleDocument;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class StepDownScheduleDocumentTest extends TestCase {

	/**
	 * The document is dated: period, publication date and, when set, depublication date.
	 *
	 * @return void
	 */
	public function testHeaderCarriesBodyPeriodAndDates(): void {
		$html = (new StepDownScheduleDocument())->html(
			l10n: $this->l10n(),
			heading: ['bodyName' => 'Board <A&B>', 'window' => 'this-term', 'published' => new DateTimeImmutable('2026-12-19'), 'depublished' => new DateTimeImmutable('2027-06-30')],
			lines: []
		);

		$this->assertStringStartsWith('<!DOCTYPE html>', $html);
		$this->assertStringContainsString('<h1>T(Step-down schedule): Board &lt;A&amp;B&gt;</h1>', $html);
		$this->assertStringContainsString('<dt>T(Period)</dt><dd data-fact>T(This term)</dd>', $html);
		$this->assertStringContainsString('<dt>T(Publication date)</dt><dd data-fact>2026-12-19</dd>', $html);
		$this->assertStringContainsString('<dt>T(Depublication date)</dt><dd data-fact>2027-06-30</dd>', $html);
		$this->assertStringContainsString('<p>T(No terms end in this period.)</p></body></html>', $html);
		$this->assertStringNotContainsString('<table>', $html);
	}//end testHeaderCarriesBodyPeriodAndDates()

	/**
	 * Without a depublication date that fact is left out; an unknown window is shown as given.
	 *
	 * @return void
	 */
	public function testNoDepublicationAndUnknownWindow(): void {
		$html = (new StepDownScheduleDocument())->html(
			l10n: $this->l10n(),
			heading: ['bodyName' => 'Council', 'window' => 'custom-range', 'published' => new DateTimeImmutable('2026-01-02'), 'depublished' => null],
			lines: []
		);

		$this->assertStringContainsString('<dd data-fact>custom-range</dd>', $html);
		$this->assertStringNotContainsString('Depublication date', $html);
	}//end testNoDepublicationAndUnknownWindow()

	/**
	 * Each line becomes a row; blanks fall back and reappointable is translated.
	 *
	 * @return void
	 */
	public function testRowsRenderWithFallbacks(): void {
		$lines = [
			['name' => 'Ann "Chair"', 'position' => 'Chair', 'termNumber' => 2, 'time' => gmmktime(0, 0, 0, 3, 1, 2027), 'reappointable' => 'no'],
			['name' => '', 'position' => '', 'time' => gmmktime(0, 0, 0, 9, 15, 2027), 'reappointable' => 'last-term'],
			['name' => 'Bo', 'position' => 'Treasurer', 'termNumber' => 1, 'time' => gmmktime(0, 0, 0, 12, 31, 2027), 'reappointable' => 'yes'],
		];
		$html = (new StepDownScheduleDocument())->html(
			l10n: $this->l10n(),
			heading: ['bodyName' => 'Board', 'window' => 'next-12-months', 'published' => new DateTimeImmutable('2026-12-19'), 'depublished' => null],
			lines: $lines
		);

		$this->assertStringContainsString('<dd data-fact>T(Next 12 months)</dd>', $html);
		$this->assertStringContainsString(
			'<thead><tr><th>T(Name)</th><th>T(Position)</th><th>T(Term)</th><th>T(Term end date)</th><th>T(Reappointable)</th></tr></thead>',
			$html
		);
		$this->assertStringContainsString('<tr><td>Ann &quot;Chair&quot;</td><td>Chair</td><td>2</td><td>2027-03-01</td><td>T(No)</td></tr>', $html);
		$this->assertStringContainsString('<tr><td>T(Unknown person)</td><td>T(Member)</td><td></td><td>2027-09-15</td><td>T(Last term)</td></tr>', $html);
		$this->assertStringContainsString('<tr><td>Bo</td><td>Treasurer</td><td>1</td><td>2027-12-31</td><td>T(Yes)</td></tr>', $html);
		$this->assertStringEndsWith('</tbody></table></body></html>', $html);
		$this->assertStringNotContainsString('No terms end in this period.', $html);
		$this->assertSame(3, substr_count($html, '<tr><td>'));
	}//end testRowsRenderWithFallbacks()

	/**
	 * An IL10N that wraps each string, so a missed translation shows.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T(' . $text . ')');
		return $l10n;
	}//end l10n()
}//end class
