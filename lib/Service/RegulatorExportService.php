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
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Regulator-facing export of resolutions and minutes.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
 *
 * @psalm-api Built by Nextcloud's container for a routes.php controller, which psalm cannot see.
 */
class RegulatorExportService implements RegulatorExportServiceInterface {

	/**
	 * Allowed export formats.
	 *
	 * @var string[]
	 */
	public const FORMATS = ['pdf', 'csv'];

	/**
	 * The schema a board-scoped export reads; a scope not listed here is the audit log.
	 *
	 * @var array<string, string>
	 */
	private const SCOPE_SCHEMAS = ['resolutions' => 'decision', 'minutes' => 'minutes'];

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
	public function generate(string $boardId, string $scope, string $format, string $actor): array {
		$format = strtolower($format);
		$scope = strtolower($scope);

		$rejection = $this->validateRequest(boardId: $boardId, scope: $scope, format: $format);
		if ($rejection !== null) {
			return $this->failure(message: $rejection);
		}

		$objectService = $this->objectService();
		if ($objectService === null) {
			return $this->failure(message: $this->translate(text: 'The data is not available right now.'));
		}

		$rows = $this->collectRows(objectService: $objectService, boardId: $boardId, scope: $scope);
		if ($rows === null) {
			return $this->failure(message: $this->translate(text: 'The data for this export could not be collected.'));
		}

		[$body, $record] = $this->render(request: ['boardId' => $boardId, 'scope' => $scope, 'format' => $format], rows: $rows);
		$record['generatedBy'] = $actor;

		$exportRecord = $this->persistExportRecord(objectService: $objectService, exportRecord: $record);
		$this->auditExport(actor: $actor, exportId: (string)($exportRecord['id'] ?? $record['sha256']), record: $record);

		return [
			'success' => true,
			'export' => $exportRecord,
			'body' => $body,
			'contentType' => self::CONTENT_TYPES[$format],
			'filename' => $record['filename'],
			'message' => $this->translate(text: 'Export generated.'),
		];

	}//end generate()

	/**
	 * Resolve OpenRegister's ObjectService, logging and returning null when it
	 * is not available.
	 *
	 * @return object|null
	 */
	private function objectService(): ?object {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->error(
				'Decidiq: RegulatorExportService unable to resolve ObjectService',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end objectService()

	/**
	 * Render the export body and describe it as an export record (without
	 * the actor, which the caller adds).
	 *
	 * @param array{boardId: string, scope: string, format: string} $request The validated request.
	 * @param array<int, array<string, mixed>>                       $rows    The collected rows.
	 *
	 * @return array{0: string, 1: array<string, mixed>}
	 */
	private function render(array $request, array $rows): array {
		$request['generatedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$body = $this->renderer->render(
			format: $request['format'],
			title: 'Decidiq Regulator Export — ' . $request['scope'] . ' — board ' . $request['boardId'],
			generatedAt: $request['generatedAt'],
			scope: $request['scope'],
			rows: $rows
		);

		return [$body, self::exportRecord(export: $request + ['recordCount' => count($rows), 'sha256' => hash('sha256', $body)])];
	}//end render()

	/**
	 * Describe a rendered export as an export record (without the actor).
	 *
	 * @param array{boardId: string, scope: string, format: string, generatedAt: string, recordCount: int, sha256: string} $export The export.
	 *
	 * @return array<string, mixed>
	 */
	private static function exportRecord(array $export): array {
		// The extension is always the format label ('csv' / 'pdf').
		return [
			'boardIntegration' => $export['boardId'],
			'scope' => $export['scope'],
			'format' => $export['format'],
			'recordCount' => $export['recordCount'],
			'sha256' => $export['sha256'],
			'filename' => sprintf('decidiq-%s-%s-%s.%s', $export['scope'], $export['boardId'], substr($export['generatedAt'], 0, 10), $export['format']),
			'generatedAt' => $export['generatedAt'],
		];
	}//end exportRecord()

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
		} catch (\Throwable $e) {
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
		} catch (\Throwable $e) {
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
	public function download(string $exportId, string $actor): array {
		if ($exportId === '') {
			return $this->failureDownload(message: $this->translate(text: 'Choose an export.'));
		}

		[$record, $refusal] = $this->loadExport(exportId: $exportId);
		if ($record === null) {
			return $this->failureDownload(message: (string)$refusal);
		}

		$boardId = (string)($record['boardIntegration'] ?? '');
		$scope = (string)($record['scope'] ?? '');
		$format = (string)($record['format'] ?? 'pdf');

		// Re-generate the body deterministically from current data — the persisted
		// record stores metadata + sha for traceability, not the binary blob.
		$result = $this->generate(boardId: $boardId, scope: $scope, format: $format, actor: $actor);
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

	}//end download()

	/**
	 * Read a stored export record.
	 *
	 * @param string $exportId The export's id.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string|null} The record, or null and the reader's message.
	 */
	private function loadExport(string $exportId): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$entity = $objectService->find(id: $exportId, options: new ObjectFindOptions(register: 'decidiq', schema: self::SCHEMA));
			if ($entity === null) {
				return [null, $this->translate(text: 'Export not found.')];
			}

			return [self::recordOf(entity: $entity), null];
		} catch (\Throwable $e) {
			$this->logger->error('Decidiq: RegulatorExportService::download failed', ['exception' => $e->getMessage()]);
			return [null, $this->translate(text: 'The export could not be loaded.')];
		}//end try
	}//end loadExport()

