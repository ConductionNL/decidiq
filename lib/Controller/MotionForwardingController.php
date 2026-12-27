<?php

/**
 * Decidiq Motion Forwarding Controller
 *
 * Forwards a motion to another governance body and reads the motion page's
 * forwarding panel (motion-forwarding-controls).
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
 * @spec openspec/specs/motion-forwarding-controls/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\MotionServiceInterface;
use OCA\Decidiq\Service\MotionForwardingPermission;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * POST /api/motions/{id}/forward and GET /api/motions/{id}/forwarding.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md
 */
class MotionForwardingController extends Controller {
	use HttpStatuses;

	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request       The request.
	 * @param MotionServiceInterface     $motionService Forwards motions and reads their lineage.
	 * @param IUserSession               $userSession   The signed-in user.
	 * @param MotionForwardingPermission $permission    Whether the user may forward.
	 * @param IL10N                      $l10n          Translates the refusals.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly MotionServiceInterface $motionService,
		private readonly IUserSession $userSession,
		private readonly MotionForwardingPermission $permission,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * A relayed refusal in the reader's language.
	 *
	 * @param string $text The English source the service threw.
	 *
	 * @return string The translated text; a sentence without a catalogue entry stays as it is.
	 */
	private function translate(string $text): string {
		return $this->l10n->t($text);

	}//end translate()

	/**
	 * Forward a motion to a target governance body.
	 *
	 * POST /api/motions/{id}/forward
	 * Body: { "targetBodyId": "...", "justification": "..." }
	 *
	 * @param string $id The motion UUID
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
	 *
	 * @return JSONResponse 201 with the forwarded motion; 400, 401 or 403 otherwise
	 */
	#[NoAdminRequired]
	public function forward(string $id): JSONResponse {
		$uid = ($this->userSession->getUser()?->getUID() ?? '');
		if ($uid === '') {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		if ($this->permission->mayForward(motionId: $id, uid: $uid) === false) {
			return new JSONResponse(['message' => 'Access denied'], self::STATUS_FORBIDDEN);
		}

		$params        = $this->request->getParams();
		$targetBodyId  = (string)($params['targetBodyId'] ?? '');
		$justification = (string)($params['justification'] ?? '');
		if ($targetBodyId === '' || $justification === '') {
			return new JSONResponse(['message' => 'targetBodyId, justification, and authentication required'], self::STATUS_BAD_REQUEST);
		}

		try {
			$forwardedMotion = $this->motionService->forwardMotion(
				motionId: $id,
				targetBodyId: $targetBodyId,
				actorId: $uid,
				justification: $justification,
			);
			return new JSONResponse($forwardedMotion, self::STATUS_CREATED);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], self::STATUS_BAD_REQUEST);
		}

	}//end forward()

	/**
	 * The motion page's forwarding panel: may the caller forward this motion,
	 * where did it go, where did it come from, and which bodies can it go to.
	 *
	 * GET /api/motions/{id}/forwarding
	 *
	 * @param string $id The motion UUID
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
	 *
	 * @return JSONResponse 200 with canForward, forwardedTo, forwardedFrom and targets; 401 or 404 otherwise
	 */
	#[NoAdminRequired]
	public function forwarding(string $id): JSONResponse {
		$uid = ($this->userSession->getUser()?->getUID() ?? '');
		if ($uid === '') {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		try {
			$overview = $this->motionService->forwardingOverview(motionId: $id);
		} catch (RuntimeException) {
			return new JSONResponse(['message' => $this->l10n->t('Motion not found.')], self::STATUS_NOT_FOUND);
		}

		$canForward = $this->permission->mayForward(motionId: $id, uid: $uid);

		return new JSONResponse(
			[
				'canForward'    => $canForward,
				'forwardedTo'   => ($overview['forwardedTo'] ?? []),
				'forwardedFrom' => ($overview['forwardedFrom'] ?? null),
				'targets'       => self::targetsFor(canForward: $canForward, overview: $overview),
			]
		);

	}//end forwarding()

	/**
	 * The bodies the caller may forward to: none for a caller who may not forward.
	 *
	 * @param bool                 $canForward Whether the caller may forward.
	 * @param array<string, mixed> $overview   The lineage answer.
	 *
	 * @return array<mixed> The targets.
	 */
	private static function targetsFor(bool $canForward, array $overview): array {
		if ($canForward === false) {
			return [];
		}

		return (array)($overview['targets'] ?? []);

	}//end targetsFor()
}//end class
