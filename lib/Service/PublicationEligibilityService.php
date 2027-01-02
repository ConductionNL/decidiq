<?php

/**
 * Decidiq Publication Eligibility Service
 *
 * Single home for the public-publication structural deny-list and the
 * server-side gates governing which governance objects may be published to the
 * public surface. Board-governance entities, votes/rounds, conflict
 * declarations and audit logs are never publishable; recordings and raw
 * transcripts of a governance meeting are confidential to the body's members
 * and are NEVER eligible for public publication — the approved Minutes are the
 * only public record.
 *
 * This file is the single deny-list home shared by two changes:
 *   - meeting-transcription-ai-minutes seeds the schema/file deny-list with
 *     `Transcript` and recording files (its task 2.7) via DENIED_SCHEMAS /
 *     DENIED_FILE_MARKERS / DENIED_FILE_EXTENSIONS and the dependency-free
 *     isSchemaDenied/isFileDenied/assertPublishable helpers.
 *   - publish-decisions-via-opencatalogi adds the board-governance family and
 *     the lifecycle eligibility gates (its tasks 2.2/2.3) via DENY_TYPES and
 *     isDeniedType/assertEligible.
 * The two deny-lists are unioned here so the merge reconciles cleanly.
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
 * @spec openspec/specs/meeting-transcription/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DomainException;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\Records\SecurityClassification;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stateless service that decides whether a governance object is publishable.
 *
 * Two independent gates, evaluated in order:
 *   1. Structural type DENY-LIST — refused before any eligibility evaluation
 *      (board-governance family, votes/rounds, confidential resolutions,
 *      conflict declarations, audit logs, transcripts, recordings).
 *   2. Lifecycle/state eligibility per source type (decision / agenda / minutes).
 *
 * It also owns the schema/file deny-list seeded by the meeting-transcription
 * change (Transcript schema + recording-file markers/extensions), exposed via
 * the dependency-free isSchemaDenied/isFileDenied/assertPublishable helpers.
 * Both deny-lists live here as a single, testable home.
 *
 * @spec openspec/specs/public-publication/spec.md
 * @spec openspec/specs/meeting-transcription/spec.md
 */
class PublicationEligibilityService {
	/**
	 * Structural deny-list of object/schema types that are NEVER publishable.
	 *
	 * Matched case-insensitively against the schema slug AND the object's
	 * declared type discriminators. Includes the meeting-transcription family
	 * (Transcript, recording) so the deny-lists union cleanly.
	 *
	 * @var string[]
	 */
	public const DENY_TYPES = [
		'boardmeeting',
		'board-meeting',
		'boardminutes',
		'board-minutes',
		'boardmaterial',
		'board-material',
		'boardvote',
		'board-vote',
		'conflictofinterest',
		'conflict-of-interest',
		'boardauditlogentry',
		'audit-trail',
		'auditlogentry',
		'vote',
		'votinground',
		'voting-round',
		'transcript',
		'recording',
	];

	/**
	 * Schema slugs that are structurally ineligible for public publication.
	 *
	 * @var string[]
	 */
	public const DENIED_SCHEMAS = [
		'transcript',
	];

	/**
	 * File-name patterns (lowercase substrings) treated as confidential
	 * recording/transcript artefacts that must never be published.
	 *
	 * @var string[]
	 */
	public const DENIED_FILE_MARKERS = [
		'recording',
		'transcript',
	];

	/**
	 * Audio extensions whose files are confidential recordings.
	 *
	 * @var string[]
	 */
	public const DENIED_FILE_EXTENSIONS = [
		'mp3',
		'wav',
		'm4a',
		'ogg',
		'oga',
		'opus',
		'flac',
		'mka',
		'webm',
	];

	/**
	 * Reads the confidentiality restrictions on a decision.
	 *
	 * @var ConfidentialityRestrictions
	 */
	private readonly ConfidentialityRestrictions $confidentiality;

