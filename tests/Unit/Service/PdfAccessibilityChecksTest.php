<?php

/**
 * Tests: a PDF's structural facts fail the accessibility checks they should.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PdfAccessibilityChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The structural checks of a PDF.
 */
#[CoversClass(PdfAccessibilityChecks::class)]
class PdfAccessibilityChecksTest extends TestCase {
	/**
	 * Facts of an accessible ten-page PDF.
	 *
	 * @return array<string, mixed>
	 */
	private static function accessible(): array {
		return [
			'tagged'         => true,
			'pages'          => 10,
			'images'         => 2,
			'textCharacters' => 5000,
			'language'       => 'nl-NL',
			'title'          => 'Agenda',
			'outlines'       => false,
			'figures'        => 2,
			'figuresWithAlt' => 2,
		];
	}//end accessible()

	/**
	 * An accessible PDF fails nothing.
	 *
	 * @return void
	 */
	public function testAnAccessiblePdfFailsNothing(): void {
		$this->assertSame(expected: [], actual: (new PdfAccessibilityChecks())->failing(facts: self::accessible()));
	}//end testAnAccessiblePdfFailsNothing()

	/**
	 * A long untagged scan without language, title, bookmarks or alt text fails every check, in check order.
	 *
	 * @return void
	 */
	public function testAnInaccessiblePdfFailsEveryCheckInOrder(): void {
		$facts = [
			'tagged'         => false,
			'pages'          => 30,
			'images'         => 30,
			'textCharacters' => 12,
			'language'       => null,
			'title'          => null,
			'outlines'       => false,
			'figures'        => 4,
			'figuresWithAlt' => 1,
		];

		$this->assertSame(
			expected: [
				['code' => 'not-tagged', 'evidence' => 'No StructTreeRoot in the document catalog'],
				['code' => 'no-text-layer', 'evidence' => '12 extractable characters across 30 pages, 30 images'],
				['code' => 'no-language', 'evidence' => 'No /Lang in the document catalog'],
				['code' => 'no-title', 'evidence' => 'No title in the document information or metadata'],
				['code' => 'no-bookmarks', 'evidence' => '30 pages, no outline'],
				['code' => 'missing-alt-text', 'evidence' => '3 of 4 figures without /Alt'],
			],
			actual: (new PdfAccessibilityChecks())->failing(facts: $facts)
		);
	}//end testAnInaccessiblePdfFailsEveryCheckInOrder()

	/**
	 * A PDF without images is no scan, however little text it has.
	 *
	 * @return void
	 */
	public function testLittleTextWithoutImagesIsNoMissingTextLayer(): void {
		$facts = (['images' => 0, 'textCharacters' => 0] + self::accessible());

		$this->assertSame(expected: [], actual: (new PdfAccessibilityChecks())->failing(facts: $facts));
	}//end testLittleTextWithoutImagesIsNoMissingTextLayer()
}//end class
