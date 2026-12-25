<?php

/**
 * Decidiq Action Item Extraction Service
 *
 * Service for extracting action item candidates from minutes content using regex patterns.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-4
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use Exception;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Stateless service that extracts action item candidates from minutes text.
 *
 * Uses regex patterns to detect Dutch action item markers (Actie:, Taak:, AI:, etc.)
 * and phrases (wordt verzocht, zal worden, is toegezegd). Returns candidates with
 * title and optional assignee suggestions for preview and confirmation.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-4
 */
class ActionItemExtractionService {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container
	 * @param LoggerInterface $logger The logger
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-4
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Extract action item candidates from minutes content.
	 *
	 * Splits content into lines and applies regex patterns to detect markers
	 * (Actie:, AI:, Taak:, Actiepunt:) and phrases (wordt verzocht, zal worden,
	 * is toegezegd). For each match, extracts title and attempts to match a
	 * known participant name.
	 *
	 * @param string $content Minutes content text
	 * @param array $knownParticipants Optional list of known participant names
	 *
	 * @return array<array{
	 *   title: string,
	 *   suggestedAssignee: string|null
	 * }> Array of candidate objects
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-4.1
	 */
	public function extractFromContent(string $content, array $knownParticipants = []): array {
		$candidates = [];
		foreach (explode("\n", $content) as $line) {
			$title = $this->actionTitleOf(line: trim($line));
			if ($title !== null) {
				$candidates[] = [
					'title'             => $title,
					'suggestedAssignee' => $this->extractAssigneeFromLine(line: trim($line), knownParticipants: $knownParticipants),
				];
			}
		}

		return $candidates;
	}//end extractFromContent()

	/**
	 * The action title a line carries, or null when the line is no action item.
	 *
	 * A line is an action item when it starts with a marker (Actie:, AI:, Taak:, Actiepunt:, Action:,
	 * Task:) or holds a Dutch action phrase from which a title can be taken.
	 *
	 * @param string $line The trimmed line.
	 *
	 * @return string|null The title.
	 */
	private function actionTitleOf(string $line): ?string {
		if (preg_match('/^(Actie|AI|Taak|Actiepunt|Action|Task):\s*(.+)$/i', $line, $matches) === 1) {
			return trim($matches[2]);
		}

		return $this->phraseTitleOf(line: $line);
	}//end actionTitleOf()

	/**
	 * The title taken from a line holding a Dutch action phrase, or null.
	 *
	 * @param string $line The trimmed line.
	 *
	 * @return string|null The title.
	 */
	private function phraseTitleOf(string $line): ?string {
		if (preg_match('/(wordt verzocht|zal worden|is toegezegd|dient te|moet)/i', $line) !== 1) {
			return null;
		}

		$title = $this->extractTitleFromPhrase(line: $line);
		if (empty($title) === true) {
			return null;
		}

		return $title;
	}//end phraseTitleOf()

	/**
	 * Save extracted action items after user confirmation.
	 *
	 * For each confirmed candidate, creates an ActionItem via ObjectService.saveObject(),
	 * links to the Minutes via relation, and returns the count of saved items.
	 *
	 * @param string $minutesId The Minutes ID
	 * @param array $confirmed Confirmed candidates: [ { title, assignee?, dueDate? }, ... ]
	 *
	 * @return int The count of saved ActionItems
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-4.1
	 */
	public function saveExtracted(string $minutesId, array $confirmed): int {
		try {
			// Action items are CalDAV VTODOs (ADR-002); the action-item schema is a
			// read-only projection, so write via ActionItemWriter (TaskService) rather
			// than ObjectService::saveObject.
			$writer = $this->container->get(\OCA\Decidiq\Service\ActionItemWriter::class);
			$savedCount = 0;

			foreach ($confirmed as $candidate) {
				if ($this->saveCandidate(writer: $writer, minutesId: $minutesId, candidate: $candidate) === true) {
					$savedCount++;
				}
			}

			$this->logger->info("Saved $savedCount extracted action items for minutes $minutesId");

			return $savedCount;
		} catch (Exception $e) {
			$this->logger->error('ActionItemExtractionService::saveExtracted failed: ' . $e->getMessage());
			return 0;
		}//end try
	}//end saveExtracted()