	/**
	 * The stored fields of an export entity.
	 *
	 * @param object $entity The entity OpenRegister returned.
	 *
	 * @return array<string, mixed>
	 */
	private static function recordOf(object $entity): array {
		$record = (array)$entity->jsonSerialize();
		if (method_exists($entity, 'getObject') === true) {
			$record = (array)$entity->getObject();
		}

		return $record;
	}//end recordOf()

	/**
	 * List previously generated regulator exports for a board.
	 *
	 * @param string $boardId UUID of the board
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
	 *
	 * @return array{success: bool, exports: array<int, array<string, mixed>>, count: int}
	 */
	public function listExports(string $boardId): array {
		$rows = null;
		if ($boardId !== '') {
			$rows = $this->exportRowsOf(boardId: $boardId);
		}

		if ($rows === null) {
			return ['success' => false, 'exports' => [], 'count' => 0];
		}

		$out = $this->normalize(rows: $rows);
		return [
			'success' => true,
			'exports' => $out,
			'count' => count($out),
		];

	}//end listExports()

	/**
	 * The stored export rows of a board, or null when OpenRegister cannot be read.
	 *
	 * @param string $boardId Board UUID
	 *
	 * @return mixed|null The findAll() result.
	 */
	private function exportRowsOf(string $boardId): mixed {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			return $objectService->findAll(
				[
					'register' => 'decidiq',
					'schema' => self::SCHEMA,
					'filters' => ['boardIntegration' => $boardId],
					'limit' => 500,
				]
			);
		} catch (\Throwable $e) {
			$this->logger->error('Decidiq: RegulatorExportService::listExports failed', ['exception' => $e->getMessage()]);
			return null;
		}//end try
	}//end exportRowsOf()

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
		$schema = (self::SCOPE_SCHEMAS[$scope] ?? null);
		if ($schema === null) {
			// Audit-log scope — return all entries (no per-board filter; objectUids
			// contains governance references so the regulator gets a full trail).
			// Retargeted to the unified audit-trail store (ADR-006); the OR built-in
			// AuditTrail integration is finalised in Cycle 2. TODO Cycle 2.
			return $this->rowsOf(objectService: $objectService, query: ['schema' => 'audit-trail']);
		}

		$meetings   = $this->rowsOf(objectService: $objectService, query: ['schema' => 'meeting', 'filters' => ['boardIntegration' => $boardId]]);
		$meetingIds = array_map('strval', array_column($meetings, 'id'));

		return array_values(
			array_filter(
				$this->rowsOf(objectService: $objectService, query: ['schema' => $schema]),
				static fn (array $row): bool => in_array((string)($row['meetingIntegration'] ?? ''), $meetingIds, true)
			)
		);
	}//end collect()

	/**
	 * Every decidiq row of one schema (up to 5000), optionally filtered, as plain arrays.
	 *
	 * @param object                                              $objectService Lazy OpenRegister ObjectService
	 * @param array{schema: string, filters?: array<string, mixed>} $query         The schema and its filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rowsOf(object $objectService, array $query): array {
		return $this->normalize(rows: $objectService->findAll((['register' => 'decidiq'] + $query + ['limit' => 5000])));
	}//end rowsOf()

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
