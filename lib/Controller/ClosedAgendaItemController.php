<?php

/**
 * Decidiq Closed Agenda Item Controller
 *
 * Where a meeting's closed agenda items sit, for readers who may not read them.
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
 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-005-a-non-public-item-stays-out-of-the-pack-and-the-public-site
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\ClosedAgendaItemNumbers;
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
 * Lists the order numbers of the closed items the caller cannot read.
 *
 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-005-a-non-public-item-stays-out-of-the-pack-and-the-public-site
 */
class ClosedAgendaItemController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                $request     HTTP request
	 * @param IUserSession            $userSession Who is asking
	 * @param ClosedAgendaItemNumbers $closedItems The hidden closed items
	 * @param LoggerInterface         $logger      Where a failed read is logged
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-005-a-non-public-item-stays-out-of-the-pack-and-the-public-site
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ClosedAgendaItemNumbers $closedItems,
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
	 * The closed items of a meeting the caller cannot read, number only.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-005-a-non-public-item-stays-out-of-the-pack-and-the-public-site
	 *
	 * @return JSONResponse 200 with `closedItems`, 401, 404 or 500.
	 */
	#[NoAdminRequired]
	public function index(string $meetingId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			// A 404, not a 403: who may not read the meeting must not learn it exists.
			if ($this->closedItems->authorizeMeetingRead(meetingId: $meetingId) === false) {
				return new JSONResponse(['message' => $this->translate(text: 'Meeting not found.')], Http::STATUS_NOT_FOUND);
			}

			return new JSONResponse(['closedItems' => $this->closedItems->forMeeting(meetingId: $meetingId)]);
		} catch (DoesNotExistException $e) {
			// An unknown OpenRegister object: ApiContractMiddleware answers 404.
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: closed agenda items could not be read', ['exception' => $e]);
			return new JSONResponse(['message' => $this->translate(text: 'The closed agenda items could not be read.')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end index()
}//end class
