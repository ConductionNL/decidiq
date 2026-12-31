<?php

/**
 * Decidiq Agenda Item Submission Controller
 *
 * A member adds an item to an upcoming meeting, or withdraws their own, until
 * the meeting opens.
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
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use DateTimeImmutable;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\AgendaItemSubmissions;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * POST and DELETE on a meeting's agenda items for the members of its body.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
class AgendaItemSubmissionController extends Controller {
	use TranslatesText;

	/**
	 * Construct the controller.
	 *
	 * @param IRequest               $request     The request.
	 * @param AgendaItemSubmissions  $submissions Adds and withdraws members' items.
	 * @param IUserSession           $userSession The signed-in user.
	 * @param LoggerInterface        $logger      Logs unexpected failures.
	 * @param IL10N|null             $l10n        Translates the messages; null keeps the English source.
	 */
	public function __construct(
		IRequest $request,
		private readonly AgendaItemSubmissions $submissions,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Add an item to the meeting: `POST /api/agendas/{meetingId}/items`, body `{title, description?, itemType?}`.
	 *
	 * @param string $meetingId UUID of the meeting.
	 *
	 * @return JSONResponse 201 with the item, 400, 401, 403 or 404 with a message.
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	#[NoAdminRequired]
	public function create(string $meetingId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$result = $this->submissions->add(
				meetingId: $meetingId,
				userId: $user->getUID(),
				input: $this->request->getParams(),
				today: new DateTimeImmutable('today')
			);
		} catch (Throwable $e) {
			return $this->failure(e: $e, meetingId: $meetingId);
		}

		return new JSONResponse($result['body'], $result['status']);
	}//end create()

	/**
	 * Withdraw the caller's own item: `DELETE /api/agendas/{meetingId}/items/{itemId}`.
	 *
	 * @param string $meetingId UUID of the meeting.
	 * @param string $itemId    UUID of the item.
	 *
	 * @return JSONResponse 200, or 401, 403 or 404 with a message.
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	#[NoAdminRequired]
	public function destroy(string $meetingId, string $itemId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$result = $this->submissions->withdraw(
				meetingId: $meetingId,
				itemId: $itemId,
				userId: $user->getUID(),
				today: new DateTimeImmutable('today')
			);
		} catch (Throwable $e) {
			return $this->failure(e: $e, meetingId: $meetingId);
		}

		return new JSONResponse($result['body'], $result['status']);
	}//end destroy()

	/**
	 * Log an unexpected failure and answer 500 without its details.
	 *
	 * @param Throwable $e         The failure.
	 * @param string    $meetingId The meeting.
	 *
	 * @return JSONResponse
	 */
	private function failure(Throwable $e, string $meetingId): JSONResponse {
		$this->logger->error(
			'Agenda item submission failed for meeting {meetingId}: {error}',
			['meetingId' => $meetingId, 'error' => $e->getMessage(), 'exception' => $e]
		);

		return new JSONResponse(['message' => $this->translate(text: 'An internal error occurred.')], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failure()
}//end class
