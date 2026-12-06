<?php

/**
 * Decidiq Sync Conflict Controller
 *
 * A sync with an external meeting system reports a field that changed on
 * both sides, and the secretariat resolves the conflict. Listing and reading
 * conflicts is the OpenRegister object API, behind the schema's read rule, so
 * it has no endpoint here.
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
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Exception\SyncConflictRefusedException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\SyncConflictService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Report and resolve sync conflicts.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
class SyncConflictController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request   The request
	 * @param SyncConflictService $conflicts Records and resolves conflicts
	 * @param IL10N|null          $l10n      Translates the refusals; null keeps the English source
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly SyncConflictService $conflicts,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * A refusal in the reader's language.
	 *
	 * @param string $text The English source.
	 *
	 * @return string The translated text, or the source without a translator.
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);
	}//end translate()

	/**
	 * Report a field changed on both sides since the last sync.
	 *
	 * POST /api/sync-conflicts
	 * Body: { externalIdentifier, field, externalValue, externalChangedBy?, externalChangedAt?, localChangedBy?, localChangedAt? }
	 *
	 * Access control: SyncConflictService::record() admits only admins and the
	 * secretariat (401 anonymous, 403 otherwise).
	 *
	 * @return JSONResponse 201 a new conflict, 200 an updated open one; 400, 401, 403 or 404 with a message
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		try {
			$result = $this->conflicts->record(report: $this->request->getParams());
		} catch (SyncConflictRefusedException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], $e->getStatus());
		}

		$status = Http::STATUS_OK;
		if ($result['created'] === true) {
			$status = Http::STATUS_CREATED;
		}

		return new JSONResponse($result['conflict'], $status);
	}//end create()

	/**
	 * Resolve an open conflict.
	 *
	 * POST /api/sync-conflicts/{id}/resolve
	 * Body: { resolution: local|external|merged, mergedValue?, note? }
	 *
	 * Access control: SyncConflictService::resolve() admits only admins and
	 * the secretariat; the value is written to the object as the caller.
	 *
	 * @param string $id The conflict
	 *
	 * @return JSONResponse 200 the resolved conflict; 400, 401, 403, 404 or 409 with a message
	 *
	 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
	 */
	#[NoAdminRequired]
	public function resolve(string $id): JSONResponse {
		$note = $this->request->getParam('note');
		if (is_string($note) === false) {
			$note = null;
		}

		try {
			$conflict = $this->conflicts->resolve(
				id: $id,
				resolution: (string)$this->request->getParam('resolution', ''),
				mergedValue: $this->request->getParam('mergedValue'),
				note: $note
			);
		} catch (SyncConflictRefusedException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], $e->getStatus());
		}

		return new JSONResponse($conflict);
	}//end resolve()
}//end class
