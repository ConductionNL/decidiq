<?php

/**
 * Unit tests for PdfStructureInspector on hex-encoded metadata and text,
 * broken or oversized streams and empty values.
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
 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PdfStructureInspector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Builds PDFs with the PdfStructureInspectorTest helpers.
 */
#[CoversClass(\OCA\Decidiq\Service\PdfStructureInspector::class)]
class PdfStructureInspectorCoverageTest extends TestCase {

	/**
	 * A hex title in the Info dictionary, plain or UTF-16, and hex text in a
	 * text block, are read; an odd hex string is padded.
	 *
	 * @return void
	 */
	public function testHexTitleAndTextAreRead(): void {
		$bytes = PdfStructureInspectorTest::pdf(
			[
				'<< /Type /Catalog /Pages 2 0 R /Lang <6E6C2D4E4C> >>',
				'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
				'<< /Type /Page /Parent 2 0 R /Contents 4 0 R >>',
				PdfStructureInspectorTest::stream(content: 'BT /F1 12 Tf <48656C6C6F> Tj <4 8 6 9> Tj ET'),
				'<< /Title <FEFF00520061006100640073006200650073006C007500690074 0020> >>',
			],
			'/Info 5 0 R'
		);

		$facts = (new PdfStructureInspector())->inspect(bytes: $bytes);

		self::assertSame(expected: 'Raadsbesluit', actual: $facts['title']);
		self::assertSame(expected: 'nl-NL', actual: $facts['language']);
		self::assertSame(expected: 7, actual: $facts['textCharacters']);
	}//end testHexTitleAndTextAreRead()

	/**
	 * Padding inside a literal text string is not counted as text.
	 *
	 * @return void
	 */
	public function testPaddingInALiteralStringIsNotCounted(): void {
		$bytes = PdfStructureInspectorTest::pdf(
			[
				'<< /Type /Catalog /Pages 2 0 R >>',
				'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
				'<< /Type /Page /Parent 2 0 R /Contents 4 0 R >>',
				PdfStructureInspectorTest::stream(content: 'BT (   Raad   ) Tj ET'),
			],
			''
		);

		$facts = (new PdfStructureInspector())->inspect(bytes: $bytes);

		self::assertSame(expected: 4, actual: $facts['textCharacters']);
	}//end testPaddingInALiteralStringIsNotCounted()

	/**
	 * A plain hex title of odd length is padded; an empty literal title falls
	 * through to it, and an empty language is none.
	 *
	 * @return void
	 */
	public function testAnEmptyLiteralTitleFallsThroughToTheHexOne(): void {
		$bytes = PdfStructureInspectorTest::pdf(
			[
				'<< /Type /Catalog /Pages 2 0 R /Lang ( ) >>',
				'<< /Type /Pages /Kids [] /Count 0 >>',
				'<< /Title ( ) /Subject <41> >>',
				'<< /Title <4E6F74613> >>',
			],
			'/Info 4 0 R'
		);

		$facts = (new PdfStructureInspector())->inspect(bytes: $bytes);

		self::assertSame(expected: "Nota0", actual: $facts['title']);
		self::assertNull(actual: $facts['language']);
	}//end testAnEmptyLiteralTitleFallsThroughToTheHexOne()

	/**
	 * Empty literal and hex titles give no title.
	 *
	 * @return void
	 */
	public function testEmptyTitlesGiveNone(): void {
		$bytes = PdfStructureInspectorTest::pdf(
			['<< /Type /Catalog >>', '<< /Title () /Title <20> >>'],
			'/Info 2 0 R'
		);

		self::assertNull(actual: (new PdfStructureInspector())->inspect(bytes: $bytes)['title']);
	}//end testEmptyTitlesGiveNone()

	/**
	 * A corrupt compressed stream is skipped.
	 *
	 * @return void
	 */
	public function testACorruptStreamIsSkipped(): void {
		$bytes = PdfStructureInspectorTest::pdf(
			[
				'<< /Type /Catalog >>',
				"<< /Length 9 /Filter /FlateDecode >>\nstream\nnot zlib!\nendstream",
				PdfStructureInspectorTest::stream(content: 'BT (Tekst) Tj ET', compress: true),
			]
		);

		self::assertSame(expected: strlen('Tekst'), actual: (new PdfStructureInspector())->inspect(bytes: $bytes)['textCharacters']);
	}//end testACorruptStreamIsSkipped()

	/**
	 * A stream without its end stops the stream scan.
	 *
	 * @return void
	 */
	public function testAnUnterminatedStreamStopsTheScan(): void {
		$bytes = PdfStructureInspectorTest::pdf(
			['<< /Type /Catalog >>', PdfStructureInspectorTest::stream(content: 'BT (Tekst) Tj ET')]
		) . "<< /Length 4 >>\nstream\nBT (Lost) Tj ET";

		self::assertSame(expected: strlen('Tekst'), actual: (new PdfStructureInspector())->inspect(bytes: $bytes)['textCharacters']);
	}//end testAnUnterminatedStreamStopsTheScan()

	/**
	 * Once the inflate budget is spent, later compressed streams are not inflated.
	 *
	 * @return void
	 */
	public function testStreamsPastTheInflateBudgetAreNotInflated(): void {
		$bytes = PdfStructureInspectorTest::pdf(
			[
				'<< /Type /Catalog >>',
				PdfStructureInspectorTest::stream(content: str_repeat(' ', PdfStructureInspector::INFLATE_BUDGET), compress: true),
				PdfStructureInspectorTest::stream(content: 'BT (Tekst) Tj ET', compress: true),
			]
		);

		self::assertSame(expected: 0, actual: (new PdfStructureInspector())->inspect(bytes: $bytes)['textCharacters']);
	}//end testStreamsPastTheInflateBudgetAreNotInflated()
}//end class
