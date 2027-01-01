<?php

/**
 * Decidiq Live Agenda Item Controller
 *
 * The chair's or secretary's edit and removal of one agenda item of their
 * meeting, whoever created it.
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
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\AgendaAuthorizationGuardInterface;
use OCA\Decidiq\Service\AgendaProposalDecision;
use OCA\Decidiq\Service\LiveAgendaItemEditor;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * POST /api/agendas/{meetingId}/items, and PATCH and DELETE /api/agendas/{meetingId}/items/{itemId}.
 *
 * Each route passes AgendaAuthorizationGuard for the meeting before it reads
 * or writes anything: an ordinary member gets 403 and nothing is stored.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
 */
class LiveAgendaItemController extends Controller {
	use TranslatesText;

	private const STATUS_CREATED = 201;

	private const STATUS_BAD_REQUEST = 400;

	private const STATUS_INTERNAL_SERVER_ERROR = 500;

	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request The request
	 * @param LiveAgendaItemEditor              $editor    Writes the item after the guard
	 * @param AgendaProposalDecision            $proposals Accepts or rejects a proposal after the guard
	 * @param AgendaAuthorizationGuardInterface $guard     Checks the chair or secretary of the meeting
	 * @param LoggerInterface                   $logger    Logger
	 * @param IL10N|null                        $l10n      Translations
	 */
	public function __construct(
		IRequest $request,
		private readonly LiveAgendaItemEditor $editor,
		private readonly AgendaProposalDecision $proposals,
		private readonly AgendaAuthorizationGuardInterface $guard,
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Add an item to the agenda of the meeting in session.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @return JSONResponse 201 with the stored item, 400, 401, 403 or 500.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
	 */
	#[NoAdminRequired]
	public function create(string $meetingId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$stored = $this->editor->add(meetingId: $meetingId, item: $this->request->getParams());
			return new JSONResponse(['success' => true, 'item' => $stored], self::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			return $this->failed(action: 'add', meetingId: $meetingId, e: $e);
		}
	}//end create()

	/**
	 * Change an agenda item of the meeting.
	 *
	 * @param string $meetingId UUID of the Meeting
	 * @param string $itemId    UUID of the agenda item
	 *
	 * @return JSONResponse 200 with the stored changes, 400, 401, 403 or 500.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
	 */
	#[NoAdminRequired]
	public function update(string $meetingId, string $itemId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$stored = $this->editor->update(meetingId: $meetingId, itemId: $itemId, changes: $this->request->getParams());
			return new JSONResponse(['success' => true, 'item' => $stored]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			return $this->failed(action: 'update', meetingId: $meetingId, e: $e);
		}
	}//end update()

	/**
	 * Remove an agenda item of the meeting and renumber the rest.
	 *
	 * @param string $meetingId UUID of the Meeting
	 * @param string $itemId    UUID of the agenda item
	 *
	 * @return JSONResponse 200, 400, 401, 403 or 500.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
	 */
	#[NoAdminRequired]
	public function destroy(string $meetingId, string $itemId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$this->editor->remove(meetingId: $meetingId, itemId: $itemId);
			return new JSONResponse(['success' => true]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			return $this->failed(action: 'remove', meetingId: $meetingId, e: $e);
		}
	}//end destroy()

	/**
	 * Accept or reject a proposed agenda item of the meeting.
	 *
	 * Reads `decision` ('accept' or 'reject') and, for a rejection, `reason`.
	 *
	 * @param string $meetingId UUID of the Meeting
	 * @param string $itemId    UUID of the proposed agenda item
	 *
	 * @return JSONResponse 200 with the written status, 400, 401, 403 or 500.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
	 */
	#[NoAdminRequired]
	public function proposal(string $meetingId, string $itemId): JSONResponse {
		$denied = $this->denyUnlessChairOrAdmin(meetingId: $meetingId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$written = $this->proposals->decide(
				meetingId: $meetingId,
				itemId: $itemId,
				decision: (string)$this->request->getParam('decision', ''),
				reason: (string)$this->request->getParam('reason', '')
			);
			return new JSONResponse(['success' => true, 'item' => $written]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			return $this->failed(action: 'proposal', meetingId: $meetingId, e: $e);
		}
	}//end proposal()

	/**
	 * Authenticate the caller and authorise them as chair, secretary or admin of the meeting.
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @return JSONResponse|null Null when authorised, else the 401 or 403.
	 */
	private function denyUnlessChairOrAdmin(string $meetingId): ?JSONResponse {
		$denied = $this->guard->requireUser();
		if ($denied !== null) {
			return $denied;
		}

		return $this->guard->requireChairOrAdmin(meetingId: $meetingId);
	}//end denyUnlessChairOrAdmin()

	/**
	 * Log an unexpected failure and answer 500 without its details.
	 *
	 * @param string    $action    What failed
	 * @param string    $meetingId UUID of the Meeting
	 * @param Throwable $e         The failure
	 *
	 * @return JSONResponse The 500.
	 */
	private function failed(string $action, string $meetingId, Throwable $e): JSONResponse {
		$this->logger->error(
			'Live agenda item {action} failed for meeting {meetingId}: {error}',
			['action' => $action, 'meetingId' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
		);

		return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], self::STATUS_INTERNAL_SERVER_ERROR);
	}//end failed()
}//end class
