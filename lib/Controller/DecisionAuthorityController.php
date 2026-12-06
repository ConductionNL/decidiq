<?php

/**
 * Decidiq decision authority endpoint.
 *
 * Tells the decisions leaf whether the person who drafted a decision may take
 * it under the delegatie- en mandaatregister, so a host page can say so beside
 * the decision.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-the-decisions-leaf-says-whether-the-drafter-may-take-the-decision
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\DecisionAuthorityInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Reads a decision's authority answer.
 *
 * AUTH POSTURE. Signed-in users only. The decision is read through
 * ObjectService with RBAC and multitenancy at their defaults inside
 * DecisionAuthority, before the register is asked: a decision the caller may
 * not read answers 404, the same as a missing one. The answer discloses only
 * whether the drafter holds the authority and, when they do, the covering
 * allocation's subject and restrictions, which the register publishes.
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-the-decisions-leaf-says-whether-the-drafter-may-take-the-decision
 */
class DecisionAuthorityController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request     HTTP request
	 * @param IUserSession      $userSession Nextcloud user session
	 * @param DecisionAuthorityInterface $authority   Answers the authority question
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly DecisionAuthorityInterface $authority,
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
	 * Whether a decision's drafter may take it.
	 *
	 * GET /api/decisions/{decisionId}/authority
	 *
	 * Returns 200 with { authorised, reason, actor, act, subject, restrictions },
	 * 401 when signed out, 404 when the decision is missing or unreadable.
	 *
	 * @param string $decisionId UUID of the decision
	 *
	 * @no-admin-idor-exempt the decision is read through OpenRegister as the caller
	 *   (DecisionContextResolver::loadDecision, find() with RBAC and multitenancy on),
	 *   so one the caller cannot read answers 404; the covering allocation is read
	 *   only after that, from the mandate register the decision itself names.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-the-decisions-leaf-says-whether-the-drafter-may-take-the-decision
	 */
	#[NoAdminRequired]
	public function show(string $decisionId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		$answer = $this->authority->forDecision(decisionId: $decisionId);
		if ($answer === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Decision not found.')], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($answer);
	}//end show()
}//end class
