<?php

/**
 * Which version of a governing document is in force on a date, and the save rules of a version.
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
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCA\Decidiq\Exception\GoverningDocumentVersionRefusedException;
use OCA\Decidiq\Kernel\Contracts\GoverningDocumentConsolidatorInterface;
use OCA\Decidiq\Service\GoverningDocument\GoverningDocumentProjection;
use OCA\Decidiq\Service\GoverningDocument\GoverningDocumentRules;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Override;
use Throwable;

/**
 * In-force resolution over a document's version chain (REQ-GDR-004), the
 * activation-ordering guard, and the conditional trace rule (REQ-GDR-002).
 *
 * A version is SEALED once it reached `in-effect`: it is then `in-effect`,
 * `replaced` or `lapsed`. In-force resolution takes the sealed version with
 * the latest effective date on or before the date; that version is in force
 * unless it is `lapsed` without an expiry date, or its expiry date is on or
 * before the date. A document that is itself `lapsed` has no version in force.
 *
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 *
 * @psalm-api Reached through GoverningDocumentConsolidatorInterface, so psalm sees no caller of its public methods.
 */
class GoverningDocumentConsolidationService implements GoverningDocumentConsolidatorInterface {

	/**
	 * The document schema.
	 *
	 * @var string
	 */
	public const DOCUMENT_SCHEMA = 'governing-document';

	/**
	 * The version schema.
	 *
	 * @var string
	 */
	public const VERSION_SCHEMA = 'governing-document-versie';

	/**
	 * The states of a sealed version.
	 *
	 * @var string[]
	 */
	public const SEALED_STATES = ['in-effect', 'replaced', 'lapsed'];

	/**
	 * The fields of a version that a seal freezes (REQ-GDR-003).
	 *
	 * @var string[]
	 */
	public const SEALED_FIELDS = ['document', 'versionNumber', 'determinedBy', 'effectiveDate', 'deedDate', 'notary'];

	/**
	 * The decision schema, whose citations point at a document.
	 *
	 * @var string
	 */
	public const DECISION_SCHEMA = 'decision';

	/**
	 * The placeholder the example sets write for a reference not made yet.
	 */
	private const NIL_UUID = '00000000-0000-0000-0000-000000000000';

