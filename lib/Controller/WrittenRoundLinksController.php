<?php

/**
 * The opener's list of a written round's answer links (REQ-WRS-008).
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
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\WrittenRoundLinkList;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Serves the per-member answer links of a written round to its opener and its body's signatories.
 */
class WrittenRoundLinksController extends Controller {
	use TranslatesText;
	use GovernanceControllerTrait;

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request     The request.
	 * @param WrittenRoundLinkList $links       Lists the links for the opener or a signatory.
	 * @param IUserSession         $userSession The signed-in user.
	 * @param IL10N|null           $l10n        Translates the refusals.
	 */
	public function __construct(
		IRequest $request,
		private readonly WrittenRoundLinkList $links,
		private readonly IUserSession $userSession,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Every member's in-app and portal link with their answer state.
	 *
	 * @param string $id The voting round id.
	 *
	 * @return JSONResponse 200 with the list, 401 signed out, 403 neither the opener nor a signatory of the body, 404 no written round.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
	 */
	#[NoAdminRequired]
	public function index(string $id): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		try {
			$list = $this->links->forSignatory(roundId: $id, userId: (string)$this->userSession->getUser()?->getUID());
		} catch (AccessDeniedException) {
			return new JSONResponse(['message' => $this->translate(text: 'You cannot see this voting round.')], Http::STATUS_FORBIDDEN);
		}

		if ($list === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Written voting round not found')], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($list);
	}//end index()
}//end class