	/**
	 * Save one confirmed candidate through the writer.
	 *
	 * @param object $writer    The ActionItemWriter
	 * @param string $minutesId The Minutes ID the item links back to
	 * @param array  $candidate Confirmed candidate: { title, assignee?, dueDate? }
	 *
	 * @return bool True when an ActionItem was created
	 */
	private function saveCandidate($writer, string $minutesId, array $candidate): bool {
		$actionItem = $this->buildActionItem(minutesId: $minutesId, candidate: $candidate);
		if ($actionItem === null) {
			return false;
		}

		try {
			if ($writer->create(item: $actionItem) === null) {
				$this->logger->warning('Failed to save ActionItem VTODO for minutes ' . $minutesId);
				return false;
			}

			return true;
		} catch (Exception $e) {
			$this->logger->warning('Failed to save ActionItem: ' . $e->getMessage());
			return false;
		}
	}//end saveCandidate()

	/**
	 * Build the ActionItem payload for one confirmed candidate.
	 *
	 * Only ISO-8601 `dueDate` strings are accepted, to prevent strtotime
	 * relative-expression injection (e.g. "yesterday", "next Monday") that
	 * would produce silently wrong deadline values.
	 *
	 * @param string $minutesId The Minutes ID the item links back to
	 * @param array $candidate Confirmed candidate: { title, assignee?, dueDate? }
	 *
	 * @return array|null The ActionItem payload, or null when the candidate has no title
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-4.1
	 */
	private function buildActionItem(string $minutesId, array $candidate): ?array {
		$title = $candidate['title'] ?? null;
		if (empty($title) === true) {
			return null;
		}

		$actionItem = [
			'title' => $title,
			'taskStatus' => 'open',
			'relations' => [
				'Minutes' => [$minutesId],
			],
		];

		if (empty($candidate['assignee']) === false) {
			$actionItem['assignee'] = $candidate['assignee'];
		}

		return array_merge($actionItem, $this->dueDateOf(candidate: $candidate));
	}//end buildActionItem()

	/**
	 * The dueDate field of a candidate, only when it is an ISO-8601 string.
	 *
	 * @param array $candidate Confirmed candidate: { title, assignee?, dueDate? }
	 *
	 * @return array ['dueDate' => value], or [] when absent or rejected
	 */
	private function dueDateOf(array $candidate): array {
		if (empty($candidate['dueDate']) === true) {
			return [];
		}

		$isoDatePattern = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2})?Z?)?$/';
		if (preg_match($isoDatePattern, (string)$candidate['dueDate']) !== 1) {
			$this->logger->warning(
				'ActionItemExtractionService: rejected non-ISO-8601 dueDate',
				['dueDate' => $candidate['dueDate']]
			);
			return [];
		}

		return ['dueDate' => $candidate['dueDate']];
	}//end dueDateOf()

	/**
	 * Extract a suggested assignee name from the line text.
	 *
	 * Searches for known participant names within the line; returns the first match.
	 *
	 * @param string $line The line of text
	 * @param array $knownParticipants List of known participant names
	 *
	 * @return string|null The matched participant name, or null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-4.1
	 */
	private function extractAssigneeFromLine(string $line, array $knownParticipants): ?string {
		foreach ($knownParticipants as $name) {
			if (stripos($line, $name) !== false) {
				return $name;
			}
		}

		return null;
	}//end extractAssigneeFromLine()

	/**
	 * Extract a title from a line containing an action phrase.
	 *
	 * Takes the entire line (or a truncated version) as the title if it's reasonable length.
	 *
	 * @param string $line The line containing an action phrase
	 *
	 * @return string The extracted title
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-4.1
	 */
	private function extractTitleFromPhrase(string $line): string {
		// Return the full line if it's a reasonable length (< 150 chars).
		if (strlen($line) <= 150) {
			return $line;
		}

		// Otherwise truncate to first sentence or 100 chars.
		$pos = strpos($line, '.');
		if ($pos !== false && $pos < 100) {
			return substr($line, 0, $pos);
		}

		return substr($line, 0, 100) . '...';
	}//end extractTitleFromPhrase()
}//end class