	/**
	 * The most citing decisions one read lists.
	 *
	 * @var int
	 */
	private const CITED_BY_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads documents and versions.
	 * @param GoverningDocumentRules $rules         The pure rules over a version chain.
	 * @param GoverningDocumentProjection $projection The public payload and citations.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly GoverningDocumentRules $rules = new GoverningDocumentRules(),
		private readonly GoverningDocumentProjection $projection = new GoverningDocumentProjection(),
	) {
	}//end __construct()

	/**
	 * The governing document, read with the caller's own rights.
	 *
	 * @param string $documentId The document uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	#[Override]
	public function readableDocument(string $documentId): ?array {
		return $this->readObject(id: $documentId, options: new ObjectFindOptions(register: 'decidiq', schema: self::DOCUMENT_SCHEMA), rbac: true);
	}//end readableDocument()

	/**
	 * The version of a document in force on a date, read with the caller's own rights.
	 *
	 * @param string            $documentId The document uuid.
	 * @param DateTimeImmutable $date       The date.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	#[Override]
	public function inForceOn(string $documentId, DateTimeImmutable $date): ?array {
		$document = $this->readableDocument(documentId: $documentId);
		if ($document === null || ($document['status'] ?? null) === 'lapsed') {
			return null;
		}

		return $this->rules->resolveInForce(versions: $this->versionsOf(documentId: $documentId, rbac: true), date: $date->format('Y-m-d'));
	}//end inForceOn()

	/**
	 * Refuse a version the register may not hold.
	 *
	 * Reads the document's other versions without the caller's rights: the
	 * rules are about the whole chain, whoever may see it.
	 *
	 * @param array<string, mixed> $version The version about to be saved.
	 *
	 * @return void
	 *
	 * @throws GoverningDocumentVersionRefusedException When it is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	#[Override]
	public function assertAcceptable(array $version): void {
		$documentId = $this->rules->reference(value: ($version['document'] ?? null));
		if ($documentId === '') {
			return;
		}

		try {
			$siblings = $this->versionsOf(documentId: $documentId, rbac: false);
		} catch (Throwable $e) {
			throw new GoverningDocumentVersionRefusedException(
				message: 'The version was not saved: the other versions of its document could not be read to check it. Try again in a moment.',
				code: 0,
				previous: $e
			);
		}

		$ownId = $this->rules->idOf(row: $version);
		$others = array_values(
			array_filter(
				$siblings,
				fn (array $sibling): bool => $ownId === '' || $this->rules->idOf(row: $sibling) !== $ownId
			)
		);

		$this->rules->assertTraced(others: $others, version: $version);
		$this->rules->assertUniqueNumber(others: $others, version: $version);
		$this->rules->assertActivationOrder(others: $others, version: $version);
		$this->assertDecisionResolves(version: $version);
	}//end assertAcceptable()

	/**
	 * Refuse a version whose enacting decision does not exist.
	 *
	 * The trace rule asks for a resolvable decision, not a filled-in field.
	 * Checked while the version is still open: once sealed, `determinedBy`
	 * is frozen, and a later change of state (to replaced or lapsed) must
	 * not fail on a decision removed since. A decision that cannot be read
	 * refuses the save, as a sibling read does. The nil uuid is the example
	 * sets' placeholder for "no decision yet" and is not looked up.
	 *
	 * @param array<string, mixed> $version The version about to be saved.
	 *
	 * @return void
	 *
	 * @throws GoverningDocumentVersionRefusedException When it is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register/specs/governing-documents-register/spec.md#requirement-req-gdr-002-governingdocumentversie-traced-to-its-enacting-decision
	 */
	private function assertDecisionResolves(array $version): void {
		$decision = $this->rules->reference(value: ($version['determinedBy'] ?? null));
		if (in_array($decision, ['', self::NIL_UUID], true) === true || $this->rules->isSealed(version: $version) === true) {
			return;
		}

		try {
			$found = $this->systemRead(id: $decision, schema: self::DECISION_SCHEMA);
		} catch (Throwable $e) {
			throw new GoverningDocumentVersionRefusedException(
				message: 'The version was not saved: its enacting decision could not be read to check it. Try again in a moment.',
				code: 0,
				previous: $e
			);
		}

		if ($found === null) {
			throw new GoverningDocumentVersionRefusedException(
				message: 'The version was not saved: its enacting decision (determinedBy) ' . $decision . ' does not exist.'
			);
		}
	}//end assertDecisionResolves()

	/**
	 * Refuse an edit of a sealed version's frozen fields (REQ-GDR-003).
	 *
	 * @param array<string, mixed> $before The version as stored.
	 * @param array<string, mixed> $after  The version about to be saved.
	 *
	 * @return void
	 *
	 * @throws GoverningDocumentVersionRefusedException When it is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	#[Override]
	public function assertEditable(array $before, array $after): void {
		$this->rules->assertSealedUnchanged(before: $before, after: $after);
	}//end assertEditable()

	/**
	 * The decisions citing a document, read with the caller's own rights
	 * (REQ-GDR-005): each with the articles it cites and the pinned version.
	 *
	 * @param string $documentId The document uuid.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	#[Override]
	public function citingDecisions(string $documentId): array {
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema(self::DOCUMENT_SCHEMA);
		$page = $this->objectService->getObjectUsedBy(
			objectId: $documentId,
			query: ['_limit' => self::CITED_BY_LIMIT],
			_rbac: true,
			_multitenancy: true
		);

		$decisions = [];
		foreach (self::rowsOf(page: $page) as $row) {
			$citations = $this->projection->citationsOf(decision: $row, documentId: $documentId);
			if ($citations === []) {
				continue;
			}

			$decisions[] = [
				'id' => $this->rules->idOf(row: $row),
				'title' => (string)($row['title'] ?? ($row['name'] ?? '')),
				'decisionDate' => ($row['decisionDate'] ?? null),
				'articles' => array_values(array_filter(array_column($citations, 'article'), fn (mixed $a): bool => is_string($a) && trim($a) !== '')),
				'versions' => array_values(array_filter(array_map(fn (array $c): string => $this->rules->reference(value: ($c['version'] ?? null)), $citations))),
			];
		}

		return $decisions;
	}//end citingDecisions()

	/**
	 * The public view of a document (REQ-GDR-007), or null when it is not
	 * public: not marked public, lapsed, or without a version in effect today.
	 *
	 * Only the citation title, type, the governing body's name and the version
	 * in force today (its number, dates and consolidated text) are in it; a
	 * draft or adopted version, the notes and the notary never are.
	 *
	 * @param string            $documentId The document uuid.
	 * @param DateTimeImmutable $today      The day the view answers for.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	#[Override]
	public function publicView(string $documentId, DateTimeImmutable $today): ?array {
		$document = $this->systemRead(id: $documentId, schema: self::DOCUMENT_SCHEMA);
		if ($document === null || $this->isPublished(document: $document) === false) {
			return null;
		}

		$version = $this->rules->resolveInForce(versions: $this->versionsOf(documentId: $documentId, rbac: false), date: $today->format('Y-m-d'));
		if ($version === null) {
			return null;
		}

		return $this->publicPayloadOf(document: $document, version: $version);
	}//end publicView()

	/**
	 * Whether a document is public and not lapsed.
	 *
	 * @param array<string, mixed> $document The document.
	 *
	 * @return bool
	 */
	private function isPublished(array $document): bool {
		if (($document['isPublic'] ?? false) !== true) {
			return false;
		}

		return ($document['status'] ?? null) !== 'lapsed';
	}//end isPublished()

	/**
	 * The public payload of a document and its version in force.
	 *
	 * @param array<string, mixed> $document The document.
	 * @param array<string, mixed> $version  The version in force.
	 *
	 * @return array<string, mixed>
	 */
	private function publicPayloadOf(array $document, array $version): array {
		return $this->projection->publicPayload(
			source: [
				'document' => $document,
				'version' => $version,
				'bodyName' => $this->bodyNameOf(document: $document),
				'files' => $this->versionFiles(version: $version),
			]
		);
	}//end publicPayloadOf()

	/**
	 * The name of the body a document belongs to, read without the reader's RBAC.
	 *
	 * @param array<string, mixed> $document The document.
	 *
	 * @return string The body's name or title, or ''.
	 */
	private function bodyNameOf(array $document): string {
		$body = $this->systemRead(id: $this->rules->reference(value: ($document['governingBody'] ?? null)), schema: 'governance-body');

		return (string)($body['name'] ?? ($body['title'] ?? ''));
	}//end bodyNameOf()

	/**
	 * The files attached to a version, read without the reader's RBAC.
	 *
	 * A version always carries an id, so no empty-id guard is needed.
	 *
	 * @param array<string, mixed> $version The version.
	 *
	 * @return array<int|string, mixed> The version's files.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	private function versionFiles(array $version): array {
		$withFiles = $this->readObject(
			id: $this->rules->idOf(row: $version),
			options: new ObjectFindOptions(register: 'decidiq', schema: self::VERSION_SCHEMA, files: true),
			rbac: false
		);

		return (array)($withFiles['@self']['files'] ?? []);
	}//end versionFiles()

	/**
	 * Write the effective date of a version just put in effect onto its
	 * document, so the register lists it without resolving versions
	 * (REQ-GDR-006). Any other version is left alone.
	 *
	 * @param array<string, mixed> $version The version just saved.
	 *
	 * @return bool Whether the document was updated.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	#[Override]
	public function recordCurrentEffectiveDate(array $version): bool {
		$effective = $this->rules->date(value: ($version['effectiveDate'] ?? null));
		$documentId = $this->rules->reference(value: ($version['document'] ?? null));
		if (($version['status'] ?? null) !== 'in-effect' || $effective === '' || $documentId === '') {
			return false;
		}

		$document = $this->systemRead(id: $documentId, schema: self::DOCUMENT_SCHEMA);
		if ($document === null || $this->rules->date(value: ($document['currentEffectiveDate'] ?? null)) === $effective) {
			return false;
		}

		$document['currentEffectiveDate'] = $effective;
		unset($document['@self']);
		$this->objectService->saveObject(
			object: $document,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: self::DOCUMENT_SCHEMA),
				uuid: $documentId
			),
			_rbac: false,
			_multitenancy: false
		);

		return true;
	}//end recordCurrentEffectiveDate()

	/**
	 * A document's versions.
	 *
	 * @param string $documentId The document uuid.
	 * @param bool   $rbac       Whether to read with the caller's rights.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function versionsOf(string $documentId, bool $rbac): array {
		$rows = $this->objectService->findAll(
			config: [
				'filters' => [
					'register' => 'decidiq',
					'schema' => self::VERSION_SCHEMA,
					'document' => $documentId,
				],
			],
			_rbac: $rbac,
			_multitenancy: $rbac
		);

		$versions = [];
		foreach (self::rowsOf(page: $rows) as $data) {
			if ($this->rules->reference(value: ($data['document'] ?? null)) === $documentId) {
				$versions[] = $data;
			}
		}

		return $versions;
	}//end versionsOf()

	/**
	 * An object read without the caller's rights, or null.
	 *
	 * @param string $id     The uuid.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function systemRead(string $id, string $schema): ?array {
		if ($id === '') {
			return null;
		}

		return $this->readObject(id: $id, options: new ObjectFindOptions(register: 'decidiq', schema: $schema), rbac: false);
	}//end systemRead()

	/**
	 * One object, read with or without the caller's rights, or null when it does not exist.
	 *
	 * @param string             $id      The uuid.
	 * @param ObjectFindOptions  $options The register, schema and files.
	 * @param bool               $rbac    Whether the caller's rights and organisation apply.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readObject(string $id, ObjectFindOptions $options, bool $rbac): ?array {
		try {
			$entity = $this->objectService->find(id: $id, options: $options, _rbac: $rbac, _multitenancy: $rbac);
		} catch (DoesNotExistException) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return (array)$entity->jsonSerialize();
	}//end readObject()

	/**
	 * The rows of a list answer, as arrays.
	 *
	 * @param array<mixed> $page The answer: a page with `results`, or a list.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function rowsOf(array $page): array {
		$rows = [];
		foreach (($page['results'] ?? $page) as $row) {
			$data = $row;
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$data = $row->jsonSerialize();
			}

			if (is_array($data) === true) {
				$rows[] = $data;
			}
		}

		return $rows;
	}//end rowsOf()

}//end class
