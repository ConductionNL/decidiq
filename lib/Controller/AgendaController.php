<?php

/**
 * Decidiq Agenda Controller
 *
 * Thin REST controller exposing agenda lifecycle operations.
 * Delegates all business logic to AgendaService and all authorization to
 * AgendaAuthorizationGuard.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use InvalidArgumentException;
use OCA\Decidiq\Exception\AccessibilityGateException;
use OCA\Decidiq\Exception\NotFoundException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\AgendaAuthorizationGuardInterface;
use OCA\Decidiq\Kernel\Contracts\AgendaServiceInterface;
use OCA\Decidiq\Kernel\Contracts\CurrentAgendaItemServiceInterface;
use OCA\Decidiq\Service\AccessibilityConsent;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * REST controller for agenda lifecycle operations.
 *
 * Routes:
 *   POST /api/agendas/{meetingId}/publish      → publishAgenda
 *   PUT  /api/agenda-items/{id}/bob-phase      → advanceBobPhase
 *   POST /api/agendas/{meetingId}/hamerstukken → processHamerstukken
 *   PUT  /api/agendas/{meetingId}/reorder      → reorderItems
 *   PUT  /api/agendas/{meetingId}/items/{itemId}/formality → setFormality
 *
 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
 */
class AgendaController extends Controller {
	/**
	 * Constructor for AgendaController.
	 *
	 * @param IRequest $request The HTTP request
	 * @param AgendaServiceInterface $agendaService The agenda service
	 * @param CurrentAgendaItemServiceInterface $currentItems The live meeting's current item
	 * @param AgendaAuthorizationGuardInterface $guard Authentication + chair/secretary authorization
	 * @param LoggerInterface $logger PSR-3 logger
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	public function __construct(
		IRequest $request,
		private readonly AgendaServiceInterface $agendaService,
		private readonly CurrentAgendaItemServiceInterface $currentItems,
		private readonly AgendaAuthorizationGuardInterface $guard,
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
	 * Authenticate the caller and authorise them as chair/secretary/admin on a meeting.
	 *
	 * @param string $meetingId UUID of the meeting to check
	 *
	 * @return JSONResponse|null Null if authorised, 401/403 JSONResponse if not.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	private function denyUnlessChairOrAdmin(string $meetingId): ?JSONResponse {
		$denied = $this->guard->requireUser();
		if ($denied !== null) {
			return $denied;
		}

		return $this->guard->requireChairOrAdmin(meetingId: $meetingId);
	}//end denyUnlessChairOrAdmin()

	/**
	 * Publish the agenda for a meeting.
	 *
	 * Validates items exist, records the agenda version and notifies participants; the Meeting lifecycle is left alone.
	 * A publication the document accessibility gate holds back answers 409 with the documents concerned;
	 * `accessibilityAcknowledged` and `accessibilityOverride.reason` in the body let it through.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-003-publication-gate-on-failing-documents-with-recorded-override
	 */
	#[NoAdminRequired]
	public function publish(string $meetingId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			// An emergency convocation below the regular notice period records its
			// deviation (urgent-decision-procedure, meeting-management delta).
			$reason = null;
			if (filter_var($this->request->getParam('shortenedNotice', false), FILTER_VALIDATE_BOOLEAN) === true) {
				$reason = (string)$this->request->getParam('noticeDeviationReason', '');
			}

			$this->agendaService->publishAgenda($meetingId, $reason, accessibility: $this->accessibilityConsent());
			return new JSONResponse(['success' => true]);
		} catch (AccessibilityGateException $e) {
			return new JSONResponse($e->payload(), Http::STATUS_CONFLICT);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error(
				'publishAgenda failed for meeting {id}: {error}',
				['id' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
			);
			return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

	}//end publish()

	/**
	 * What the publisher said to the accessibility gate.
	 *
	 * @return array{acknowledged: bool, overrideReason: string|null}
	 *
	 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-003-publication-gate-on-failing-documents-with-recorded-override
	 */
	private function accessibilityConsent(): array {
		return (new AccessibilityConsent())->fromRequest(request: $this->request);
	}//end accessibilityConsent()

	/**
	 * Advance the BOB phase of a single agenda item.
	 *
	 * @param string $id UUID of the AgendaItem
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	#[NoAdminRequired]
	public function advanceBobPhase(string $id): JSONResponse {
		$denied = $this->guard->requireUser();
		if ($denied !== null) {
			return $denied;
		}

		try {
			$denied = $this->guard->requireChairOrAdminForAgendaItem(agendaItemId: $id);
			if ($denied !== null) {
				return $denied;
			}

			$this->agendaService->advanceBobPhase($id);
			return new JSONResponse(['success' => true]);
		} catch (NotFoundException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], Http::STATUS_NOT_FOUND);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error(
				'advanceBobPhase failed for item {id}: {error}',
				['id' => $id, 'error' => $e->getMessage(), 'exception' => $e]
			);
			return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

	}//end advanceBobPhase()

	/**
	 * Process all hamerstukken (consent items) for a meeting.
	 *
	 * Every formality not yet adopted records "adopted without debate" and the
	 * time; answers how many were adopted.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	#[NoAdminRequired]
	public function processHamerstukken(string $meetingId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$adopted = $this->agendaService->processHamerstukken($meetingId);
			return new JSONResponse(['success' => true, 'adopted' => $adopted]);
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error(
				'processHamerstukken failed for meeting {meetingId}: {error}',
				['meetingId' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
			);
			return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

	}//end processHamerstukken()

	/**
	 * Open a published agenda for revision.
	 *
	 * Marks the agenda as under revision and tells the participants, allowing
	 * further edits before the next publish; the Meeting lifecycle is left
	 * alone. Requires chair or secretary role.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	#[NoAdminRequired]
	public function revise(string $meetingId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$this->agendaService->reviseAgenda($meetingId);
			return new JSONResponse(['success' => true]);
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error(
				'reviseAgenda failed for meeting {meetingId}: {error}',
				['meetingId' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
			);
			return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

	}//end revise()

	/**
	 * Reorder agenda items for a meeting.
	 *
	 * Accepts body: { "ids": ["uuid1", "uuid2", ...] }
	 * Assigns sequential orderNumber values 1..n.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-agenda-management/tasks.md#task-1.2
	 */
	#[NoAdminRequired]
	public function reorder(string $meetingId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		$body = $this->request->getParams();
		$ids = $body['ids'] ?? [];

		if (empty($ids) === true || is_array($ids) === false) {
			return new JSONResponse(['message' => 'ids array is required'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$this->agendaService->reorderItems($meetingId, $ids);
			return new JSONResponse(['success' => true]);
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error(
				'reorderItems failed for meeting {meetingId}: {error}',
				['meetingId' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
			);
			return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

	}//end reorder()

	/**
	 * Mark an agenda item as a formality (hamerstuk), or take the mark off.
	 *
	 * PUT /api/agendas/{meetingId}/items/{itemId}/formality, body
	 * `{ "isFormality": true|false }`. Chair, secretary or admin only.
	 *
	 * @param string $meetingId UUID of the Meeting
	 * @param string $itemId UUID of the agenda item
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-afh-001-formalities-are-marked-and-adopted-together
	 */
	#[NoAdminRequired]
	public function formality(string $meetingId, string $itemId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		$isFormality = filter_var($this->request->getParam('isFormality'), FILTER_VALIDATE_BOOLEAN);

		try {
			$this->agendaService->setFormality(meetingId: $meetingId, itemId: $itemId, isFormality: $isFormality);
			return new JSONResponse(['success' => true, 'isFormality' => $isFormality]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error(
				'setFormality failed for meeting {meetingId}: {error}',
				['meetingId' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
			);
			return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end formality()

	/**
	 * Make an agenda item the current one on the live meeting.
	 *
	 * PUT /api/agendas/{meetingId}/current-item, body `{ "agendaItem": uuid }`.
	 * Chair, secretary or admin only.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-001-everyone-follows-the-current-item
	 */
	#[NoAdminRequired]
	public function currentItem(string $meetingId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		$itemId = (string)($this->request->getParam('agendaItem') ?? '');

		try {
			$this->currentItems->setCurrentItem(meetingId: $meetingId, itemId: $itemId);
			return new JSONResponse(['success' => true, 'currentAgendaItem' => $itemId]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error(
				'setCurrentItem failed for meeting {meetingId}: {error}',
				['meetingId' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
			);
			return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end currentItem()
}//end class
