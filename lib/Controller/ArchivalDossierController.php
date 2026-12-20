<?php

/**
 * Decidiq Archival Dossier Controller
 *
 * The three dossier actions OpenRegister cannot serve: form a meeting's
 * dossier, gather its records again, and close it. Reading a dossier goes
 * through OpenRegister's object API; transfer and destruction through
 * OpenRegister's archival routes.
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
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Exception\DossierRefusedException;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\ArchivalDossierServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Form, gather and close an archival dossier.
 *
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly
 */
class ArchivalDossierController extends Controller {
	use GovernanceControllerTrait;

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request     HTTP request
	 * @param ArchivalDossierServiceInterface $dossiers    The dossier rules
	 * @param IUserSession           $userSession User session
	 * @param LoggerInterface        $logger      Logger
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly
	 */
	public function __construct(
		IRequest $request,
		private readonly ArchivalDossierServiceInterface $dossiers,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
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
	 * Form the meeting's dossier, or answer the one it has. The service
	 * refuses anyone but the meeting's chair, secretary or an administrator.
	 *
	 * @param string $meetingId The meeting
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function form(string $meetingId): JSONResponse {
		return $this->respond(action: fn (): array => $this->dossiers->formForMeeting(meetingId: $meetingId), created: true);
	}//end form()

	/**
	 * Gather a forming dossier's records again. Authority is checked per
	 * dossier, on its meeting, by the service.
	 *
	 * @param string $id The dossier
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function assemble(string $id): JSONResponse {
		return $this->respond(action: fn (): array => $this->dossiers->assemble(dossierId: $id), created: false);
	}//end assemble()

	/**
	 * Close a dossier. Body: {"overrideReason": "..."} when it has gaps.
	 * Authority is checked per dossier, on its meeting, by the service.
	 *
	 * @param string      $id             The dossier
	 * @param string|null $overrideReason Why it closes despite its gaps
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function close(string $id, ?string $overrideReason = null): JSONResponse {
		return $this->respond(action: fn (): array => $this->dossiers->close(dossierId: $id, overrideReason: $overrideReason), created: false);
	}//end close()

	/**
	 * Run a dossier action and map its outcome to a response: 401 signed
	 * out, 403 no authority, 404 unknown, 409 frozen, 422 gaps, 500 failure.
	 *
	 * @param callable(): array<string, mixed> $action  The action
	 * @param bool                             $created Whether success is a 201
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly
	 *
	 * @return JSONResponse
	 */
	private function respond(callable $action, bool $created): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		try {
			return new JSONResponse(['dossier' => $action()], $this->successStatus(created: $created));
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}
	}//end respond()

	/**
	 * The status of a successful action: 201 for a new dossier, 200 otherwise.
	 *
	 * @param bool $created Whether the action created the dossier
	 *
	 * @return int
	 */
	private function successStatus(bool $created): int {
		if ($created === true) {
			return Http::STATUS_CREATED;
		}

		return Http::STATUS_OK;
	}//end successStatus()

	/**
	 * The answer to an action that threw: 403, 404 and a refusal keep their
	 * meaning, anything else is logged and answers 500.
	 *
	 * @param Throwable $error What the action threw
	 *
	 * @return JSONResponse
	 */
	private function failure(Throwable $error): JSONResponse {
		if ($error instanceof AccessDeniedException) {
			return new JSONResponse(['message' => $this->translate(text: $error->getMessage())], Http::STATUS_FORBIDDEN);
		}

		if ($error instanceof MissingObjectException) {
			return new JSONResponse(['message' => $this->translate(text: $error->getMessage())], Http::STATUS_NOT_FOUND);
		}

		if ($error instanceof DossierRefusedException) {
			return $this->refused(refusal: $error);
		}

		$this->logger->error('Decidiq: archival dossier action failed', ['exception' => $error]);
		return new JSONResponse(['message' => $this->translate(text: 'The dossier could not be saved.')], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failure()

	/**
	 * A refused action: 409 for a frozen dossier, 422 for any other refusal,
	 * with its reason and gaps.
	 *
	 * @param DossierRefusedException $refusal The refusal
	 *
	 * @return JSONResponse
	 */
	private function refused(DossierRefusedException $refusal): JSONResponse {
		$status = Http::STATUS_UNPROCESSABLE_ENTITY;
		if ($refusal->getReason() === DossierRefusedException::FROZEN) {
			$status = Http::STATUS_CONFLICT;
		}

		return new JSONResponse(['message' => $refusal->getMessage(), 'reason' => $refusal->getReason(), 'gaps' => $refusal->getGaps()], $status);
	}//end refused()
}//end class
