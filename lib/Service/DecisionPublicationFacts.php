<?php

/**
 * Decidiq Decision Publication Facts
 *
 * Reads the public facts of a decision object that a publication carries: the
 * aggregate vote totals (never per-member votes) and the legal remedy clause.
 *
 * Split out of PublicationPayloadService, which builds the payload per source.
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
 * @spec openspec/specs/public-publication/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Reads the publishable facts of a decision.
 *
 * @spec openspec/specs/public-publication/spec.md
 */
class DecisionPublicationFacts {
	/**
	 * The remedy clause to publish, or null when the decision carries none.
	 *
	 * Copied field by field rather than passed through, so a clause that grew
	 * an internal field upstream cannot arrive on the public feed by accident.
	 * Omitted entirely when the decision was never stamped: an empty clause on
	 * a publication would read as "no remedy is open", which is a statement
	 * `geen` exists to make deliberately.
	 *
	 * @param array<string,mixed> $source Decision object data.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-007)
	 *
	 * @return array<string,mixed>|null The clause, or null.
	 */
	public function remedyClause(array $source): ?array {
		$clause = ($source['legalRemedyClause'] ?? null);
		if (is_array($clause) === false || $clause === []) {
			return null;
		}

		return self::normalisedClause(clause: $clause);
	}//end remedyClause()

	/**
	 * A remedy clause with every field trimmed and typed, or null when it names neither a kind nor a text.
	 *
	 * @param array<string,mixed> $clause The declared clause.
	 *
	 * @return array{kind: string, termDays: int, body: string, text: string}|null
	 */
	private static function normalisedClause(array $clause): ?array {
		$kind = trim((string)($clause['kind'] ?? ''));
		$text = trim((string)($clause['text'] ?? ''));
		if ($kind === '' && $text === '') {
			return null;
		}

		return [
			'kind' => $kind,
			'termDays' => (int)($clause['termDays'] ?? 0),
			'body' => trim((string)($clause['body'] ?? '')),
			'text' => $text,
		];
	}//end normalisedClause()

	/**
	 * Extract for/against/abstain totals from a decision; never per-member votes.
	 *
	 * @param array<string,mixed> $source Decision object data.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return array{for:int,against:int,abstain:int}
	 */
	public function voteTotals(array $source): array {
		// Prefer explicit aggregate fields on the decision; fall back to a
		// nested voteResult object. Per-member vote records are never read.
		$result = ($source['voteResult'] ?? $source['votingResult'] ?? $source);

		return [
			'for' => (int)($result['votesFor'] ?? $result['for'] ?? 0),
			'against' => (int)($result['votesAgainst'] ?? $result['against'] ?? 0),
			'abstain' => (int)($result['votesAbstain'] ?? $result['abstain'] ?? 0),
		];

	}//end voteTotals()
}//end class