	/**
	 * Builds a theme's timeline, so a theme with nothing published is refused.
	 *
	 * @var ThemeTimelineBuilder
	 */
	private readonly ThemeTimelineBuilder $themeTimeline;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface                  $logger          Logger.
	 * @param ObjectServiceInterface           $objectService   The OpenRegister object service.
	 * @param ConfidentialityRestrictions|null $confidentiality Reads the restrictions that keep a
	 *        decision out of the public. Null builds it on the same object service, so the
	 *        check always runs; it is never skipped.
	 * @param ThemeTimelineBuilder|null        $themeTimeline   Builds a theme's timeline; null builds
	 *        it on the same object service.
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		?ConfidentialityRestrictions $confidentiality=null,
		?ThemeTimelineBuilder $themeTimeline=null,
	) {
		$this->confidentiality = ($confidentiality ?? new ConfidentialityRestrictions(objectService: $objectService));
		$this->themeTimeline   = ($themeTimeline ?? new ThemeTimelineBuilder(objectService: $objectService, logger: $logger));
	}//end __construct()

	/**
	 * Determine whether a schema/type is on the structural deny-list.
	 *
	 * Evaluated BEFORE any lifecycle eligibility check — board-governance and
	 * confidential outputs are structurally non-publishable regardless of state.
	 *
	 * @param string $schema Source schema slug (decision|meeting|minutes|...).
	 * @param array<string,mixed> $objectData The object payload (for discriminators).
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return bool True when publication must be structurally refused.
	 */
	public function isDeniedType(string $schema, array $objectData): bool {
		// A record labelled above public (records-management-archiving,
		// REQ-RMA-008) is never published, whatever its lifecycle.
		return self::hasDeniedType(schema: $schema, objectData: $objectData)
			|| $this->isClassified(objectData: $objectData)
			|| self::isConfidentialResolution(objectData: $objectData);
	}//end isDeniedType()

	/**
	 * Whether the schema, or one of the object's type discriminators, is on the deny-list.
	 *
	 * @param string              $schema     Source schema slug.
	 * @param array<string,mixed> $objectData The object payload.
	 *
	 * @return bool
	 */
	private static function hasDeniedType(string $schema, array $objectData): bool {
		$candidates = array_merge([strtolower($schema)], self::discriminatorsOf(objectData: $objectData));

		return array_intersect($candidates, self::DENY_TYPES) !== [];
	}//end hasDeniedType()

	/**
	 * The object's type discriminators, lower-cased.
	 *
	 * Object-level discriminators can flip an otherwise-allowed schema into
	 * the deny-list (e.g. a confidential Resolution-type decision).
	 *
	 * @param array<string,mixed> $objectData The object payload.
	 *
	 * @return list<string>
	 */
	private static function discriminatorsOf(array $objectData): array {
		$values = [];
		foreach (['type', 'objectType', 'decisionType', 'meetingType'] as $key) {
			$value = ($objectData[$key] ?? null);
			if (is_string($value) === true && $value !== '') {
				$values[] = strtolower($value);
			}
		}

		return $values;
	}//end discriminatorsOf()

	/**
	 * Whether the object is a resolution carrying a confidentiality classification:
	 * never publishable, board confidentiality wins.
	 *
	 * @param array<string,mixed> $objectData The object payload.
	 *
	 * @return bool
	 */
	private static function isConfidentialResolution(array $objectData): bool {
		$classification = strtolower((string)($objectData['confidentiality'] ?? $objectData['classification'] ?? ''));

		return ($objectData['decisionType'] ?? '') === 'resolution'
			&& in_array($classification, ['confidential', 'secret', 'restricted'], true) === true;
	}//end isConfidentialResolution()

	/**
	 * Whether the record carries a security label above public
	 * (records-management-archiving, REQ-RMA-008).
	 *
	 * @param array<string,mixed> $objectData The object payload
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-008-security-classification-labels-on-archival-records
	 */
	private function isClassified(array $objectData): bool {
		return (new SecurityClassification())->isPublishable(label: (string)($objectData['securityClassification'] ?? '')) === false;
	}//end isClassified()

	/**
	 * Whether a schema slug is on the structural publication deny-list.
	 *
	 * @param string $schemaSlug The schema slug (kebab-case, e.g. 'transcript').
	 *
	 * @return bool True when the schema can never be published.
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	public function isSchemaDenied(string $schemaSlug): bool {
		return in_array(strtolower(trim($schemaSlug)), self::DENIED_SCHEMAS, true);
	}//end isSchemaDenied()

	/**
	 * Whether a file is a confidential recording/transcript artefact.
	 *
	 * @param string $fileName File name (with extension) or path.
	 *
	 * @return bool True when the file can never be published.
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	public function isFileDenied(string $fileName): bool {
		$lower = strtolower(basename(trim($fileName)));
		if ($lower === '') {
			return false;
		}

		$ext = (string)pathinfo($lower, PATHINFO_EXTENSION);
		if (in_array($ext, self::DENIED_FILE_EXTENSIONS, true) === true) {
			return true;
		}

		foreach (self::DENIED_FILE_MARKERS as $marker) {
			if (str_contains($lower, $marker) === true) {
				return true;
			}
		}

		return false;
	}//end isFileDenied()

	/**
	 * Assert that a publication target is eligible, throwing on a denied target.
	 *
	 * Payload-construction callers invoke this before building any public
	 * payload so a denied schema or recording file is refused regardless of
	 * status or actor.
	 *
	 * @param string $schemaSlug The target schema slug.
	 * @param string|null $fileName Optional target file name/path.
	 *
	 * @return void
	 *
	 * @throws DomainException When the target is on the deny-list (code 422).
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	public function assertPublishable(string $schemaSlug, ?string $fileName = null): void {
		if ($this->isSchemaDenied(schemaSlug: $schemaSlug) === true) {
			throw new DomainException(
				sprintf('Objects of type "%s" are not publishable (structural deny-list).', $schemaSlug),
				422
			);
		}

		if ($fileName !== null && $this->isFileDenied(fileName: $fileName) === true) {
			throw new DomainException(
				sprintf('File "%s" is a confidential recording/transcript and is not publishable.', $fileName),
				422
			);
		}

	}//end assertPublishable()

	/**
	 * Evaluate full publication eligibility for a source object.
	 *
	 * Runs the deny-list first, then the per-type lifecycle/state gate. Throws
	 * on any failure so callers can surface a precise error; returns the
	 * resolved object data on success.
	 *
	 * @param string $sourceType One of decision|agenda|minutes.
	 * @param string $sourceId UUID of the source object.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @throws MissingObjectException When the source object does not exist.
	 * @throws AccessDeniedException When structurally denied or not yet eligible.
	 *
	 * @return array<string,mixed> The resolved source object data.
	 */
	public function assertEligible(string $sourceType, string $sourceId): array {
		$schema = $this->schemaForType(sourceType: $sourceType);
		$data = $this->loadObject(schema: $schema, id: $sourceId);

		if ($this->isDeniedType(schema: $schema, objectData: $data) === true) {
			throw new AccessDeniedException(message: 'This kind of item cannot be published.');
		}

		if ($sourceType === 'incoming-document') {
			$this->assertDocumentNotRestricted(documentId: $sourceId);
		}

		$this->assertTypeEligible(sourceType: $sourceType, source: ['id' => $sourceId, 'data' => $data]);

		return $data;
	}//end assertEligible()

	/**
	 * Run the eligibility rule of one source type; a decision is also checked
	 * for a confidentiality restriction.
	 *
	 * @param string                                    $sourceType One of the publishable source types.
	 * @param array{id: string, data: array<string,mixed>} $source     The source's id and its object data.
	 *
	 * @throws AccessDeniedException When not eligible, or the type is unknown.
	 *
	 * @return void
	 */
	private function assertTypeEligible(string $sourceType, array $source): void {
		if ($sourceType === 'decision') {
			$this->assertDecisionEligible(data: $source['data']);
			$this->assertDecisionNotRestricted(decisionId: $source['id']);
			return;
		}

		$this->typeCheck(sourceType: $sourceType)($source['data']);
	}//end assertTypeEligible()

	/**
	 * The eligibility rule of a non-decision source type.
	 *
	 * @param string $sourceType The source type.
	 *
	 * @throws AccessDeniedException When the type is unknown.
	 *
	 * @return callable(array<string,mixed>): void
	 */
	private function typeCheck(string $sourceType): callable {
		return match ($sourceType) {
			'agenda' => $this->assertAgendaEligible(...),
			'minutes' => $this->assertMinutesEligible(...),
			'activity' => $this->assertActivityEligible(...),
			'theme' => $this->assertThemeEligible(...),
			'incoming-document' => $this->assertIncomingDocumentEligible(...),
			default => throw new AccessDeniedException(message: 'Unknown publication source type: ' . $sourceType),
		};
	}//end typeCheck()

	/**
	 * Assert a decision is in a publishable lifecycle (decided|enacted).
	 *
	 * @param array<string,mixed> $data Decision object data.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @throws AccessDeniedException When not eligible.
	 *
	 * @return void
	 */
	private function assertDecisionEligible(array $data): void {
		$lifecycle = (string)($data['lifecycle'] ?? '');
		if (in_array($lifecycle, ['decided', 'enacted'], true) === false) {
			throw new AccessDeniedException(
				message: 'Only a decision that was taken or enacted can be published.'
			);
		}

	}//end assertDecisionEligible()

	/**
	 * Refuse a document under an imposed or ratified geheimhouding, naming it and its ground.
	 *
	 * @param string $documentId The document id.
	 *
	 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-009-publication-guard-for-objects-under-active-geheimhouding
	 *
	 * @throws AccessDeniedException When a restriction keeps the document out.
	 * @throws \OCA\Decidiq\Exception\ConfidentialityUnreadableException When the restrictions cannot be read.
	 *
	 * @return void
	 */
	private function assertDocumentNotRestricted(string $documentId): void {
		$restriction = $this->confidentiality->activeRestrictionOfDocument(documentId: $documentId);
		if ($restriction === null) {
			return;
		}

		throw new AccessDeniedException(
			message: sprintf(
				'This document is under geheimhouding %s (ground: %s) and cannot be published.',
				$restriction['id'],
				$this->groundCitation(groundId: $restriction['ground'])
			)
		);
	}//end assertDocumentNotRestricted()

	/**
	 * The citation of a ground; its id when the ground cannot be loaded.
	 *
	 * @param string $groundId The ground id.
	 *
	 * @return string The citation.
	 */
	private function groundCitation(string $groundId): string {
		if ($groundId === '') {
			return $groundId;
		}

		try {
			return (string)($this->loadObject(schema: 'confidentiality-ground', id: $groundId)['citation'] ?? $groundId);
		} catch (MissingObjectException) {
			return $groundId;
		}
	}//end groundCitation()

	/**
	 * Refuse a decision under an imposed or ratified confidentiality restriction.
	 *
	 * @param string $decisionId The decision id.
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
	 *
	 * @throws AccessDeniedException When a restriction keeps the decision out.
	 * @throws \OCA\Decidiq\Exception\ConfidentialityUnreadableException When the restrictions cannot be read.
	 *
	 * @return void
	 */
	private function assertDecisionNotRestricted(string $decisionId): void {
		if ($this->confidentiality->isDecisionRestricted(decisionId: $decisionId) === true) {
			throw new AccessDeniedException(
				message: 'This decision is confidential and cannot be published.'
			);
		}
	}//end assertDecisionNotRestricted()

	/**
	 * Assert a meeting may go on the residents' calendar: it is public. No
	 * convocation or agenda is needed, which is the difference from `agenda`.
	 *
	 * @param array<string,mixed> $data Meeting object data.
	 *
	 * @spec openspec/specs/activity-calendar/spec.md#requirement-req-acal-004-staff-publish-a-public-meeting-to-the-residents-calendar
	 *
	 * @throws AccessDeniedException When the meeting is not public.
	 *
	 * @return void
	 */
	private function assertActivityEligible(array $data): void {
		if (($data['isPublic'] ?? false) !== true) {
			throw new AccessDeniedException(
				message: 'Only public meetings can be published to the public calendar.'
			);
		}
	}//end assertActivityEligible()

	/**
	 * A theme is publishable when the griffie marked it public and at least one
	 * linked item is published itself: a theme page never reveals an item that
	 * has no publication of its own.
	 *
	 * @param array<string,mixed> $data The theme object data.
	 *
	 * @spec openspec/changes/archive/2026-11-24-publication-theme-pages/specs/public-publication/spec.md#requirement-req-thp-003-a-published-theme-carries-only-published-items
	 *
	 * @return void
	 */
	private function assertThemeEligible(array $data): void {
		if (($data['isPublic'] ?? false) !== true) {
			throw new AccessDeniedException(
				message: 'Only a theme marked public can be published.'
			);
		}

		if ($this->themeTimeline->publishedEntries(theme: $data) === []) {
			throw new AccessDeniedException(
				message: 'Publish at least one item of this theme first.'
			);
		}
	}//end assertThemeEligible()

	/**
	 * Assert an incoming document is publishable: the council confirmed its
	 * routing (or it is disposed of) at a public meeting, the meeting of the
	 * "lijst ingekomen stukken" agenda item it was placed on.
	 *
	 * @param array<string,mixed> $data IngekomenStuk object data.
	 *
	 * @spec openspec/changes/archive/2026-11-24-toezeggingen-ingekomen-stukken/specs/ingekomen-stukken-register/spec.md#requirement-req-005-public-publication-with-woo-aware-anonymisation
	 *
	 * @throws AccessDeniedException When not eligible.
	 *
	 * @return void
	 */
	private function assertIncomingDocumentEligible(array $data): void {
		$lifecycle = (string)($data['lifecycle'] ?? '');
		if (in_array($lifecycle, ['routing-determined', 'disposed'], true) === false) {
			throw new AccessDeniedException(
				message: 'Only an incoming document whose routing the council confirmed can be published.'
			);
		}

		$agendaItemId = (string)($data['listAgendaItem'] ?? '');
		$meetingId    = '';
		if ($agendaItemId !== '') {
			$meetingId = (string)($this->loadObject(schema: 'agenda-item', id: $agendaItemId)['meeting'] ?? '');
		}

		if ($meetingId === '' || ($this->loadObject(schema: 'meeting', id: $meetingId)['isPublic'] ?? false) !== true) {
			throw new AccessDeniedException(
				message: 'Only an incoming document confirmed at a public meeting can be published.'
			);
		}
	}//end assertIncomingDocumentEligible()

	/**
	 * Assert a meeting agenda is publishable (isPublic + convocation sent).
	 *
	 * @param array<string,mixed> $data Meeting object data.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @throws AccessDeniedException When not eligible.
	 *
	 * @return void
	 */
	private function assertAgendaEligible(array $data): void {
		if (($data['isPublic'] ?? false) !== true) {
			throw new AccessDeniedException(
				message: 'Only the agenda of a public meeting can be published.'
			);
		}

		$convocationSent = ($data['convocationSentAt'] ?? $data['convocationSent'] ?? null);
		if (empty($convocationSent) === true) {
			throw new AccessDeniedException(
				message: 'Send the convocation of the meeting before you publish the agenda.'
			);
		}

	}//end assertAgendaEligible()

	/**
	 * Assert a set of minutes is publishable (lifecycle approved).
	 *
	 * @param array<string,mixed> $data Minutes object data.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @throws AccessDeniedException When not eligible.
	 *
	 * @return void
	 */
	private function assertMinutesEligible(array $data): void {
		$lifecycle = (string)($data['lifecycle'] ?? '');
		if (in_array($lifecycle, ['approved', 'signed', 'published'], true) === false) {
			throw new AccessDeniedException(
				message: 'Only approved minutes can be published.'
			);
		}

	}//end assertMinutesEligible()

	/**
	 * Map a publication source type to its OR schema slug.
	 *
	 * @param string $sourceType One of decision|agenda|minutes.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return string The schema slug.
	 */
	private function schemaForType(string $sourceType): string {
		return match ($sourceType) {
			'decision' => 'decision',
			'agenda' => 'meeting',
			'activity' => 'meeting',
			'minutes' => 'minutes',
			'theme' => 'governance-theme',
			'incoming-document' => 'ingekomen-stuk',
			default => $sourceType,
		};

	}//end schemaForType()

	/**
	 * Load a source object from OpenRegister and return its data array.
	 *
	 * @param string $schema Schema slug.
	 * @param string $id Object UUID.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @throws MissingObjectException When the object does not exist.
	 *
	 * @return array<string,mixed> The object data.
	 */
	private function loadObject(string $schema, string $id): array {
		try {
			$entity = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: 'decidiq', schema: $schema));
		} catch (Throwable $e) {
			$this->logger->error('Decidiq publication: failed to load source object', ['exception' => $e->getMessage()]);
			throw new MissingObjectException(message: 'The item could not be loaded.');
		}

		if ($entity === null) {
			throw new MissingObjectException(message: 'The item was not found.');
		}

		return $entity->jsonSerialize();
	}//end loadObject()
}//end class
