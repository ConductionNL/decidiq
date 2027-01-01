<?php

/**
 * The signed-in member's own answer state on a decision's open written round.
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
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\WrittenRoundOwnAnswer;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Serves the decision page's next-step card the member's own answer and the deadline.
 *
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
 */
class WrittenRoundOwnAnswerController extends Controller {
	use GovernanceControllerTrait;

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request     The request.
	 * @param WrittenRoundOwnAnswer $ownAnswer   Reads the member's answer state.
	 * @param IUserSession          $userSession The signed-in user.
	 */
	public function __construct(
		IRequest $request,
		private readonly WrittenRoundOwnAnswer $ownAnswer,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The signed-in user's answer state on the decision's open written round.
	 *
	 * Only the caller's own answer is read, so any signed-in user may ask; a
	 * decision without an open round answers `open: false`.
	 *
	 * @param string $id The decision id.
	 *
	 * @return JSONResponse 200 with the state, 401 signed out.
	 *
	 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
	 */
	#[NoAdminRequired]
	public function show(string $id): JSONResponse {
		$auth = $this->requireUserOr401(session: $this->userSession);
		if ($auth !== null) {
			return $auth;
		}

		return new JSONResponse($this->ownAnswer->stateFor(decisionId: $id, userId: (string)$this->userSession->getUser()?->getUID()));
	}//end show()
}//end class
