<?php

/**
 * Decidiq Regulator Export Service
 *
 * Phase 6 — exports resolutions and meeting minutes in regulator-friendly
 * archive formats. Provides a self-contained PDF skeleton renderer (no
 * third-party PDF library required) and a CSV emitter. Every export is
 * appended to the hash-chained audit log via AuditLogService so that
 * supervisory authorities can prove which records were handed over.
 *
 * Optionally delegates PDF generation to the docudesk leaf when its
 * service is available; falls back to the built-in skeleton renderer
 * otherwise so the regulator export endpoint always works.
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\RegulatorExportServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IL10N;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Regulator-facing export of resolutions and minutes.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
 *
 * @psalm-api Reached through RegulatorExportServiceInterface, so psalm sees no caller of its public methods.
 */
class RegulatorExportService implements RegulatorExportServiceInterface {

	/**
	 * Allowed export formats.
	 *
	 * @var string[]
	 */
	public const FORMATS = ['pdf', 'csv'];

	/**
	 * Allowed scopes — which dataset gets exported.
	 *
	 * @var string[]
	 */
	public const SCOPES = [
		'resolutions',
		'minutes',
		'audit-log',
	];

	/**
	 * Schema storing persisted regulator-export records.
	 *
	 * @var string
	 */
	public const SCHEMA = 'regulator-export';

	/**
	 * MIME type emitted per export format.
	 *
	 * @var array<string, string>
	 */
	private const CONTENT_TYPES = [
		'csv' => 'text/csv',
		'pdf' => 'application/pdf',
	];

