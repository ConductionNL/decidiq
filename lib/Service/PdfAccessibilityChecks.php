<?php

/**
 * The structural accessibility checks of a PDF.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Judges the structural facts PdfStructureInspector::inspect() reads. Pure: it
 * reads nothing and writes nothing; the scan service adds severity and guidance.
 *
 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md
 */
final class PdfAccessibilityChecks {
	/**
	 * The checks a PDF fails, in check order.
	 *
	 * @param array<string, mixed> $facts The structural facts PdfStructureInspector::inspect() reads.
	 *
	 * @return list<array{code: string, evidence: string}>
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md
	 */
	public function failing(array $facts): array {
		$checks = [
			self::taggedFinding(facts: $facts),
			self::textLayerFinding(facts: $facts),
			self::languageFinding(facts: $facts),
			self::titleFinding(facts: $facts),
			self::bookmarksFinding(facts: $facts),
			self::altTextFinding(facts: $facts),
		];

		return array_values(array_filter($checks, static fn (?array $failed): bool => $failed !== null));
	}//end failing()

	/**
	 * An untagged PDF: screen readers cannot follow its structure.
	 *
	 * @param array<string, mixed> $facts The structural facts.
	 *
	 * @return array{code: string, evidence: string}|null The failed check, or null when it does not apply.
	 */
	private static function taggedFinding(array $facts): ?array {
		if ($facts['tagged'] !== false) {
			return null;
		}

		return ['code' => 'not-tagged', 'evidence' => 'No StructTreeRoot in the document catalog'];
	}//end taggedFinding()

	/**
	 * A PDF of images with almost no text: a scan without a text layer.
	 *
	 * @param array<string, mixed> $facts The structural facts.
	 *
	 * @return array{code: string, evidence: string}|null The failed check, or null when it does not apply.
	 */
	private static function textLayerFinding(array $facts): ?array {
		$pages = $facts['pages'];
		if ($pages <= 0 || $facts['images'] <= 0 || $facts['textCharacters'] >= ($pages * DocumentAccessibilityScanService::MIN_TEXT_PER_PAGE)) {
			return null;
		}

		$evidence = sprintf('%d extractable characters across %d pages, %d images', $facts['textCharacters'], $pages, $facts['images']);
		return ['code' => 'no-text-layer', 'evidence' => $evidence];
	}//end textLayerFinding()

	/**
	 * No document language.
	 *
	 * @param array<string, mixed> $facts The structural facts.
	 *
	 * @return array{code: string, evidence: string}|null The failed check, or null when it does not apply.
	 */
	private static function languageFinding(array $facts): ?array {
		if ($facts['language'] !== null) {
			return null;
		}

		return ['code' => 'no-language', 'evidence' => 'No /Lang in the document catalog'];
	}//end languageFinding()

	/**
	 * No document title.
	 *
	 * @param array<string, mixed> $facts The structural facts.
	 *
	 * @return array{code: string, evidence: string}|null The failed check, or null when it does not apply.
	 */
	private static function titleFinding(array $facts): ?array {
		if ($facts['title'] !== null) {
			return null;
		}

		return ['code' => 'no-title', 'evidence' => 'No title in the document information or metadata'];
	}//end titleFinding()

	/**
	 * A long document without bookmarks.
	 *
	 * @param array<string, mixed> $facts The structural facts.
	 *
	 * @return array{code: string, evidence: string}|null The failed check, or null when it does not apply.
	 */
	private static function bookmarksFinding(array $facts): ?array {
		if ($facts['pages'] <= DocumentAccessibilityScanService::LONG_DOCUMENT_PAGES || $facts['outlines'] !== false) {
			return null;
		}

		return ['code' => 'no-bookmarks', 'evidence' => sprintf('%d pages, no outline', $facts['pages'])];
	}//end bookmarksFinding()

	/**
	 * Figures without alternative text.
	 *
	 * @param array<string, mixed> $facts The structural facts.
	 *
	 * @return array{code: string, evidence: string}|null The failed check, or null when it does not apply.
	 */
	private static function altTextFinding(array $facts): ?array {
		$withoutAlt = ($facts['figures'] - $facts['figuresWithAlt']);
		if ($withoutAlt <= 0) {
			return null;
		}

		return ['code' => 'missing-alt-text', 'evidence' => sprintf('%d of %d figures without /Alt', $withoutAlt, $facts['figures'])];
	}//end altTextFinding()
}//end class
