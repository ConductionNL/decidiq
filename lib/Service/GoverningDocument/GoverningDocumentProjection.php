<?php

/**
 * The public shape of a governing document and the citations a decision carries.
 *
 * @category Service
 * @package  OCA\Decidiq\Service\GoverningDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service\GoverningDocument;

use OCA\Decidiq\Support\PicksFirstSet;

/**
 * Builds the public payload of a document and its version in force, and reads a decision's citations.
 *
 * Reads no storage: it works on the rows it is handed.
 *
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 */
class GoverningDocumentProjection {
	use PicksFirstSet;

	/**
	 * Constructor.
	 *
	 * @param GoverningDocumentRules $rules The pure rules over a version chain.
	 */
	public function __construct(
		private readonly GoverningDocumentRules $rules = new GoverningDocumentRules(),
	) {
	}//end __construct()

	/**
	 * The citations of one document a decision carries.
	 *
	 * @param array<string, mixed> $decision   The decision.
	 * @param string               $documentId The document uuid.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function citationsOf(array $decision, string $documentId): array {
		$cited = ($decision['citesGoverningDocuments'] ?? null);
		if ($documentId === '' || is_array($cited) === false) {
			return [];
		}

		$matching = [];
		foreach ($cited as $citation) {
			if ($this->cites(citation: $citation, documentId: $documentId) === true) {
				$matching[] = $citation;
			}
		}

		return $matching;
	}//end citationsOf()

	/**
	 * Whether a citation entry points at the document.
	 *
	 * @param mixed  $citation   One citation
	 * @param string $documentId The document id
	 *
	 * @return bool
	 */
	private function cites(mixed $citation, string $documentId): bool {
		return is_array($citation) === true && $this->rules->reference(value: ($citation['document'] ?? null)) === $documentId;
	}//end cites()

	/**
	 * The public payload of a document and its version in force, built only
	 * from the fields that may be public.
	 *
	 * @param array<string, mixed> $source Keys: document, version (in force), bodyName (governing body), files (of the version).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	public function publicPayload(array $source): array {
		$document = (array)$source['document'];

		return [
			'id' => $this->rules->idOf(row: $document),
			'citationTitle' => (string)($document['citationTitle'] ?? ''),
			'type' => ($document['type'] ?? null),
			'governingBody' => (string)$source['bodyName'],
			'currentVersion' => $this->versionPayload(version: (array)$source['version'], files: (array)$source['files']),
		];
	}//end publicPayload()

	/**
	 * The public part of the version in force, with its files' texts.
	 *
	 * @param array<string, mixed>     $version The version in force.
	 * @param array<int|string, mixed> $files   The version's files.
	 *
	 * @return array<string, mixed>
	 */
	private function versionPayload(array $version, array $files): array {
		return [
			'versionNumber' => ($version['versionNumber'] ?? null),
			'effectiveDate' => $this->rules->date(value: ($version['effectiveDate'] ?? null)),
			'expiryDate' => $this->dateOrNull(value: ($version['expiryDate'] ?? null)),
			'consolidatedText' => array_values(array_map(self::fileText(...), array_filter($files, is_array(...)))),
		];
	}//end versionPayload()

	/**
	 * The public fields of one attached file.
	 *
	 * @param array<string, mixed> $file The file.
	 *
	 * @return array<string, mixed>
	 */
	private static function fileText(array $file): array {
		return [
			'title' => (string)self::firstSet(from: $file, keys: ['title', 'name', 'filename']),
			'type' => self::firstSet(from: $file, keys: ['type', 'mimeType']),
			'accessUrl' => ($file['accessUrl'] ?? null),
			'downloadUrl' => ($file['downloadUrl'] ?? null),
		];
	}//end fileText()

	/**
	 * A stored date as Y-m-d, or null when there is none.
	 *
	 * @param mixed $value The stored date.
	 *
	 * @return string|null
	 */
	private function dateOrNull(mixed $value): ?string {
		$date = $this->rules->date(value: $value);
		if ($date === '') {
			return null;
		}

		return $date;
	}//end dateOrNull()
}//end class