	/**
	 * Renders the export body; owns all format-specific presentation rules.
	 *
	 * @var RegulatorExportRenderer
	 */
	private readonly RegulatorExportRenderer $renderer;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (lazy ObjectService + optional docudesk)
	 * @param LoggerInterface $logger Logger
	 * @param AuditLogService $auditLogService Hash-chained audit log
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly AuditLogService $auditLogService,
		private readonly ?IL10N $l10n=null,
	) {
		$this->renderer = new RegulatorExportRenderer(container: $container, logger: $logger);
	}//end __construct()

	/**
	 * A message in the reader's language.
	 *
	 * @param string   $text   The English source.
	 * @param string[] $params Values for the %s placeholders.
	 *
	 * @return string The translated text, or the source without a translator.
	 */
	private function translate(string $text, array $params=[]): string {
		if ($this->l10n === null) {
			return vsprintf($text, $params);
		}

		return $this->l10n->t($text, $params);
	}//end translate()

	/**
	 * Build and persist a regulator export.
	 *
	 * @param string $boardId UUID of the board to export
	 * @param string $scope One of self::SCOPES
	 * @param string $format One of self::FORMATS
	 * @param string $actor Acting user UID (for the audit log)
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
	 *
	 * @return array{success: bool, export: array|null, body: string, contentType: string, filename: string, message: string}
	 */
	#[Override]
	public function generate(string $boardId, string $scope, string $format, string $actor): array {
		$format = strtolower($format);
		$scope = strtolower($scope);

		$rejection = $this->validateRequest(boardId: $boardId, scope: $scope, format: $format);
		if ($rejection !== null) {
			return $this->failure(message: $rejection);
		}

		$objectService = $this->resolveObjectService();
		if ($objectService === null) {
			return $this->failure(message: $this->translate(text: 'The data is not available right now.'));
		}

		$rows = $this->collectRows(objectService: $objectService, boardId: $boardId, scope: $scope);
		if ($rows === null) {
			return $this->failure(message: $this->translate(text: 'The data for this export could not be collected.'));
		}

		$request = ['boardId' => $boardId, 'scope' => $scope, 'format' => $format, 'actor' => $actor];
		return $this->buildExport(objectService: $objectService, rows: $rows, request: $request);

	}//end generate()

	/**
	 * Render the rows, persist the export record and audit it.
	 *
	 * @param object                                                                $objectService Lazy OpenRegister ObjectService
	 * @param array<int, array<string, mixed>>                                      $rows          Collected rows
	 * @param array{boardId: string, scope: string, format: string, actor: string} $request       The validated request
	 *
	 * @return array{success: bool, export: array|null, body: string, contentType: string, filename: string, message: string}
	 */
	private function buildExport(object $objectService, array $rows, array $request): array {
		['boardId' => $boardId, 'scope' => $scope, 'format' => $format, 'actor' => $actor] = $request;
		$generatedAt = gmdate('Y-m-d\TH:i:s\Z');
		$body = $this->renderer->render(
			format: $format,
			title: 'Decidiq Regulator Export — ' . $scope . ' — board ' . $boardId,
			generatedAt: $generatedAt,
			scope: $scope,
			rows: $rows
		);

		$record = $this->exportRecordFor(request: $request, rows: $rows, generatedAt: $generatedAt, body: $body);
		$filename = $record['filename'];
		$checksum = $record['sha256'];
		$exportRecord = $this->persistExportRecord(objectService: $objectService, exportRecord: $record);
		$this->auditExport(actor: $actor, exportId: (string)($exportRecord['id'] ?? $checksum), record: $record);

		return [
			'success' => true,
			'export' => $exportRecord,
			'body' => $body,
			'contentType' => self::CONTENT_TYPES[$format],
			'filename' => $filename,
			'message' => $this->translate(text: 'Export generated.'),
		];

	}//end buildExport()

	/**
	 * Describe an export for the persisted record and the audit log.
	 *
	 * @param array{boardId: string, scope: string, format: string, actor: string} $request     The validated request
	 * @param array<int, array<string, mixed>>                                      $rows        Collected rows
	 * @param string                                                                $generatedAt UTC timestamp
	 * @param string                                                                $body        Rendered export body
	 *
	 * @return array<string, mixed>
	 */
	private function exportRecordFor(array $request, array $rows, string $generatedAt, string $body): array {
		return [
			'boardIntegration' => $request['boardId'],
			'scope' => $request['scope'],
			'format' => $request['format'],
			'recordCount' => count($rows),
			'sha256' => hash('sha256', $body),
			// The extension is always the format label ('csv' / 'pdf').
			'filename' => sprintf('decidiq-%s-%s-%s.%s', $request['scope'], $request['boardId'], substr($generatedAt, 0, 10), $request['format']),
			'generatedAt' => $generatedAt,
			'generatedBy' => $request['actor'],
		];

	}//end exportRecordFor()

	/**
	 * Resolve OpenRegister's ObjectService, logging and returning null when it is unavailable.
	 *
	 * @return object|null The object service, or null.
	 */
	private function resolveObjectService(): ?object {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: RegulatorExportService unable to resolve ObjectService',
				['exception' => $e->getMessage()]
			);
			return null;
		}

	}//end resolveObjectService()

	/**
	 * Collect the rows for a scope, logging and returning null on failure.
	 *
	 * @param object $objectService OpenRegister ObjectService
	 * @param string $boardId Board UUID
	 * @param string $scope One of self::SCOPES
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null when they could not be read
	 */
	private function collectRows(object $objectService, string $boardId, string $scope): ?array {
		try {
			return $this->collect(objectService: $objectService, boardId: $boardId, scope: $scope);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: RegulatorExportService failed to collect data',
				['scope' => $scope, 'exception' => $e->getMessage()]
			);
			return null;
		}

	}//end collectRows()

	/**
	 * Persist the export record. A persist failure is non-fatal: the unsaved
	 * record is returned and the caller still serves the export body.
	 *
	 * @param object $objectService OpenRegister ObjectService
	 * @param array<string, mixed> $exportRecord Record to persist
	 *
	 * @return array<string, mixed> The saved record, or the input record when it could not be saved
	 */
	private function persistExportRecord(object $objectService, array $exportRecord): array {
		try {
			$saved = $objectService->saveObject(
				object: $exportRecord,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: self::SCHEMA))
			);
			if (is_object($saved) === true && method_exists($saved, 'jsonSerialize') === true) {
				$exportRecord = (array)$saved->jsonSerialize();
			}
		} catch (Throwable $e) {
			// Persist failure is non-fatal — the export body is still returned.
			$this->logger->warning(
				'Decidiq: RegulatorExportService failed to persist export record',
				['exception' => $e->getMessage()]
			);
		}

		return $exportRecord;

	}//end persistExportRecord()

	/**
	 * Append the material-access audit entry for a generated export.
	 *
	 * @param string $actor Acting user UID
	 * @param string $exportId Persisted export id, or the body checksum when not persisted
	 * @param array<string, mixed> $record The export record as built (before persisting)
	 *
	 * @return void
	 */
	private function auditExport(string $actor, string $exportId, array $record): void {
		$this->auditLogService->append(
			actor: $actor,
			action: 'material-access',
			objectUids: [$record['boardIntegration'], $exportId],
			payload: [
				'kind' => 'regulator-export',
				'scope' => $record['scope'],
				'format' => $record['format'],
				'recordCount' => $record['recordCount'],
				'sha256' => $record['sha256'],
			]
		);

	}//end auditExport()

	/**
	 * Validate the generate() request triple.
	 *
	 * @param string $boardId Board UUID
	 * @param string $scope Requested scope (already lower-cased)
	 * @param string $format Requested format (already lower-cased)
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
	 *
	 * @return string|null Rejection message, or null when the request is valid
	 */
	private function validateRequest(string $boardId, string $scope, string $format): ?string {
		if ($boardId === '') {
			return $this->translate(text: 'Choose a board.');
		}

		if (in_array($scope, self::SCOPES, true) === false) {
			return $this->translate(text: 'Unsupported scope: %s', params: [$scope]);
		}

		if (in_array($format, self::FORMATS, true) === false) {
			return $this->translate(text: 'Unsupported format: %s', params: [$format]);
		}

		return null;
	}//end validateRequest()

	/**
	 * Retrieve a previously generated export record and re-emit its body.
	 *
	 * @param string $exportId UUID of the persisted export record
	 * @param string $actor Acting user UID (for the audit log)
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
	 *
	 * @return array{success: bool, body: string, contentType: string, filename: string, export: array|null, message: string}
	 */
	#[Override]
	public function download(string $exportId, string $actor): array {
		if ($exportId === '') {
			return $this->failureDownload(message: $this->translate(text: 'Choose an export.'));
		}

		try {
			$record = $this->loadExport(exportId: $exportId);
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: RegulatorExportService::download failed', ['exception' => $e->getMessage()]);
			return $this->failureDownload(message: $this->translate(text: 'The export could not be loaded.'));
		}

		if ($record === null) {
			return $this->failureDownload(message: $this->translate(text: 'Export not found.'));
		}

		return $this->regenerate(record: $record, actor: $actor);
	}//end download()

	/**
	 * A stored export record, or null when it does not exist.
	 *
	 * @param string $exportId UUID of the export
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadExport(string $exportId): ?array {
		$objectService = $this->resolveObjectService() ?? throw new RuntimeException('OpenRegister ObjectService is unavailable.');
		$entity = $objectService->find(
			id: $exportId,
			options: new ObjectFindOptions(register: 'decidiq', schema: self::SCHEMA)
		);
		if ($entity === null) {
			return null;
		}

		if (method_exists($entity, 'getObject') === true) {
			return (array)$entity->getObject();
		}

		return (array)$entity->jsonSerialize();
	}//end loadExport()

	/**
	 * Re-generate an export's body deterministically from current data: the
	 * persisted record stores metadata + sha for traceability, not the blob.
	 *
	 * @param array<string, mixed> $record The stored export record
	 * @param string               $actor  Nextcloud UID of the downloader
	 *
	 * @return array<string, mixed>
	 */
	private function regenerate(array $record, string $actor): array {
		$result = $this->generateFor(record: $record, actor: $actor);
		if ($result['success'] === false) {
			return $this->failureDownload(message: $result['message']);
		}

		return [
			'success' => true,
			'body' => $result['body'],
			'contentType' => $result['contentType'],
			'filename' => (string)($record['filename'] ?? $result['filename']),
			'export' => $record,
			'message' => $this->translate(text: 'Export ready.'),
		];
	}//end regenerate()

	/**
	 * Generate the export a stored record describes.
	 *
	 * @param array<string, mixed> $record The stored export record
	 * @param string               $actor  Nextcloud UID of the downloader
	 *
	 * @return array<string, mixed>
	 */
	private function generateFor(array $record, string $actor): array {
		return $this->generate(
			boardId: (string)($record['boardIntegration'] ?? ''),
			scope: (string)($record['scope'] ?? ''),
			format: (string)($record['format'] ?? 'pdf'),
			actor: $actor
		);
	}//end generateFor()

	/**
	 * List previously generated regulator exports for a board.
	 *
	 * @param string $boardId UUID of the board
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
	 *
	 * @return array{success: bool, exports: array<int, array<string, mixed>>, count: int}
	 */
	#[Override]
	public function listExports(string $boardId): array {
		if ($boardId === '') {
			return $this->emptyListing();
		}

		try {
			$rows = $this->exportRows(boardId: $boardId);
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: RegulatorExportService::listExports failed', ['exception' => $e->getMessage()]);
			return $this->emptyListing();
		}//end try

		return $this->listingOf(exports: $this->normalize(rows: $rows));

	}//end listExports()

	/**
	 * The listing answered for the exports found.
	 *
	 * @param array<int, mixed> $exports The normalised export rows
	 *
	 * @return array{success: bool, exports: array<int, mixed>, count: int}
	 */
	private function listingOf(array $exports): array {
		return [
			'success' => true,
			'exports' => $exports,
			'count' => count($exports),
		];
	}//end listingOf()

	/**
	 * The listing answered when there is nothing to list or the lookup failed.
	 *
	 * @return array{success: bool, exports: array<int, mixed>, count: int}
	 */
	private function emptyListing(): array {
		return [
			'success' => false,
			'exports' => [],
			'count' => 0,
		];
	}//end emptyListing()

	/**
	 * The stored export records of a board, at most 500.
	 *
	 * @param string $boardId The board integration UUID
	 *
	 * @return mixed The rows as OpenRegister answers them
	 *
	 * @throws RuntimeException When OpenRegister's ObjectService is unavailable
	 */
	private function exportRows(string $boardId): mixed {
		$objectService = $this->resolveObjectService() ?? throw new RuntimeException('OpenRegister ObjectService is unavailable.');
		return $objectService->findAll(
			[
				'register' => 'decidiq',
				'schema' => self::SCHEMA,
				'filters' => ['boardIntegration' => $boardId],
				'limit' => 500,
			]
		);
	}//end exportRows()

	/**
	 * Collect raw rows for a scope.
	 *
	 * @param object $objectService Lazy OpenRegister ObjectService
	 * @param string $boardId Board UUID
	 * @param string $scope One of self::SCOPES
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function collect(object $objectService, string $boardId, string $scope): array {
		if ($scope === 'resolutions' || $scope === 'minutes') {
			$schema = 'minutes';
			if ($scope === 'resolutions') {
				$schema = 'decision';
			}

			return $this->rowsOfMeetings(
				objectService: $objectService,
				schema: $schema,
				meetingIds: $this->boardMeetingIds(objectService: $objectService, boardId: $boardId)
			);
		}

		// Audit-log scope — return all entries (no per-board filter; objectUids
		// contains governance references so the regulator gets a full trail).
		// Retargeted to the unified audit-trail store (ADR-006); the OR built-in
		// AuditTrail integration is finalised in Cycle 2. TODO Cycle 2.
		return $this->normalize(rows: $objectService->findAll(['register' => 'decidiq', 'schema' => 'audit-trail', 'limit' => 5000]));

	}//end collect()

	/**
	 * Ids of every meeting that belongs to the board.
	 *
	 * @param object $objectService Lazy OpenRegister ObjectService
	 * @param string $boardId Board UUID
	 *
	 * @return array<int, string>
	 */
	private function boardMeetingIds(object $objectService, string $boardId): array {
		$meetings = $this->normalize(
			rows: $objectService->findAll(
				[
					'register' => 'decidiq',
					'schema' => 'meeting',
					'filters' => ['boardIntegration' => $boardId],
					'limit' => 5000,
				]
			)
		);
		return array_map('strval', array_column($meetings, 'id'));

	}//end boardMeetingIds()

	/**
	 * Rows of a schema that hang off one of the given meetings.
	 *
	 * @param object             $objectService Lazy OpenRegister ObjectService
	 * @param string             $schema        Schema slug to read
	 * @param array<int, string> $meetingIds    Meeting ids to keep
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rowsOfMeetings(object $objectService, string $schema, array $meetingIds): array {
		$all = $this->normalize(rows: $objectService->findAll(['register' => 'decidiq', 'schema' => $schema, 'limit' => 5000]));
		return array_values(
			array_filter(
				$all,
				static fn (array $row): bool => in_array((string)($row['meetingIntegration'] ?? ''), $meetingIds, true)
			)
		);

	}//end rowsOfMeetings()

	/**
	 * Normalise heterogeneous findAll() output to plain arrays.
	 *
	 * @param mixed $rows Raw findAll() result
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize(mixed $rows): array {
		return (new RowListNormaliser())->rows(rows: $rows);
	}//end normalize()

	/**
	 * Failure shape for generate().
	 *
	 * @param string $message Failure message
	 *
	 * @return array{success: bool, export: array|null, body: string, contentType: string, filename: string, message: string}
	 */
	private function failure(string $message): array {
		return [
			'success' => false,
			'export' => null,
			'body' => '',
			'contentType' => 'text/plain',
			'filename' => '',
			'message' => $message,
		];

	}//end failure()

	/**
	 * Failure shape for download().
	 *
	 * @param string $message Failure message
	 *
	 * @return array{success: bool, body: string, contentType: string, filename: string, export: array|null, message: string}
	 */
	private function failureDownload(string $message): array {
		return [
			'success' => false,
			'body' => '',
			'contentType' => 'text/plain',
			'filename' => '',
			'export' => null,
			'message' => $message,
		];

	}//end failureDownload()
}//end class
