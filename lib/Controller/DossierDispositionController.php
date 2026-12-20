<?php

/**
 * Decidiq Dossier Disposition Controller
 *
 * Where a closed archival dossier goes (transfer or destruction, by its
 * Selectielijst category), handing it to OpenRegister's list, and reading
 * back what OpenRegister carried out.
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
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-004-transfer-via-openregister-transfer-lists-and-e-depot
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
use OCA\Decidiq\Kernel\Contracts\DestructionCertificateRendererInterface;
use OCA\Decidiq\Kernel\Contracts\DossierCategoryInterface;
use OCA\Decidiq\Kernel\Contracts\DossierDispositionInterface;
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
 * Route a closed dossier to OpenRegister and reflect the outcome.
 *
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-004-transfer-via-openregister-transfer-lists-and-e-depot
 */
class DossierDispositionController extends Controller {
	use GovernanceControllerTrait;

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request      HTTP request
	 * @param DossierDispositionInterface $disposition  The routing rules
	 * @param DestructionCertificateRendererInterface $certificates Renders OpenRegister's certificate
	 * @param DossierCategoryInterface    $categories   Sets a dossier's own Selectielijst category
	 * @param IUserSession       $userSession  User session
	 * @param LoggerInterface    $logger       Logger
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-004-transfer-via-openregister-transfer-lists-and-e-depot
	 */
	public function __construct(
		IRequest $request,
		private readonly DossierDispositionInterface $disposition,
		private readonly DestructionCertificateRendererInterface $certificates,
		private readonly DossierCategoryInterface $categories,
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
	 * Where the dossier goes and whether OpenRegister can take it there now.
	 * The service refuses anyone but an archivist or an administrator.
	 *
	 * @param string $id The dossier
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-004-transfer-via-openregister-transfer-lists-and-e-depot
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function show(string $id): JSONResponse {
		return $this->respond(action: fn (): array => $this->disposition->describe(dossierId: $id), created: false);
	}//end show()

	/**
	 * Hand the closed dossier to OpenRegister's transfer or destruction list.
	 * The service refuses anyone but an archivist or an administrator.
	 *
	 * @param string $id The dossier
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-004-transfer-via-openregister-transfer-lists-and-e-depot
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function propose(string $id): JSONResponse {
		return $this->respond(action: fn (): array => $this->disposition->propose(dossierId: $id), created: true);
	}//end propose()

	/**
	 * Read what OpenRegister did with the dossier's list.
	 * The service refuses anyone but an archivist or an administrator.
	 *
	 * @param string $id The dossier
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-005-destruction-via-openregister-destruction-lists
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function outcome(string $id): JSONResponse {
		return $this->respond(action: fn (): array => $this->disposition->reflectOutcome(dossierId: $id), created: false);
	}//end outcome()

	/**
	 * Render OpenRegister's destruction certificate for the dossier and file it.
	 * The service refuses anyone but an archivist or an administrator.
	 *
	 * @param string $id The dossier
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-006-vernietigingsverklaring-rendering
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function certificate(string $id): JSONResponse {
		return $this->respond(action: fn (): array => $this->certificates->render(dossierId: $id), created: true);
	}//end certificate()

	/**
	 * Set the dossier's own Selectielijst category (body: `category`). A
	 * category equal to the schema's clears the dossier's own one.
	 *
	 * The service refuses anyone but an archivist or an administrator.
	 *
	 * @param string $id The dossier
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function category(string $id): JSONResponse {
		$category = $this->request->getParam('category');
		if (is_string($category) === false) {
			$category = '';
		}

		return $this->respond(action: fn (): array => $this->categories->set(dossierId: $id, category: trim($category)), created: false);
	}//end category()

	/**
	 * Run an action and map its outcome: 401 signed out, 403 no authority,
	 * 404 unknown, 409 a conflict with state, 422 not possible, 500 failure.
	 *
	 * @param callable(): array<string, mixed> $action  The action
	 * @param bool                             $created Whether success is a 201
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-004-transfer-via-openregister-transfer-lists-and-e-depot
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
	 * The success status: 201 for a created dossier, else 200.
	 *
	 * @param bool $created Whether the action created a dossier.
	 *
	 * @return int The HTTP status.
	 */
	private function successStatus(bool $created): int {
		if ($created === true) {
			return Http::STATUS_CREATED;
		}

		return Http::STATUS_OK;
	}//end successStatus()

	/**
	 * The answer to a failed action: 403, 404, the refusal, or a logged 500.
	 *
	 * @param Throwable $error What the action threw.
	 *
	 * @return JSONResponse The error answer.
	 */
	private function failure(Throwable $error): JSONResponse {
		if ($error instanceof AccessDeniedException) {
			return new JSONResponse(['message' => $error->getMessage()], Http::STATUS_FORBIDDEN);
		}

		if ($error instanceof MissingObjectException) {
			return new JSONResponse(['message' => $error->getMessage()], Http::STATUS_NOT_FOUND);
		}

		if ($error instanceof DossierRefusedException) {
			return $this->refusal(refused: $error);
		}

		$this->logger->error('Decidiq: dossier disposition failed', ['exception' => $error]);
		$message = $this->translate(text: 'The dossier could not be handed to OpenRegister.');
		return new JSONResponse(['message' => $message], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failure()

	/**
	 * A refused disposition: 409 on a conflict, else 422, with the reason and the gaps.
	 *
	 * @param DossierRefusedException $refused The refusal.
	 *
	 * @return JSONResponse The refusal answer.
	 */
	private function refusal(DossierRefusedException $refused): JSONResponse {
		$status = Http::STATUS_UNPROCESSABLE_ENTITY;
		if ($refused->isConflict() === true) {
			$status = Http::STATUS_CONFLICT;
		}

		return new JSONResponse(['message' => $refused->getMessage(), 'reason' => $refused->getReason(), 'refused' => $refused->getGaps()], $status);
	}//end refusal()
}//end class
