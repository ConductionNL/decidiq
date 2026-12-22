<?php

/**
 * Decidiq PDF Structure Inspector
 *
 * Reads the structural facts of a PDF that an accessibility scan needs: the
 * structure tree, the language, the title, the outline, the page count, how
 * much text the content streams show and how many images and figures there
 * are. A heuristic reading of the raw object graph, without any binary
 * dependency; it never renders the document.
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
 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use RuntimeException;

/**
 * The structural facts of one PDF.
 *
 * Compressed streams (FlateDecode, including object streams) are inflated
 * within a fixed budget, so a hostile file cannot make the reading grow
 * without bound; past the budget the remaining streams are left unread.
 *
 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
 */
class PdfStructureInspector {

	/**
	 * The most bytes all inflated streams together may take.
	 *
	 * @var int
	 */
	public const INFLATE_BUDGET = 64 * 1024 * 1024;

	/**
	 * The most streams read.
	 *
	 * @var int
	 */
	public const MAX_STREAMS = 20000;

	/**
	 * Read the structural facts of a PDF.
	 *
	 * @param string $bytes The file's content.
	 *
	 * The facts: pages, tagged, marked, language, title, outlines,
	 * textCharacters, images, figures and figuresWithAlt.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the content is not a readable PDF.
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
	 */
	public function inspect(string $bytes): array {
		if (str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-') === false) {
			throw new RuntimeException('The file does not start with a PDF header');
		}

		$streams = $this->inflatedStreams(bytes: $bytes);
		$body    = $bytes . "\n" . implode("\n", $streams);

		if (preg_match('/\/Type\s*\/Catalog\b/', $body) !== 1) {
			throw new RuntimeException('No document catalog was found');
		}

		$figures = $this->figures(body: $body);

		return [
			'pages' => (int)preg_match_all('/\/Type\s*\/Page(?![a-zA-Z])/', $body),
			'tagged' => preg_match('/\/StructTreeRoot\s+\d+\s+\d+\s+R/', $body) === 1,
			'marked' => preg_match('/\/MarkInfo\s*<<[^>]*\/Marked\s+true/', $body) === 1,
			'language' => $this->language(body: $body),
			'title' => $this->title(body: $body),
			'outlines' => preg_match('/\/Outlines\s+\d+\s+\d+\s+R/', $body) === 1 && preg_match('/\/First\s+\d+\s+\d+\s+R/', $body) === 1,
			'textCharacters' => $this->textCharacters(streams: $streams),
			'images' => (int)preg_match_all('/\/Subtype\s*\/Image\b/', $body),
			'figures' => $figures['figures'],
			'figuresWithAlt' => $figures['withAlt'],
		];
	}//end inspect()

	/**
	 * The decoded content of every stream, inflated where it is FlateDecode.
	 *
	 * @param string $bytes The file's content.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
	 */
	private function inflatedStreams(string $bytes): array {
		$streams = [];
		$budget  = self::INFLATE_BUDGET;
		$offset  = 0;
		$count   = 0;
		while ($count < self::MAX_STREAMS && ($pos = $this->nextStream(bytes: $bytes, offset: $offset)) !== null) {
			$count++;
			$offset  = ($pos['end'] + 9);
			$content = $this->streamContent(bytes: $bytes, pos: $pos, budget: $budget);
			if ($content !== null) {
				$streams[] = $content;
			}
		}

		return $streams;
	}//end inflatedStreams()

	/**
	 * Locate the next stream at or after an offset.
	 *
	 * @param string $bytes  The file's content.
	 * @param int    $offset Where to start looking.
	 *
	 * @return array{keyword: int, start: int, end: int}|null Null when no complete stream follows
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
	 */
	private function nextStream(string $bytes, int $offset): ?array {
		if (preg_match('/(?<!end)stream\r?\n/', $bytes, $match, PREG_OFFSET_CAPTURE, $offset) !== 1) {
			return null;
		}

		$start = ($match[0][1] + strlen($match[0][0]));
		$end   = strpos($bytes, 'endstream', $start);
		if ($end === false) {
			return null;
		}

		return ['keyword' => $match[0][1], 'start' => $start, 'end' => $end];
	}//end nextStream()

