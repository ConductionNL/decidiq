<?php

/**
 * Decidiq Projection Publish Controller
 *
 * The chair's action that shows an open voting round on the public projector page.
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
 * @spec openspec/specs/live-voting-projection/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\VotingRoundGuardInterface;
use OCA\Decidiq\Service\VotingRoundProjection;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Shows a voting round on the public projector page, for the chair or secretary.
 *
 * @spec openspec/specs/live-voting-projection/spec.md
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class ProjectionPublishController extends Controller {

	/**
	 * Constructor for ProjectionPublishController.
	 *
	 * @param IRequest $request The request object
	 * @param VotingRoundGuardInterface $guard Per-meeting authorisation guard
	 * @param VotingRoundProjection $projection The projection that owns the visibility rules
	 *
	 * @return void
	 *
	 * @spec openspec/specs/live-voting-projection/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly VotingRoundGuardInterface $guard,
		private readonly VotingRoundProjection $projection,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Show a voting round on the public projector page.
	 *
	 * POST /api/voting-rounds/{id}/projection
	 *
	 * @param string $id The voting round UUID
	 *
	 * @return JSONResponse The flag, the guard's refusal, or 404 for a secret or unknown round
	 *
	 * @spec openspec/specs/live-voting-projection/spec.md
	 */
	#[NoAdminRequired]
	public function publish(string $id): JSONResponse {
		$meetingId = $this->guard->resolveMeetingIdFromVotingRound(votingRoundId: $id);
		$guard     = $this->guard->requireChairOrSecretary(meetingId: $meetingId);
		if ($guard !== null) {
			return $guard;
		}

		if ($this->projection->publishForProjection(votingRoundId: $id) === false) {
			return new JSONResponse(['message' => 'This voting round cannot be shown on the projector.'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['projectionPublished' => true]);
	}//end publish()
}//end class
