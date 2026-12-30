<?php

/**
 * Decidiq Projection Controller
 *
 * Public API for projection display without authentication.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\VotingServiceInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Public projection controller (no authentication required).
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-2
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class ProjectionController extends Controller {
	use TranslatesText;

	/**
	 * Constructor for ProjectionController.
	 *
	 * @param IRequest $request The request object
	 * @param VotingServiceInterface $votingService The voting service
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-2
	 */
	public function __construct(
		IRequest $request,
		private readonly VotingServiceInterface $votingService,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Render the fullscreen projector page for a VotingRound.
	 *
	 * The page holds no data of its own: it polls {@see publicState()} every
	 * three seconds, so it carries no vote, name or title in its markup.
	 *
	 * @param string $id The voting round UUID
	 *
	 * @return TemplateResponse The blank-layout projector page
	 *
	 * @spec openspec/specs/live-voting-projection/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function page(string $id): TemplateResponse {
		return new TemplateResponse(
			appName: AppIdentity::APP_ID,
			templateName: 'projection',
			params: ['id' => $id],
			renderAs: TemplateResponse::RENDER_AS_BLANK,
		);
	}//end page()

	/**
	 * Get public-state for a VotingRound for projection display.
	 *
	 * Returns aggregate vote counts and preselected option, with no individual vote
	 * values or participant identities. Accessible without authentication.
	 *
	 * The voting round's state is explicitly public, so the id is not a
	 * credential and no brute-force counter applies. A ceiling still does: this
	 * is polled by a live results view, which is precisely the shape that turns
	 * into an accidental load generator when a tab is left open.
	 *
	 * @param string $id The voting round UUID
	 *
	 * @return JSONResponse The public-state array or error
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-2
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function publicState(string $id): JSONResponse {
		$state = $this->votingService->getPublicState(votingRoundId: $id);

		if ($state === null) {
			return new JSONResponse(['message' => $this->translate(text: 'Voting round not found.')], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($state);
	}//end publicState()
}//end class
