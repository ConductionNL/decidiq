<?php

/**
 * Decidiq Agenda Export Controller
 *
 * Downloads the agenda of a meeting as CSV.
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
 * @spec openspec/specs/agenda-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\AgendaAuthorizationGuardInterface;
use OCA\Decidiq\Service\AgendaCsvExport;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * GET /api/agendas/{meetingId}/export gives the agenda as a CSV download.
 *
 * @spec openspec/specs/agenda-publication/spec.md
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class AgendaExportController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request The request
	 * @param AgendaCsvExport                   $export  Renders the agenda as CSV
	 * @param AgendaAuthorizationGuardInterface $guard   Authorises the chair, secretary and admin
	 */
	public function __construct(
		IRequest $request,
		private readonly AgendaCsvExport $export,
		private readonly AgendaAuthorizationGuardInterface $guard,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Download the agenda of a meeting as CSV.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @NoAdminRequired
	 *
	 * @return DataDisplayResponse|JSONResponse The CSV, or the refusal
	 *
	 * @spec openspec/specs/agenda-publication/spec.md
	 */
	#[NoAdminRequired]
	public function csv(string $meetingId): DataDisplayResponse|JSONResponse {
		$denied = $this->denial(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		$response = new DataDisplayResponse($this->export->export(meetingId: $meetingId), 200, ['Content-Type' => 'text/csv; charset=utf-8']);
		$response->addHeader('Content-Disposition', 'attachment; filename="agenda-' . $meetingId . '.csv"');
		return $response;
	}//end csv()

	/**
	 * The refusal for a caller who may not export this agenda, or null.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @return JSONResponse|null
	 */
	private function denial(string $meetingId): ?JSONResponse {
		return ($this->guard->requireUser() ?? $this->guard->requireChairOrAdmin(meetingId: $meetingId));
	}//end denial()
}//end class
