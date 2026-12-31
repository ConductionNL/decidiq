<?php

/**
 * On-demand accessibility scan of one paper.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Service\DocumentAccessibilityScanService;
use OCA\Decidiq\Service\PaperFolderOwner;
use OCA\Decidiq\Support\OpenRegisterFiles;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * POST /api/accessibility/scan scans one paper of a meeting or agenda item now
 * and answers with its report. The caller must be able to read the source
 * object under OpenRegister's own RBAC, and the file must be one of that
 * object's papers, so no other file can be scanned through it. CRUD on the
 * reports stays on the OpenRegister object API.
 *
 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class AccessibilityController extends Controller {
	use TranslatesText;
	use HttpStatuses;

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request        The request.
	 * @param IUserSession                     $userSession    The session.
	 * @param ObjectServiceInterface           $objectService  The OpenRegister object service.
	 * @param ListenerSchemaResolverInterface  $schemaResolver Reads an object's schema slug.
	 * @param OpenRegisterFiles                $files          OpenRegister's files, to list the object's papers.
	 * @param DocumentAccessibilityScanService $scanner        The scanner.
	 * @param LoggerInterface                  $logger         The logger.
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ObjectServiceInterface $objectService,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly OpenRegisterFiles $files,
		private readonly DocumentAccessibilityScanService $scanner,
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Scan one paper now.
	 *
	 * Body: `{sourceObject, fileId}`. 200 with the stored report; 413 with the
	 * report (saved as `not-scanned`) when the file is over the size cap.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-001-heuristic-accessibility-scan-of-uploaded-pdf-documents
	 */
	#[NoAdminRequired]
	public function scan(): JSONResponse {
		$sourceObject = (string)$this->request->getParam('sourceObject', '');
		$fileId       = (int)$this->request->getParam('fileId', 0);
		$refusal      = $this->refusalOf(sourceObject: $sourceObject, fileId: $fileId);
		if ($refusal !== null) {
			return $refusal;
		}

		$source = $this->readableSource(objectId: $sourceObject);
		if ($source === null) {
			return new JSONResponse(['message' => $this->translate(text: 'You may not scan the papers of this object.')], self::STATUS_FORBIDDEN);
		}

		if ($this->holdsPaper(objectId: $sourceObject, fileId: $fileId) === false) {
			return new JSONResponse(['message' => $this->translate(text: 'This file is not a paper of this object.')], self::STATUS_NOT_FOUND);
		}

		return $this->scanPaper(sourceObject: $sourceObject, fileId: $fileId, source: $source);
	}//end scan()

	/**
	 * The answer that refuses a scan request, or null when the request may go on.
	 *
	 * @param string $sourceObject The object whose paper is scanned.
	 * @param int    $fileId       The paper's file id.
	 *
	 * @return JSONResponse|null
	 */
	private function refusalOf(string $sourceObject, int $fileId): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Authentication required.'], self::STATUS_UNAUTHORIZED);
		}

		if ($sourceObject === '' || $fileId <= 0) {
			return new JSONResponse(['message' => 'sourceObject and fileId are required.'], self::STATUS_BAD_REQUEST);
		}

		return null;
	}//end refusalOf()

	/**
	 * Scan the paper and answer with the report.
	 *
	 * @param string               $sourceObject The object whose paper is scanned.
	 * @param int                  $fileId       The paper's file id.
	 * @param array<string, mixed> $source       The readable source object, with its `schema`.
	 *
	 * @return JSONResponse
	 */
	private function scanPaper(string $sourceObject, int $fileId, array $source): JSONResponse {
		try {
			$report = $this->scanner->scanFile(
				fileId: $fileId,
				sourceObject: $sourceObject,
				sourceSchema: $source['schema'],
				governanceBody: $this->bodyOf(source: $source)
			);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: an on-demand accessibility scan broke off', ['fileId' => $fileId, 'error' => $e->getMessage()]);
			return new JSONResponse(['message' => $this->translate(text: 'The paper could not be scanned.')], self::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($report, $this->statusOf(report: $report));
	}//end scanPaper()

	/**
	 * The meeting or agenda item the caller may read, with its schema, or null.
	 *
	 * Read under OpenRegister's RBAC for the caller; a refusal, a missing object
	 * and any other schema all answer null, so existence is not revealed.
	 *
	 * @param string $objectId The object uuid.
	 *
	 * @return array{schema: string, object: array<string, mixed>}|null
	 */
	private function readableSource(string $objectId): ?array {
		try {
			$found = $this->objectService->find(id: $objectId, options: new ObjectFindOptions(register: 'decidiq'), _rbac: true, _multitenancy: true);
		} catch (Throwable) {
			return null;
		}

		if ($found === null) {
			return null;
		}

		$object = $found->getObject();
		$schema = $this->schemaResolver->schemaSlug(entity: $found, row: $object);
		if (in_array($schema, PaperFolderOwner::SCHEMAS, true) === false) {
			return null;
		}

		return ['schema' => $schema, 'object' => $object];
	}//end readableSource()

	/**
	 * Whether the file is one of the object's papers.
	 *
	 * @param string $objectId The object uuid.
	 * @param int    $fileId   The file id.
	 *
	 * @return bool
	 */
	private function holdsPaper(string $objectId, int $fileId): bool {
		foreach ($this->paperNodes(objectId: $objectId) as $node) {
			if (is_object($node) === true && method_exists($node, 'getId') === true && (int)$node->getId() === $fileId) {
				return true;
			}
		}

		return false;
	}//end holdsPaper()

	/**
	 * The file nodes attached to the object, none when the files app is missing or fails.
	 *
	 * @param string $objectId The object whose papers are listed.
	 *
	 * @return array<int|string, mixed>
	 */
	private function paperNodes(string $objectId): array {
		if ($this->files->installed() === false) {
			return [];
		}

		try {
			return (array)$this->files->fileService()->getFiles($objectId);
		} catch (Throwable) {
			return [];
		}
	}//end paperNodes()

	/**
	 * The governance body of the source's meeting, or null.
	 *
	 * @param array{schema: string, object: array<string, mixed>} $source The source.
	 *
	 * @return string|null
	 */
	private function bodyOf(array $source): ?string {
		$meeting = $source['object'];
		if ($source['schema'] === 'agenda-item') {
			$meeting = $this->meeting(meetingId: (string)($source['object']['meeting'] ?? ''));
		}

		$body = (string)($meeting['governanceBody'] ?? '');
		if ($body === '') {
			return null;
		}

		return $body;
	}//end bodyOf()

	/**
	 * An agenda item's meeting, or [] when it cannot be read.
	 *
	 * @param string $meetingId The meeting uuid.
	 *
	 * @return array<string, mixed>
	 */
	private function meeting(string $meetingId): array {
		if ($meetingId === '') {
			return [];
		}

		try {
			$found = $this->objectService->find(
				id: $meetingId,
				options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return [];
		}

		if ($found === null) {
			return [];
		}

		return $found->getObject();
	}//end meeting()

	/**
	 * 413 for a report that names the file too large to scan, 200 otherwise.
	 *
	 * @param array<string, mixed> $report The stored report.
	 *
	 * @return int
	 */
	private function statusOf(array $report): int {
		foreach ((array)($report['findings'] ?? []) as $finding) {
			if (is_array($finding) === true && ($finding['code'] ?? '') === 'too-large') {
				return self::STATUS_REQUEST_ENTITY_TOO_LARGE;
			}
		}

		return self::STATUS_OK;
	}//end statusOf()
}//end class