	/**
	 * The decoded content of one stream, or null when it cannot be inflated.
	 *
	 * @param string                                         $bytes  The file's content.
	 * @param array{keyword: int, start: int, end: int}      $pos    Where the stream sits.
	 * @param int                                            $budget Remaining inflate budget, reduced by what is inflated.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
	 */
	private function streamContent(string $bytes, array $pos, int &$budget): ?string {
		$dictionary = substr($bytes, max(0, ($pos['keyword'] - 512)), min(512, $pos['keyword']));
		$raw        = rtrim(substr($bytes, $pos['start'], ($pos['end'] - $pos['start'])), "\r\n");
		if (preg_match('/\/FlateDecode/', $dictionary) !== 1) {
			return $raw;
		}

		if ($budget <= 0) {
			return null;
		}

		$decoded = self::inflate(raw: $raw, budget: $budget);
		if ($decoded !== null) {
			$budget -= strlen($decoded);
		}

		return $decoded;
	}//end streamContent()

	/**
	 * One FlateDecode stream inflated within the budget, or null when it is
	 * corrupt (gzuncompress() warns and returns false; the stream is skipped).
	 *
	 * @param string $raw    The stream's raw bytes.
	 * @param int    $budget The bytes it may inflate to.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
	 */
	private static function inflate(string $raw, int $budget): ?string {
		set_error_handler(static fn (): bool => true);
		try {
			$decoded = gzuncompress($raw, $budget);
		} finally {
			restore_error_handler();
		}

		if ($decoded === false) {
			return null;
		}

		return $decoded;
	}//end inflate()

	/**
	 * The document language from the catalog's /Lang, or null.
	 *
	 * @param string $body The file with its inflated streams.
	 *
	 * @return string|null
	 */
	private function language(string $body): ?string {
		if (preg_match('/\/Lang\s*\(([^)]*)\)/', $body, $match) === 1) {
			return $this->nonEmpty(value: $match[1]);
		}

		if (preg_match('/\/Lang\s*<([0-9A-Fa-f\s]*)>/', $body, $match) === 1) {
			return $this->nonEmpty(value: $this->hexText(hex: $match[1]));
		}

		return null;
	}//end language()

	/**
	 * The document title: the Info dictionary's /Title, else the XMP dc:title.
	 *
	 * Outline items also carry /Title, so only the object the trailer names as
	 * /Info is read for it.
	 *
	 * @param string $body The file with its inflated streams.
	 *
	 * @return string|null
	 */
	private function title(string $body): ?string {
		return ($this->infoTitle(body: $body) ?? $this->xmpTitle(body: $body));
	}//end title()

	/**
	 * The /Title of the Info dictionary, as a literal or a hex string, or null.
	 *
	 * @param string $body The file with its inflated streams.
	 *
	 * @return string|null
	 */
	private function infoTitle(string $body): ?string {
		$info = self::infoDictionary(body: $body);
		if ($info === null) {
			return null;
		}

		return ($this->literalTitle(info: $info) ?? $this->hexTitle(info: $info));
	}//end infoTitle()

	/**
	 * The content of the object the trailer names as /Info, or null.
	 *
	 * @param string $body The file with its inflated streams.
	 *
	 * @return string|null
	 */
	private static function infoDictionary(string $body): ?string {
		if (preg_match('/\/Info\s+(\d+)\s+(\d+)\s+R/', $body, $ref) === 1
			&& preg_match('/(?<!\d)' . $ref[1] . '\s+' . $ref[2] . '\s+obj\s*<<(.*?)>>\s*endobj/s', $body, $info) === 1
		) {
			return $info[1];
		}

		return null;
	}//end infoDictionary()

