<?php

/**
 * Lets the chair or the secretariat try the PDF conversion of an Office paper again.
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
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-002-a-failed-or-impossible-conversion-is-visible-and-the-original-stays
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\BackgroundJob\ConvertPaperToPdfJob;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\AgendaAuthorizationGuardInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\BackgroundJob\IJobList;
use OCP\IL10N;
use OCP\IRequest;
use Throwable;

/**
 * POST /api/papers/{schema}/{objectId}/{fileId}/convert queues a new
 * conversion of a paper the object already records. Only the chair, the
 * secretary or an administrator of the meeting may ask; the paper must be
 * one of the object's own, so no other file can be converted through it.
 *
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-002-a-failed-or-impossible-conversion-is-visible-and-the-original-stays
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class PaperConversionController extends Controller {
	use TranslatesText;


	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request       The request.
	 * @param ObjectServiceInterface   $objectService The OpenRegister object service.
	 * @param AgendaAuthorizationGuardInterface $guard         Chair, secretary or admin of a meeting.
	 * @param IJobList                 $jobList       The background job list.
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-002-a-failed-or-impossible-conversion-is-visible-and-the-original-stays
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectServiceInterface $objectService,
		private readonly AgendaAuthorizationGuardInterface $guard,
		private readonly IJobList $jobList,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Queue a new conversion of one paper.
	 *
	 * @param string $schema   `agenda-item` or `meeting`.
	 * @param string $objectId The object uuid.
	 * @param int    $fileId   The Office paper's file id.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-002-a-failed-or-impossible-conversion-is-visible-and-the-original-stays
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function convert(string $schema, string $objectId, int $fileId): JSONResponse {
		$denied = $this->refusalFor(schema: $schema);
		if ($denied !== null) {
			return $denied;
		}

		$data = $this->readObject(schema: $schema, objectId: $objectId);
		if ($data instanceof JSONResponse) {
			return $data;
		}

		$denied = $this->guard->requireChairOrAdmin(meetingId: $this->meetingIdOf(schema: $schema, objectId: $objectId, data: $data));
		if ($denied !== null) {
			return $denied;
		}

		if ($this->recordsPaper(data: $data, fileId: $fileId) === false) {
			return new JSONResponse(['message' => $this->translate(text: 'This file is not a paper of this page.')], Http::STATUS_NOT_FOUND);
		}

		$this->jobList->add(ConvertPaperToPdfJob::class, ['fileId' => $fileId, 'objectId' => $objectId, 'schema' => $schema]);
		return new JSONResponse(['queued' => true], Http::STATUS_ACCEPTED);
	}//end convert()

	/**
	 * The answer that refuses the request before the object is read, or null.
	 *
	 * @param string $schema The object's schema slug.
	 *
	 * @return JSONResponse|null
	 */
	private function refusalFor(string $schema): ?JSONResponse {
		$denied = $this->guard->requireUser();
		if ($denied !== null) {
			return $denied;
		}

		if (in_array($schema, ['agenda-item', 'meeting'], true) === false) {
			return new JSONResponse(
				['message' => $this->translate(text: 'Papers are converted for meetings and agenda items only.')],
				Http::STATUS_BAD_REQUEST
			);
		}

		return null;
	}//end refusalFor()

	/**
	 * The meeting the paper's object belongs to.
	 *
	 * @param string               $schema   The object's schema slug.
	 * @param string               $objectId The object's id.
	 * @param array<string, mixed> $data     The object's data.
	 *
	 * @return string
	 */
	private function meetingIdOf(string $schema, string $objectId, array $data): string {
		if ($schema === 'agenda-item') {
			return (string)($data['meeting'] ?? '');
		}

		return $objectId;
	}//end meetingIdOf()

	/**
	 * Read the meeting or agenda item, or the response that refuses it.
	 *
	 * @param string $schema   `agenda-item` or `meeting`.
	 * @param string $objectId The object uuid.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-002-a-failed-or-impossible-conversion-is-visible-and-the-original-stays
	 *
	 * @return array<string, mixed>|JSONResponse
	 */
	private function readObject(string $schema, string $objectId): array|JSONResponse {
		try {
			$object = $this->objectService->find(
				id: $objectId,
				options: new ObjectFindOptions(register: 'decidiq', schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return new JSONResponse(['message' => $this->translate(text: 'The papers of this page could not be read.')], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		if ($object === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Not found.')], Http::STATUS_NOT_FOUND);
		}

		return $object->getObject();
	}//end readObject()

	/**
	 * Whether the object records the paper.
	 *
	 * @param array<string, mixed> $data   The object.
	 * @param int                  $fileId The file id.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-002-a-failed-or-impossible-conversion-is-visible-and-the-original-stays
	 *
	 * @return bool
	 */
	private function recordsPaper(array $data, int $fileId): bool {
		foreach ((array)($data['paperRenditions'] ?? []) as $entry) {
			if (is_array($entry) === true && (int)($entry['sourceFileId'] ?? 0) === $fileId) {
				return true;
			}
		}

		return false;
	}//end recordsPaper()
}//end class
