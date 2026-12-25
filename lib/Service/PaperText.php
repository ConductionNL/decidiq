<?php

/**
 * Decidiq Paper Text
 *
 * Reads a meeting paper for an AI summary: checks the file is attached to the
 * agenda item through OpenRegister's FileService, has OpenRegister extract its
 * text, and returns that text in parts no longer than one task's input, cut on
 * OpenRegister's chunk boundaries. OpenRegister's services are resolved from
 * the container on use, as MeetingPackageService does, so decidiq loads
 * without them.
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
 * @spec openspec/changes/archive/2026-11-24-agenda-ai-paper-summaries/specs/agenda-ai-paper-summaries/spec.md#requirement-req-aps-004-the-ai-result-lands-as-a-draft-and-long-papers-are-summarised-in-parts
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\PaperSummaryRefusedException;
use OCA\Decidiq\Support\TranslatesText;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The text of a paper attached to an agenda item.
 *
 * @spec openspec/changes/archive/2026-11-24-agenda-ai-paper-summaries/specs/agenda-ai-paper-summaries/spec.md#requirement-req-aps-004-the-ai-result-lands-as-a-draft-and-long-papers-are-summarised-in-parts
 */
class PaperText {
	use TranslatesText;


	/**
	 * The longest part, in characters, handed to one task (about 3,000 tokens).
	 */
	public const PART_LENGTH = 12000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (OpenRegister's file, extraction and chunk services)
	 * @param LoggerInterface $logger The logger
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * The file name of a paper attached to the agenda item.
	 *
	 * @param string $agendaItemId The agenda item
	 * @param int $fileId The paper's Nextcloud file id
	 *
	 * @return string The file name.
	 *
	 * @throws PaperSummaryRefusedException 422 when the file is not attached to the item
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-ai-paper-summaries/specs/agenda-ai-paper-summaries/spec.md#requirement-req-aps-002-a-clerk-asks-for-a-summary-or-a-comparison-of-a-paper
	 */
	public function titleOf(string $agendaItemId, int $fileId): string {
		try {
			$nodes = (array)$this->container->get('OCA\OpenRegister\Service\FileService')->getFiles($agendaItemId);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: the papers of an agenda item could not be listed', ['agendaItem' => $agendaItemId, 'error' => $e->getMessage()]);
			$nodes = [];
		}

		foreach ($nodes as $node) {
			if (self::isFile(node: $node, fileId: $fileId) === true) {
				return (string)$node->getName();
			}
		}

		throw new PaperSummaryRefusedException(message: $this->translate(text: 'This paper is not attached to the agenda item.'), status: 422);
	}//end titleOf()

	/**
	 * Whether a listed node is the file with this id.
	 *
	 * @param mixed $node   The listed node.
	 * @param int   $fileId The file id.
	 *
	 * @return bool
	 */
	private static function isFile(mixed $node, int $fileId): bool {
		return is_object($node) === true && method_exists($node, 'getId') === true && (int)$node->getId() === $fileId;
	}//end isFile()

	/**
	 * The paper's text in parts of at most PART_LENGTH characters.
	 *
	 * @param int $fileId The paper's Nextcloud file id
	 *
	 * @return array<int, string> The parts, in order; one part for a short paper.
	 *
	 * @throws PaperSummaryRefusedException 422 when no text could be read
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-ai-paper-summaries/specs/agenda-ai-paper-summaries/spec.md#requirement-req-aps-004-the-ai-result-lands-as-a-draft-and-long-papers-are-summarised-in-parts
	 */
	public function parts(int $fileId): array {
		$parts = $this->packParts(texts: $this->chunkTexts(fileId: $fileId));
		if ($parts === []) {
			throw new PaperSummaryRefusedException(message: $this->translate(text: 'No text could be read from this paper.'), status: 422);
		}

		return $parts;
	}//end parts()

	/**
	 * Pack the texts into parts of at most one part length, split on piece boundaries.
	 *
	 * @param array<int, string> $texts The chunk texts, in order.
	 *
	 * @return array<int, string>
	 */
	private function packParts(array $texts): array {
		$parts = [];
		$part  = '';
		foreach ($texts as $text) {
			foreach (mb_str_split($text, self::PART_LENGTH) as $piece) {
				$joined = self::joinPiece(part: $part, piece: $piece);
				if (mb_strlen($joined) <= self::PART_LENGTH) {
					$part = $joined;
					continue;
				}

				$parts[] = $part;
				$part    = $piece;
			}
		}

		if ($part !== '') {
			$parts[] = $part;
		}

		return $parts;
	}//end packParts()

	/**
	 * The piece appended to the part so far, blank-line separated when the part is not empty.
	 *
	 * @param string $part  The part so far.
	 * @param string $piece The piece to append.
	 *
	 * @return string
	 */
	private static function joinPiece(string $part, string $piece): string {
		if ($part === '') {
			return $piece;
		}

		return $part . "\n\n" . $piece;
	}//end joinPiece()

	/**
	 * The non-empty chunk texts of the paper, after OpenRegister extracted it.
	 *
	 * @param int $fileId The paper's Nextcloud file id
	 *
	 * @return array<int, string> The texts, in chunk order.
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-ai-paper-summaries/specs/agenda-ai-paper-summaries/spec.md#requirement-req-aps-004-the-ai-result-lands-as-a-draft-and-long-papers-are-summarised-in-parts
	 */
	private function chunkTexts(int $fileId): array {
		try {
			$this->container->get('OCA\OpenRegister\Files\Service\TextExtractionService')->extractFile($fileId);
			$chunks = (array)$this->container->get('OCA\OpenRegister\Files\Db\ChunkMapper')->findBySource('file', $fileId);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: the text of a paper could not be read', ['fileId' => $fileId, 'error' => $e->getMessage()]);
			return [];
		}

		$texts = [];
		foreach ($chunks as $chunk) {
			if (is_object($chunk) === false) {
				continue;
			}

			$text = trim((string)$chunk->getTextContent());
			if ($text !== '') {
				$texts[] = $text;
			}
		}

		return $texts;
	}//end chunkTexts()
}//end class