	/**
	 * A literal-string /Title in the Info dictionary, or null.
	 *
	 * @param string $info The Info dictionary.
	 *
	 * @return string|null
	 */
	private function literalTitle(string $info): ?string {
		if (preg_match('/\/Title\s*\(((?:\\\\.|[^\\\\)])*)\)/s', $info, $match) === 1) {
			return $this->nonEmpty(value: $match[1]);
		}

		return null;
	}//end literalTitle()

	/**
	 * A hex-string /Title in the Info dictionary, or null.
	 *
	 * @param string $info The Info dictionary.
	 *
	 * @return string|null
	 */
	private function hexTitle(string $info): ?string {
		if (preg_match('/\/Title\s*<([0-9A-Fa-f\s]*)>/', $info, $match) === 1) {
			return $this->nonEmpty(value: $this->hexText(hex: $match[1]));
		}

		return null;
	}//end hexTitle()

	/**
	 * The XMP dc:title, or null.
	 *
	 * @param string $body The file with its inflated streams.
	 *
	 * @return string|null
	 */
	private function xmpTitle(string $body): ?string {
		if (preg_match('/<dc:title>(.*?)<\/dc:title>/s', $body, $match) === 1) {
			return $this->nonEmpty(value: strip_tags($match[1]));
		}

		return null;
	}//end xmpTitle()

	/**
	 * How many characters the text-showing operators of the content streams show.
	 *
	 * @param list<string> $streams The decoded streams.
	 *
	 * @return int
	 */
	private function textCharacters(array $streams): int {
		$characters = 0;
		foreach ($streams as $stream) {
			if (preg_match_all('/\bBT\b(.*?)\bET\b/s', $stream, $blocks) === false) {
				continue;
			}

			foreach ($blocks[1] as $block) {
				$characters += $this->blockCharacters(block: $block);
			}
		}//end foreach

		return $characters;
	}//end textCharacters()

	/**
	 * Count the characters drawn by one text block: literal strings, then hex strings (two hex digits per byte).
	 *
	 * @param string $block The text between BT and ET.
	 *
	 * @return int
	 */
	private function blockCharacters(string $block): int {
		$characters = 0;
		preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)/s', $block, $literals);
		foreach ($literals[1] as $literal) {
			$characters += strlen(trim($literal));
		}

		preg_match_all('/<([0-9A-Fa-f\s]+)>/', $block, $hexes);
		foreach ($hexes[1] as $hex) {
			$characters += intdiv(strlen((string)preg_replace('/\s+/', '', $hex)), 2);
		}

		return $characters;
	}//end blockCharacters()

	/**
	 * Count figure structure elements and those that carry alternative text.
	 *
	 * @param string $body The file with its inflated streams.
	 *
	 * @return array{figures: int, withAlt: int}
	 */
	private function figures(string $body): array {
		$figures = 0;
		$withAlt = 0;
		if (preg_match_all('/<<((?:(?!<<|>>).)*\/S\s*\/Figure\b(?:(?!<<|>>).)*)>>/s', $body, $matches) > 0) {
			foreach ($matches[1] as $dictionary) {
				$figures++;
				if (preg_match('/\/Alt\s*(\((?:\\\\.|[^\\\\)])+\)|<[0-9A-Fa-f\s]+>)/s', $dictionary) === 1) {
					$withAlt++;
				}
			}
		}

		return ['figures' => $figures, 'withAlt' => $withAlt];
	}//end figures()

	/**
	 * Decode a PDF hex string, dropping a UTF-16 byte order mark.
	 *
	 * @param string $hex The hex digits.
	 *
	 * @return string
	 */
	private function hexText(string $hex): string {
		$hex = (string)preg_replace('/\s+/', '', $hex);
		if (strlen($hex) % 2 === 1) {
			$hex .= '0';
		}

		$raw = (string)hex2bin($hex);
		if (str_starts_with($raw, "\xFE\xFF") === true) {
			return (string)mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
		}

		return $raw;
	}//end hexText()

	/**
	 * A trimmed value, or null when nothing is left.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null
	 */
	private function nonEmpty(string $value): ?string {
		$value = trim($value);
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nonEmpty()
}//end class
