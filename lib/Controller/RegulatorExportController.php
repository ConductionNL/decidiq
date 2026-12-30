<?php

/**
 * Decidiq Regulator Export Controller
 *
 * Phase 6 — admin/secretary-gated REST surface for generating and re-emitting
 * regulator exports (PDF skeleton or CSV). Each generated export is mirrored
 * to the hash-chained audit log inside the service.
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\RegulatorExportServiceInterface;
use OCA\Decidiq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * REST controller for regulator exports.
 *
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class RegulatorExportController extends Controller {
	use RequiresOrAdmin;
	use GovernanceControllerTrait;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request
	 * @param RegulatorExportServiceInterface $exportService Export service
	 * @param IUserSession $userSession User session
	 * @param IGroupManager $groupManager Group manager
	 */
	public function __construct(
		IRequest $request,
		private readonly RegulatorExportServiceInterface $exportService,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Generate a regulator export and stream the body as an attachment.
	 *
	 * Body params:
	 * - boardId (string, required)
	 * - scope (string: resolutions|minutes|audit-log, required)
	 * - format (string: pdf|csv, default pdf)
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
	 *
	 * @return Response
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function generate(): Response {
		$deny = $this->requireAdmin();
		if ($deny !== null) {
			return $deny;
		}

		$boardId = (string)$this->request->getParam('boardId', '');
		if ($boardId === '') {
			return self::unprocessable(message: "Missing required parameter 'boardId'.");
		}

		$scope  = (string)$this->request->getParam('scope', 'resolutions');
		$format = (string)$this->request->getParam('format', 'pdf');
		$result = $this->exportService->generate($boardId, $scope, $format, $this->actingUid());
		if ($result['success'] === false) {
			return self::unprocessable(message: $result['message']);
		}

		return self::attachment(result: $result);
	}//end generate()

	/**
	 * The signed-in user's id, or `system` without a session.
	 *
	 * @return string The uid.
	 */
	private function actingUid(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'system';
		}

		return $user->getUID();
	}//end actingUid()

	/**
	 * A 422 answer with one message.
	 *
	 * @param string $message Why the export was refused.
	 *
	 * @return JSONResponse The answer.
	 */
	private static function unprocessable(string $message): JSONResponse {
		return new JSONResponse(['message' => $message], Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end unprocessable()

	/**
	 * The generated export as a download, with its digest header.
	 *
	 * @param array<string, mixed> $result The export service's successful result.
	 *
	 * @return DataDisplayResponse The download.
	 */
	private static function attachment(array $result): DataDisplayResponse {
		$response = new DataDisplayResponse($result['body'], Http::STATUS_OK, ['Content-Type' => $result['contentType']]);
		$response->addHeader('Content-Disposition', 'attachment; filename="' . $result['filename'] . '"');
		// FROZEN at the pre-rename spelling across the decidesk -> decidiq app-id
		// rename. This is a response WIRE HEADER: supervisory-body clients read the
		// export digest by this exact name, and a header they do not recognise is
		// not an error to them — it simply reads as absent, so the integrity check
		// they were given silently stops being performed.
		$response->addHeader('X-Decidesk-Export-Sha256', (string)($result['export']['sha256'] ?? ''));
		return $response;
	}//end attachment()

	/**
	 * Re-emit a persisted export by id (idempotent regeneration).
	 *
	 * @param string $id UUID of the persisted export record
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
	 *
	 * @return Response
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function download(string $id): Response {
		$deny = $this->requireAdmin();
		if ($deny !== null) {
			return $deny;
		}

		$user = $this->userSession->getUser();
		$uid = 'system';
		if ($user !== null) {
			$uid = $user->getUID();
		}

		$result = $this->exportService->download($id, $uid);
		if ($result['success'] === false) {
			$message = $result['message'];
			$status = Http::STATUS_UNPROCESSABLE_ENTITY;
			if (stripos($message, 'not found') !== false) {
				$status = Http::STATUS_NOT_FOUND;
			}

			return new JSONResponse(['message' => $message], $status);
		}

		$response = new DataDisplayResponse(
			$result['body'],
			Http::STATUS_OK,
			['Content-Type' => $result['contentType']]
		);
		$response->addHeader('Content-Disposition', 'attachment; filename="' . $result['filename'] . '"');
		return $response;
	}//end download()

	/**
	 * List previously generated exports for a board.
	 *
	 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
	 *
	 * @return JSONResponse
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function index(): JSONResponse {
		$deny = $this->requireAdmin();
		if ($deny !== null) {
			return $deny;
		}

		$boardId = (string)$this->request->getParam('boardId', '');
		if ($boardId === '') {
			return new JSONResponse(
				['message' => "Missing required parameter 'boardId'."],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		$result = $this->exportService->listExports($boardId);
		return new JSONResponse(
			[
				'results' => $result['exports'],
				'total' => $result['count'],
			]
		);

	}//end index()

	// Admin guard requireAdmin() comes from the shared RequiresOrAdmin trait
	// (consume-or-rbac-authorization, REQ-RBAC-004).
}//end class
