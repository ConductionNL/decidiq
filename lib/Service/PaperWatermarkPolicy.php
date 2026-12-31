<?php

/**
 * Decidiq PaperWatermarkPolicy
 *
 * Whether a paper opened through decidiq must carry the reader's name and the
 * date (agenda-paper-watermark). The meeting's `watermarkPapers` decides: `on`
 * always stamps, `off` never does, and `automatic` stamps a paper of a meeting
 * that is not public or a paper under an active confidentiality restriction
 * on its agenda item or its document record.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-001-a-meeting-says-whether-its-papers-are-watermarked
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Decides whether a paper is stamped.
 *
 * The restrictions are read in system context, so the answer does not depend
 * on whether the reader may see the restriction itself. A read that fails
 * answers "stamp": an unstamped confidential paper cannot be taken back, a
 * stamped public one costs nothing.
 *
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-001-a-meeting-says-whether-its-papers-are-watermarked
 */
class PaperWatermarkPolicy {

	/**
	 * Restriction states that keep a paper confidential.
	 */
	private const ACTIVE_STATES = ['imposed', 'ratified'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the confidentiality restrictions
	 * @param LoggerInterface        $logger        Logger
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-001-a-meeting-says-whether-its-papers-are-watermarked
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a paper of this meeting must be stamped.
	 *
	 * @param array<string, mixed> $meeting      The meeting
	 * @param string|null          $agendaItemId The agenda item that holds the paper, if any
	 * @param list<string>         $documentIds  The ids of the paper's document records
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-001-a-meeting-says-whether-its-papers-are-watermarked
	 */
	public function mustStamp(array $meeting, ?string $agendaItemId = null, array $documentIds = []): bool {
		$setting = ($meeting['watermarkPapers'] ?? 'automatic');
		if ($setting === 'on') {
			return true;
		}

		if ($setting === 'off') {
			return false;
		}

		// The schema's default for isPublic is false, so a meeting that does
		// not say it is public is not.
		if (($meeting['isPublic'] ?? false) !== true) {
			return true;
		}

		return $this->isRestricted(agendaItemId: trim((string)$agendaItemId), documentIds: $documentIds);
	}//end mustStamp()

	/**
	 * The stamp line: reader, moment and the meeting's own text.
	 *
	 * @param array<string, mixed> $meeting     The meeting
	 * @param string               $displayName The reader's display name
	 * @param DateTimeInterface   $openedAt    When the paper is opened
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
	 */
	public function stampText(array $meeting, string $displayName, DateTimeInterface $openedAt): string {
		$parts = [trim($displayName), $openedAt->format('Y-m-d H:i')];
		$extra = trim((string)($meeting['watermarkText'] ?? ''));
		if ($extra !== '') {
			$parts[] = $extra;
		}

		return implode(', ', array_filter($parts, static fn (string $part): bool => $part !== ''));
	}//end stampText()

	/**
	 * Whether an active restriction targets the agenda item or one of the documents.
	 *
	 * @param string       $agendaItemId The agenda item, empty when none
	 * @param list<string> $documentIds  The document records
	 *
	 * @return bool
	 */
	private function isRestricted(string $agendaItemId, array $documentIds): bool {
		foreach (self::restrictionTargets(agendaItemId: $agendaItemId, documentIds: $documentIds) as $target) {
			if ($this->targets(target: $target) === true) {
				return true;
			}
		}

		return false;
	}//end isRestricted()

	/**
	 * The restriction targets to look for: the agenda item, then each document.
	 *
	 * @param string       $agendaItemId The agenda item, empty when none
	 * @param list<string> $documentIds  The document records
	 *
	 * @return list<array{scope: string, field: string, id: string}>
	 */
	private static function restrictionTargets(string $agendaItemId, array $documentIds): array {
		$targets = [];
		if ($agendaItemId !== '') {
			$targets[] = ['scope' => 'item', 'field' => 'targetAgendaItem', 'id' => $agendaItemId];
		}

		foreach ($documentIds as $documentId) {
			if (is_string($documentId) === true && trim($documentId) !== '') {
				$targets[] = ['scope' => 'document', 'field' => 'targetDocument', 'id' => trim($documentId)];
			}
		}

		return $targets;
	}//end restrictionTargets()

	/**
	 * Whether an active restriction of this scope targets this object.
	 *
	 * @param array{scope: string, field: string, id: string} $target The restriction scope, the target field and the target id
	 *
	 * @return bool
	 */
	private function targets(array $target): bool {
		$rows = $this->restrictionRows(target: $target);
		if ($rows === null) {
			return true;
		}

		// The filter narrows the read; this check decides, so a filter
		// OpenRegister ignores can only widen the read, never skip a stamp.
		foreach ($rows as $row) {
			if (self::isActiveOn(data: self::dataOf(row: $row), target: $target) === true) {
				return true;
			}
		}

		return false;
	}//end targets()

	/**
	 * The restrictions the filter finds for a target, or null when they could not be read.
	 *
	 * @param array{scope: string, field: string, id: string} $target The target
	 *
	 * @return array<array-key, mixed>|null
	 */
	private function restrictionRows(array $target): ?array {
		try {
			$rows = $this->objectService->findAll(config: ['filters' => self::filtersFor(target: $target)], _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: confidentiality could not be read for a paper; stamping it',
				['target' => $target['id'], 'exception' => $e->getMessage()]
			);
			return null;
		}

		return (array)($rows['results'] ?? $rows);
	}//end restrictionRows()

	/**
	 * The read filter for a target's restrictions.
	 *
	 * @param array{scope: string, field: string, id: string} $target The target
	 *
	 * @return array<string, string>
	 */
	private static function filtersFor(array $target): array {
		return [
			'register' => 'decidiq',
			'schema' => 'confidentiality-restriction',
			'scope' => $target['scope'],
			$target['field'] => $target['id'],
		];
	}//end filtersFor()

	/**
	 * A stored row as its data: an entity is serialised, anything else is kept.
	 *
	 * @param mixed $row The row.
	 *
	 * @return mixed
	 */
	private static function dataOf(mixed $row): mixed {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return $row->jsonSerialize();
		}

		return $row;
	}//end dataOf()

	/**
	 * Whether a restriction is active and names this target.
	 *
	 * @param mixed                                           $data   The restriction's data.
	 * @param array{scope: string, field: string, id: string} $target The target
	 *
	 * @return bool
	 */
	private static function isActiveOn(mixed $data, array $target): bool {
		if (is_array($data) === false) {
			return false;
		}

		$data += ['scope' => '', $target['field'] => '', 'lifecycle' => ''];

		return $data['scope'] === $target['scope']
			&& (string)$data[$target['field']] === $target['id']
			&& in_array($data['lifecycle'], self::ACTIVE_STATES, true) === true;
	}//end isActiveOn()
}//end class
