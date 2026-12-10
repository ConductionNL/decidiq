<?php

/**
 * Decidiq StepDownScheduleController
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
 * @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Exception\ExportBundleException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\StepDown\StepDownScheduleExport;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Export a governance body's step-down schedule as a dated PDF.
 *
 * @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */
class StepDownScheduleController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest               $request       The request.
	 * @param StepDownScheduleExport $exports       The export.
	 * @param ObjectServiceInterface $objectService Reads the body as the caller (OpenRegister RBAC).
	 * @param IL10N                  $l10n          The reader's language.
	 *
	 * @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 */
	public function __construct(
		IRequest $request,
		private readonly StepDownScheduleExport $exports,
		private readonly ObjectServiceInterface $objectService,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The PDF of a body's step-down schedule for one window.
	 *
	 * GET /api/governance-bodies/{bodyId}/step-down-schedule/export
	 * ?window=&publicationDate=&depublicationDate=
	 *
	 * Any signed-in user may call it. The body is read here as the caller
	 * through OpenRegister's RBAC (design D4): a body the caller cannot read
	 * answers 404, so the answer is no existence oracle. The export reads
	 * every line as the caller too.
	 *
	 * @param string $bodyId The governance body id.
	 *
	 * @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 *
	 * @return Response
	 */
	#[NoAdminRequired]
	public function export(string $bodyId): Response {
		$body = $this->objectService->find(id: $bodyId, options: new ObjectFindOptions(register: 'decidiq', schema: 'governance-body'));
		if ($body === null) {
			return new JSONResponse(['message' => $this->l10n->t('Governance body not found.')], Http::STATUS_NOT_FOUND);
		}

		$depublication = $this->request->getParam('depublicationDate');
		if ($depublication !== null) {
			$depublication = (string) $depublication;
		}

		try {
			$result = $this->exports->export(
				bodyId: $bodyId,
				window: (string) $this->request->getParam('window', ''),
				publicationDate: (string) $this->request->getParam('publicationDate', ''),
				depublicationDate: $depublication,
			);
		} catch (ExportBundleException $e) {
			return new JSONResponse(['message' => $e->getMessage()], $e->getStatus());
		}

		$response = new DataDisplayResponse($result['pdf'], Http::STATUS_OK, ['Content-Type' => 'application/pdf']);
		$response->addHeader('Content-Disposition', 'attachment; filename="' . $result['name'] . '"');
		return $response;
	}//end export()
}//end class
