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

use Exception;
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
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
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
		$uid     = $this->callerId();
		$refusal = ($this->accessRefusal(motionId: $id, uid: $uid) ?? $this->missingFields());
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse($this->forwardAs(motionId: $id, uid: $uid), self::STATUS_CREATED);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->l10n->t($e->getMessage())], self::STATUS_BAD_REQUEST);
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
		$uid = $this->callerId();
		if ($uid === '') {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		try {
			$overview = $this->motionService->forwardingOverview(motionId: $id);
		} catch (Exception) {
			// A refused read throws something other than RuntimeException; it must look like a missing motion.
			return new JSONResponse(['message' => $this->l10n->t('Motion not found.')], self::STATUS_NOT_FOUND);
		}

		return new JSONResponse(self::panel(canForward: $this->permission->mayForward(motionId: $id, uid: $uid), overview: $overview));

	}//end forwarding()

	/**
	 * The signed-in user's id, or '' for nobody.
	 *
	 * @return string The id.
	 */
	private function callerId(): string {
		return ($this->userSession->getUser()?->getUID() ?? '');

	}//end callerId()

	/**
	 * 401 for nobody, 403 for a user whose role may not forward the motion; null otherwise.
	 *
	 * @param string $motionId The motion's id.
	 * @param string $uid      The caller, or ''.
	 *
	 * @return JSONResponse|null The refusal.
	 */
	private function accessRefusal(string $motionId, string $uid): ?JSONResponse {
		if ($uid === '') {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		if ($this->permission->mayForward(motionId: $motionId, uid: $uid) === false) {
			return new JSONResponse(['message' => 'Access denied'], self::STATUS_FORBIDDEN);
		}

		return null;

	}//end accessRefusal()

	/**
	 * 400 when the request names no target body or no reason; null otherwise.
	 *
	 * @return JSONResponse|null The refusal.
	 */
	private function missingFields(): ?JSONResponse {
		if ($this->param(name: 'targetBodyId') === '' || $this->param(name: 'justification') === '') {
			return new JSONResponse(['message' => 'targetBodyId, justification, and authentication required'], self::STATUS_BAD_REQUEST);
		}

		return null;

	}//end missingFields()

	/**
	 * Forward the motion as the caller, to the body and with the reason the request names.
	 *
	 * @param string $motionId The motion's id.
	 * @param string $uid      The caller.
	 *
	 * @return array<string, mixed> The forwarded motion.
	 *
	 * @throws RuntimeException When the service refuses the forward.
	 */
	private function forwardAs(string $motionId, string $uid): array {
		return $this->motionService->forwardMotion(
			motionId: $motionId,
			targetBodyId: $this->param(name: 'targetBodyId'),
			actorId: $uid,
			justification: $this->param(name: 'justification'),
		);

	}//end forwardAs()

	/**
	 * A request parameter as a string; '' when absent.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string The value.
	 */
	private function param(string $name): string {
		return (string)($this->request->getParams()[$name] ?? '');

	}//end param()

	/**
	 * The panel answer; the targets only for a caller who may forward.
	 *
	 * @param bool                 $canForward Whether the caller may forward.
	 * @param array<string, mixed> $overview   The lineage answer.
	 *
	 * @return array<string, mixed> The panel.
	 */
	private static function panel(bool $canForward, array $overview): array {
		$targets = [];
		if ($canForward === true) {
			$targets = (array)($overview['targets'] ?? []);
		}

		return [
			'canForward'    => $canForward,
			'forwardedTo'   => ($overview['forwardedTo'] ?? []),
			'forwardedFrom' => ($overview['forwardedFrom'] ?? null),
			'targets'       => $targets,
		];

	}//end panel()
}//end class
