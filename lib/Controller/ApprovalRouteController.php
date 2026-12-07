<?php

/**
 * Decidiq approval-route controller.
 *
 * The HTTP surface over {@see \OCA\Decidiq\Service\ApprovalRouteService}:
 * instantiate a route against a subject, and record an action on it.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/approval-routes/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteCommandServiceInterface;
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteConclusionAnnouncerInterface;
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteServiceInterface;
use OCA\Decidiq\Kernel\Contracts\SubjectClearanceServiceInterface;
use OCA\Decidiq\Service\ApprovalPrincipal;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Instantiate and advance approval routes.
 *
 * @spec openspec/specs/approval-routes/spec.md
 */
class ApprovalRouteController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ApprovalRouteServiceInterface $service The route engine.
	 * @param ApprovalRouteConclusionAnnouncerInterface $announcer The one door a conclusion leaves by.
	 * @param SubjectClearanceServiceInterface $clearanceService Answers whether a subject is cleared.
	 * @param IUserSession $userSession The session.
	 * @param IGroupManager $groupManager Group manager, used only to answer
	 *        whether the caller may declare that a step's silence approves
	 *        (REQ-AR-015).
	 * @param LoggerInterface $logger Logger.
	 * @param ApprovalRouteFlowStarter|null $flows Starts every route, template or ad-hoc, on any subject,
	 *        as an OpenRegister flow run; null keeps every send on the old engine.
	 * @param ApprovalRouteCommandServiceInterface|null $runActions Records an action on a subject whose route
	 *        runs as a flow by completing its step task; null records on the old engine only.
	 */
	public function __construct(
		IRequest $request,
		private readonly ApprovalRouteServiceInterface $service,
		private readonly ApprovalRouteConclusionAnnouncerInterface $announcer,
		private readonly SubjectClearanceServiceInterface $clearanceService,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
		private readonly ?ApprovalRouteFlowStarter $flows = null,
		private readonly ?ApprovalRouteCommandServiceInterface $runActions = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Instantiate a route against a subject.
	 *
	 * @return JSONResponse The created stages, or an error.
	 *
	 * @spec openspec/specs/approval-routes/spec.md
	 */
	#[NoAdminRequired]
	public function instantiate(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$route = $this->request->getParam('route');
		$subject = (string)$this->request->getParam('subject', '');
		$subjectSchema = (string)$this->request->getParam('subjectSchema', '');
		if (is_array($route) === false || $subject === '' || $subjectSchema === '') {
			return new JSONResponse(
				['message' => 'route, subject and subjectSchema are required'],
				Http::STATUS_BAD_REQUEST
			);
		}

		try {
			// AUTHORISATION, before any write. Being signed in is not permission
			// to start a sign-off route on someone else's object; this asks
			// whether the caller can reach the subject at all, and OpenRegister's
			// RBAC answers as the acting user.
			$this->service->assertSubjectAccessible(
				subject: $subject,
				subjectSchema: $subjectSchema,
				subjectRegister: (string)$this->request->getParam('subjectRegister', '')
			);

			// Held or instantiated, depending on the route's origin. See
			// stagesFor() for why an adhoc route writes no template row.
			// A template route on a decision runs as a flow; the nominees and who
			// named them come from the request and the session, never from the
			// route body (REQ-DWP-009). Every send runs as a flow (sendsAsFlow()).
			if ($this->sendsAsFlow() === true) {
				$started = $this->flows->send(
					route: $route,
					request: [
						'subject'         => $subject,
						'subjectSchema'   => $subjectSchema,
						'subjectRegister' => (string)$this->request->getParam('subjectRegister', ''),
						'nominations'     => $this->nominations(),
						'requester'       => $this->requester(),
						'deadline'        => (string)$this->request->getParam('deadline', ''),
						'stages'          => $this->service->stagesFor(subject: $subject),
					]
				);

				return new JSONResponse(['stages' => [], 'run' => $started['run']], Http::STATUS_CREATED);
			}

			$stages = $this->stagesFor(route: $route, subject: $subject, subjectSchema: $subjectSchema);
		} catch (Throwable $e) {
			// The engine's refusals are the point of the engine, so the caller
			// gets the reason rather than a generic failure.
			$this->logger->warning(
				'Decidiq: could not instantiate an approval route',
				['app' => AppIdentity::APP_ID, 'subject' => $subject, 'reason' => $e->getMessage()]
			);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['stages' => $stages], Http::STATUS_CREATED);
	}//end instantiate()

	/**
	 * Whether this send runs as a flow.
	 *
	 * Every send does, template or ad-hoc, on a decision or on any other
	 * subject (retire-the-stage-approval-engine 1.1): the clearance answer
	 * (5.2) and the route surfaces (7.1) read the run. Only an install without
	 * the flow starter keeps the old engine.
	 *
	 * @return bool True when the send starts a flow run.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	private function sendsAsFlow(): bool {
		return $this->flows !== null;
	}//end sendsAsFlow()

	/**
	 * The stages this route produces, held or instantiated.
	 *
	 * A route the caller marked `adhoc` is held from the people its steps name,
	 * with no template row written. A review of one document by three colleagues
	 * is not a template anybody reuses, and storing one per review fills the
	 * register with routes nobody will read again (REQ-AR-008).
	 *
	 * @param array<string, mixed> $route The route as the caller sent it.
	 * @param string $subject The subject's UUID.
	 * @param string $subjectSchema The subject's schema slug.
	 *
	 * @return array<int, array<string, mixed>> The stages.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-009)
	 */
	private function stagesFor(array $route, string $subject, string $subjectSchema): array {
		if ((string)($route['origin'] ?? '') === 'adhoc') {
			$held = $this->service->heldRouteFrom(route: $route, subject: $subject, subjectSchema: $subjectSchema);

			return $this->service->holdFor(
				request: $held->due(
					deadline: (string)$this->request->getParam('deadline', ''),
					askSubstituteAfter: $this->askSubstituteAfter()
				)
			);
		}

		// The approvers the requester named travel on the route, and who named
		// them is the session's user, never what the body says (REQ-DWP-009).
		unset($route['nominations'], $route['nominatedBy']);
		$nominations = $this->nominations();
		if ($nominations !== []) {
			$route['nominations'] = $nominations;
			$route['nominatedBy'] = $this->requester();
		}

		return $this->service->instantiate(
			route: $route,
			subject: $subject,
			subjectSchema: $subjectSchema,
			principal: $this->callerPrincipal(),
		);
	}//end stagesFor()

	/**
	 * The approvers the requester named, keyed by step order.
	 *
	 * @return array<mixed, mixed> The nominations; empty when none were sent.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-009)
	 */
	private function nominations(): array {
		$nominations = $this->request->getParam('nominations', []);
		if (is_array($nominations) === false) {
			return [];
		}

		return $nominations;
	}//end nominations()

	/**
	 * Who names the approvers: the signed-in user.
	 *
	 * @return string The user id, or empty.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-009)
	 */
	private function requester(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end requester()

	/**
	 * When a held route asks each approver's substitute too, as a fraction of
	 * the step's term, or null when the request asks none (#1397).
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-016)
	 */
	private function askSubstituteAfter(): ?float {
		$value = $this->request->getParam('askSubstituteAfter');
		if (is_numeric($value) === false) {
			return null;
		}

		$fraction = (float)$value;
		if ($fraction <= 0.0 || $fraction > 1.0) {
			return null;
		}

		return $fraction;
	}//end askSubstituteAfter()

	/**
	 * Who the signed-in caller is, as the route rules see them.
	 *
	 * Only used to answer REQ-AR-015: a step whose silence APPROVES is a
	 * signature nobody gave, so only an administrator may declare one. Anybody
	 * else, including an ordinary signed-in user, gets false and is refused by
	 * the engine.
	 *
	 * @return ApprovalPrincipal The caller, as the route rules see them.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-015)
	 */
	private function callerPrincipal(): ApprovalPrincipal {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return ApprovalPrincipal::Ordinary;
		}

		if ($this->groupManager->isAdmin($user->getUID()) === true) {
			return ApprovalPrincipal::Administrator;
		}

		return ApprovalPrincipal::Ordinary;
	}//end callerPrincipal()

	/**
	 * Record an action on a subject's active stage.
	 *
	 * The ACTOR IS TAKEN FROM THE SESSION, never from the body. Reading it from
	 * the request would let any caller sign off as anyone, which is the one
	 * thing a sign-off route exists to prevent.
	 *
	 * @return JSONResponse The recorded action, or an error.
	 *
	 * @spec openspec/specs/approval-routes/spec.md
	 */
	#[NoAdminRequired]
	public function record(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$action = [
			'subject' => (string)$this->request->getParam('subject', ''),
			'subjectSchema' => (string)$this->request->getParam('subjectSchema', ''),
			'step' => $this->request->getParam('step'),
			'actor' => $user->getUID(),
			'actorType' => (string)$this->request->getParam('actorType', 'user'),
			'onBehalfOf' => (string)$this->request->getParam('onBehalfOf', ''),
			'mandate' => (string)$this->request->getParam('mandate', ''),
			'action' => (string)$this->request->getParam('action', ''),
			'returnToStep' => $this->request->getParam('returnToStep'),
			'comment' => (string)$this->request->getParam('comment', ''),
			'advice' => (string)$this->request->getParam('advice', ''),
		];

		try {
			// A route on a flow: the action completes the step task, and the
			// run's end announces the conclusion (retire-the-stage-approval-engine 3.2).
			if ($this->runActions !== null && $this->hasOpenRunStep(subject: $action['subject']) === true) {
				return new JSONResponse($this->runActions->recordAction(action: $action), Http::STATUS_CREATED);
			}

			$recorded = $this->service->record(action: $action);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: an approval action was refused',
				['app' => AppIdentity::APP_ID, 'subject' => $action['subject'], 'reason' => $e->getMessage()]
			);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		// A final signature given over THIS surface concludes the route just as
		// surely as one arriving over the cross-app seam, and the producer that
		// delegated its runtime here is waiting on the announcement.
		$this->announcer->announceIfConcluded(subject: $action['subject']);

		return new JSONResponse($recorded, Http::STATUS_CREATED);
	}//end record()

	/**
	 * Whether a subject's required sign-offs have all been given.
	 *
	 * The one question a sibling app gates closure on. It answers yes or no, and
	 * when it is no it names the route, the step and the person it waits on,
	 * because "not cleared" on its own makes somebody open this app and read
	 * three screens to learn one name.
	 *
	 * AUTHORISATION FIRST, as on every other method here: being signed in is
	 * not permission to read who is holding up somebody else's file. The check
	 * is the same reachability question OpenRegister's RBAC answers for the
	 * subject itself, so a user who cannot see the subject cannot see its
	 * sign-off state either.
	 *
	 * @return JSONResponse The clearance answer, or an error.
	 *
	 * @no-admin-idor-exempt the subject is resolved through OpenRegister as the caller
	 *   (ApprovalRouteService::assertSubjectAccessible) before any sign-off state is read,
	 *   so a caller who cannot reach the subject gets no clearance answer for it.
	 *
	 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-014)
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-004)
	 */
	#[NoAdminRequired]
	public function clearance(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$subject = (string)$this->request->getParam('subject', '');
		$subjectSchema = (string)$this->request->getParam('subjectSchema', '');
		if ($subject === '' || $subjectSchema === '') {
			return new JSONResponse(
				['message' => 'subject and subjectSchema are required'],
				Http::STATUS_BAD_REQUEST
			);
		}

		try {
			$this->service->assertSubjectAccessible(
				subject: $subject,
				subjectSchema: $subjectSchema,
				subjectRegister: (string)$this->request->getParam('subjectRegister', '')
			);
			$clearance = $this->clearanceService->clearanceFor(
				routes: $this->service->routesWithStagesFor(subject: $subject)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: could not answer a clearance question',
				['app' => AppIdentity::APP_ID, 'subject' => $subject, 'reason' => $e->getMessage()]
			);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		$clearance['reason'] = $this->clearanceService->describe(clearance: $clearance);
		// The case app reads the intake verdict here too: the verdict, its
		// ground and who gave it, or null when no intake step answered yet.
		$clearance['admissibility'] = $this->clearanceService->admissibilityOn(subject: $subject);

		return new JSONResponse($clearance, Http::STATUS_OK);
	}//end clearance()

	/**
	 * A subject's route steps, read from its approval runs.
	 *
	 * The route surfaces (the decision's route tab, the parafering leaf, the
	 * decision card) read a route sent as a flow here: one row per step task,
	 * open and finished, with the task to complete. A subject whose routes ran
	 * on the old engine answers none; its stage rows are history, read where
	 * they always were. Same authorisation as the clearance question: a user
	 * who cannot reach the subject gets nothing about it.
	 *
	 * @return JSONResponse `{steps: [...]}`, or an error.
	 *
	 * @no-admin-idor-exempt the subject is resolved through OpenRegister as the caller
	 *   (ApprovalRouteService::assertSubjectAccessible) before any task is read,
	 *   so a caller who cannot reach the subject gets no steps for it.
	 *
	 * @spec openspec/changes/retire-the-stage-approval-engine/tasks.md
	 */
	#[NoAdminRequired]
	public function steps(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$subject = (string)$this->request->getParam('subject', '');
		$subjectSchema = (string)$this->request->getParam('subjectSchema', '');
		if ($subject === '' || $subjectSchema === '') {
			return new JSONResponse(
				['message' => 'subject and subjectSchema are required'],
				Http::STATUS_BAD_REQUEST
			);
		}

		try {
			$this->service->assertSubjectAccessible(
				subject: $subject,
				subjectSchema: $subjectSchema,
				subjectRegister: (string)$this->request->getParam('subjectRegister', '')
			);
			$steps = $this->service->runStepsFor(subject: $subject);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: could not read the route steps of a subject',
				['app' => AppIdentity::APP_ID, 'subject' => $subject, 'reason' => $e->getMessage()]
			);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['steps' => $steps], Http::STATUS_OK);
	}//end steps()

	/**
	 * Whether a subject has a step open on an approval run.
	 *
	 * @param string $subject The subject uuid.
	 *
	 * @return bool True when a run step waits.
	 */
	private function hasOpenRunStep(string $subject): bool {
		foreach ($this->service->runStepsFor(subject: $subject) as $step) {
			if (($step['status'] ?? '') === 'active') {
				return true;
			}
		}

		return false;
	}//end hasOpenRunStep()
}//end class
