<?php

/**
 * Decidiq ConfidentialityRestrictions
 *
 * Reads the confidentiality-restriction objects that keep a decision out of
 * the public.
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
 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\ConfidentialityUnreadableException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Throwable;

/**
 * Whether a decision is under an active confidentiality restriction.
 *
 * Confidentiality lives in `confidentiality-restriction` objects (scope
 * decision, targetDecision, lifecycle imposed / ratified / dissolved), not
 * on the decision. The read runs in system context, so the answer does not
 * depend on whether the publishing user may read the restriction, and it
 * fails closed: restrictions that cannot be read raise, never answer "no".
 *
 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
 */
class ConfidentialityRestrictions {

	/**
	 * The filters that select decision-scoped restrictions.
	 *
	 * @var array<string, string>
	 */
	private const DECISION_RESTRICTION_FILTERS = [
		'register' => 'decidiq',
		'schema' => 'confidentiality-restriction',
		'scope' => 'decision',
	];

	/**
	 * Restriction states that keep a decision out of the public.
	 */
	private const ACTIVE_STATES = ['imposed', 'ratified'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Whether an imposed or ratified restriction targets this decision.
	 *
	 * @param string $decisionId The decision id.
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
	 *
	 * @throws ConfidentialityUnreadableException When the restrictions cannot be read.
	 *
	 * @return bool True when the decision may not be published.
	 */
	public function isDecisionRestricted(string $decisionId): bool {
		// The filter narrows the read; the check below decides, so a filter
		// OpenRegister ignores can only make the read wider, never let a
		// restricted decision through.
		foreach ($this->restrictionRows(decisionId: $decisionId) as $row) {
			if ($this->isActiveRestrictionOf(row: $row, decisionId: $decisionId) === true) {
				return true;
			}
		}

		return false;
	}//end isDecisionRestricted()

	/**
	 * The active restriction on a document, if one keeps it out of publication.
	 *
	 * @param string $documentId The document id.
	 *
	 * @return array{id: string, ground: string}|null The blocking restriction's id and ground id, or null.
	 *
	 * @throws ConfidentialityUnreadableException When the restrictions cannot be read.
	 *
	 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-009-publication-guard-for-objects-under-active-geheimhouding
	 */
	public function activeRestrictionOfDocument(string $documentId): ?array {
		foreach ($this->documentRows(documentId: $documentId) as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if ($this->isActiveRestrictionOfDocument(row: $row, documentId: $documentId) === true) {
				return ['id' => (string)($row['id'] ?? $row['uuid'] ?? ''), 'ground' => (string)($row['ground'] ?? '')];
			}
		}

		return null;
	}//end activeRestrictionOfDocument()

	/**
	 * The document-scoped restriction rows that name a document.
	 *
	 * @param string $documentId The document id.
	 *
	 * @return iterable<mixed> The rows.
	 *
	 * @throws ConfidentialityUnreadableException When the restrictions cannot be read.
	 */
	private function documentRows(string $documentId): iterable {
		$filters = ['register' => 'decidiq', 'schema' => 'confidentiality-restriction', 'scope' => 'document', 'targetDocument' => $documentId];
		try {
			$rows = $this->objectService->findAll(config: ['filters' => $filters], _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			throw new ConfidentialityUnreadableException(
				message: 'The document was not published: its confidentiality could not be checked. Try again in a moment.',
				previous: $e
			);
		}

		return ($rows['results'] ?? $rows);
	}//end documentRows()

	/**
	 * Whether a row is an imposed or ratified restriction of this document.
	 *
	 * @param mixed  $row        The row.
	 * @param string $documentId The document id.
	 *
	 * @return bool
	 */
	private function isActiveRestrictionOfDocument(mixed $row, string $documentId): bool {
		return is_array($row) === true
			&& (string)($row['targetDocument'] ?? '') === $documentId
			&& in_array(($row['lifecycle'] ?? ''), self::ACTIVE_STATES, true) === true;
	}//end isActiveRestrictionOfDocument()

	/**
	 * The decision-scoped restriction rows that name a decision, read in
	 * system context.
	 *
	 * @param string $decisionId The decision id.
	 *
	 * @return iterable<mixed>
	 *
	 * @throws ConfidentialityUnreadableException When the restrictions cannot be read.
	 */
	private function restrictionRows(string $decisionId): iterable {
		try {
			$rows = $this->objectService->findAll(
				config: ['filters' => (self::DECISION_RESTRICTION_FILTERS + ['targetDecision' => $decisionId])],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			throw new ConfidentialityUnreadableException(
				message: 'The decision was not published: its confidentiality could not be checked. Try again in a moment.',
				previous: $e
			);
		}

		return ($rows['results'] ?? $rows);
	}//end restrictionRows()

	/**
	 * Whether a row is an active restriction on this very decision.
	 *
	 * @param mixed  $row        A restriction row (entity or array).
	 * @param string $decisionId The decision id.
	 *
	 * @return bool
	 */
	private function isActiveRestrictionOf(mixed $row, string $decisionId): bool {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false || (string)($row['targetDecision'] ?? '') !== $decisionId) {
			return false;
		}

		return in_array(($row['lifecycle'] ?? ''), self::ACTIVE_STATES, true);
	}//end isActiveRestrictionOf()
}//end class
