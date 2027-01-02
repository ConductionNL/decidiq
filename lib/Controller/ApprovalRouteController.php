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
use OCA\Decidiq\Kernel\Contracts\ApprovalRouteServiceInterface;
use OCA\Decidiq\Kernel\Contracts\SubjectClearanceServiceInterface;
use OCA\Decidiq\Service\ApprovalRouteFlowStarter;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Instantiate and advance approval routes.
 *
 * @spec openspec/specs/approval-routes/spec.md
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class ApprovalRouteController extends Controller {

	/**
	 * The longest message a requester may send to the approvers (REQ-ARM-001).
	 */
	private const MESSAGE_MAX_LENGTH = 4000;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ApprovalRouteServiceInterface $service Reads a subject's routes and steps.
	 * @param SubjectClearanceServiceInterface $clearanceService Answers whether a subject is cleared.
	 * @param IUserSession $userSession The session.
	 * @param LoggerInterface $logger Logger.
	 * @param ApprovalRouteFlowStarter|null $flows Starts every route, template or ad-hoc, on any subject,
	 *        as an OpenRegister flow run; null refuses every send.
	 * @param ApprovalRouteCommandServiceInterface|null $runActions Records an action on a subject whose route
	 *        runs as a flow by completing its step task; null refuses every action.
	 */
	public function __construct(
		IRequest $request,
		private readonly ApprovalRouteServiceInterface $service,
		private readonly SubjectClearanceServiceInterface $clearanceService,
		private readonly IUserSession $userSession,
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
		if ($this->isRouteRequest(route: $route, subject: $subject, subjectSchema: $subjectSchema) === false) {
			return new JSONResponse(
				['message' => 'route, subject and subjectSchema are required'],
				Http::STATUS_BAD_REQUEST
			);
		}

		// The requester's note to the approvers is optional plain text (REQ-ARM-001).
		if (mb_strlen($this->message()) > self::MESSAGE_MAX_LENGTH) {
			return new JSONResponse(
				['message' => 'the message to the approvers is longer than ' . self::MESSAGE_MAX_LENGTH . ' characters'],
				Http::STATUS_BAD_REQUEST
			);
		}

		try {
			return $this->startRoute(route: $route, subject: $subject, subjectSchema: $subjectSchema);
		} catch (Throwable $e) {
			// The engine's refusals are the point of the engine, so the caller
			// gets the reason rather than a generic failure.
			$this->logger->warning(
				'Decidiq: could not instantiate an approval route',
				['app' => AppIdentity::APP_ID, 'subject' => $subject, 'reason' => $e->getMessage()]
			);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

	}//end instantiate()

	/**
	 * Whether the request names a route, its subject and the subject's schema.
	 *
	 * @param mixed  $route         The route as sent.
	 * @param string $subject       The subject's id.
	 * @param string $subjectSchema The subject's schema slug.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true array<string, mixed> $route
	 */
	private function isRouteRequest(mixed $route, string $subject, string $subjectSchema): bool {
		return is_array($route) === true && $subject !== '' && $subjectSchema !== '';
	}//end isRouteRequest()

	/**
	 * Check the caller may reach the subject, then send the route as a flow.
	 *
	 * @param array<string, mixed> $route         The route as sent.
	 * @param string               $subject       The subject's id.
	 * @param string               $subjectSchema The subject's schema slug.
	 *
	 * @return JSONResponse
	 *
	 * @throws Throwable When the caller may not reach the subject or the route cannot be sent.
	 */
	private function startRoute(array $route, string $subject, string $subjectSchema): JSONResponse {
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
			$started = $this->flows->send(route: $route, request: $this->sendRequest(subject: $subject, subjectSchema: $subjectSchema));

			return new JSONResponse(['stages' => [], 'run' => $started['run']], Http::STATUS_CREATED);
		}

		// The stage engine that held routes without OpenRegister's flows was
		// retired (retire-the-stage-approval-engine 9.1).
		throw new RuntimeException('Approval routes run on OpenRegister flows, which this installation does not offer.');
	}//end startRoute()

	/**
	 * The flow send request for a route on a subject: the nominees and who
	 * named them come from the request and the session, never from the route
	 * body (REQ-DWP-009).
	 *
	 * @param string $subject       The subject object UUID
	 * @param string $subjectSchema The subject's schema
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/approval-routes/spec.md
	 */
	private function sendRequest(string $subject, string $subjectSchema): array {
		return [
			'subject'         => $subject,
			'subjectSchema'   => $subjectSchema,
			'subjectRegister' => (string)$this->request->getParam('subjectRegister', ''),
			'nominations'     => $this->nominations(),
			'requester'       => $this->requester(),
			'message'         => $this->message(),
			'deadline'        => (string)$this->request->getParam('deadline', ''),
			'stages'          => $this->service->stagesFor(subject: $subject),
		];
	}//end sendRequest()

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
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private function sendsAsFlow(): bool {
		return $this->flows !== null;
	}//end sendsAsFlow()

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
	 * The requester's message to the approvers, trimmed; '' when none was written.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/changes/approval-request-message/specs/approval-routes/spec.md#requirement-an-approval-walk-carries-the-requesters-message-req-arm-001
	 */
	private function message(): string {
		$message = $this->request->getParam('message', '');
		if (is_string($message) === false) {
			return '';
		}

		return trim($message);
	}//end message()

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
	 * Record an action on the step of a subject's route that waits on the caller.
	 *
	 * The ACTOR IS TAKEN FROM THE SESSION, never from the body. Reading it from
	 * the request would let any caller sign off as anyone, which is the one
	 * thing a sign-off route exists to prevent.
	 *
	 * @return JSONResponse The recorded action, or an error.
	 *
	 * @no-admin-idor-exempt the subject is resolved through OpenRegister as the caller
	 *   (ApprovalRouteService::assertSubjectAccessible) before anything is read or written,
	 *   and the action then completes only a step task that names the caller (its assignee,
	 *   a candidate, or a mandated delegate for the assignee; ApprovalRouteCommandService::recordOnRun).
	 *
	 * @spec openspec/specs/approval-routes/spec.md
	 */
	#[NoAdminRequired]
	public function record(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$action = $this->requestedAction(actorUid: $user->getUID());

		try {
			$this->service->assertSubjectAccessible(
				subject: $action['subject'],
				subjectSchema: $action['subjectSchema'],
				subjectRegister: (string)$this->request->getParam('subjectRegister', '')
			);

			// A route on a flow: the action completes the step task, and the
			// run's end announces the conclusion (retire-the-stage-approval-engine 3.2).
			if ($this->runActions === null || $this->hasOpenRunStep(subject: $action['subject']) === false) {
				// Stage rows of the retired stage engine are history: nothing
				// acts on them any more (retire-the-stage-approval-engine 9.1).
				throw new RuntimeException('This subject has no step waiting on a person; there is nothing to act on.');
			}

			$recorded = $this->runActions->recordAction(action: $action);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: an approval action was refused',
				['app' => AppIdentity::APP_ID, 'subject' => $action['subject'], 'reason' => $e->getMessage()]
			);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		// The run's end announces the conclusion (retire-the-stage-approval-engine 2.2).
		return new JSONResponse($recorded, Http::STATUS_CREATED);
	}//end record()

	/**
	 * The approval action the request asks for, acted by the session user.
	 *
	 * @param string $actorUid The session user's id.
	 *
	 * @return array<string, mixed>
	 */
	private function requestedAction(string $actorUid): array {
		return [
			'subject' => (string)$this->request->getParam('subject', ''),
			'subjectSchema' => (string)$this->request->getParam('subjectSchema', ''),
			'step' => $this->request->getParam('step'),
			'actor' => $actorUid,
			'actorType' => (string)$this->request->getParam('actorType', 'user'),
			'onBehalfOf' => (string)$this->request->getParam('onBehalfOf', ''),
			'mandate' => (string)$this->request->getParam('mandate', ''),
			'action' => (string)$this->request->getParam('action', ''),
			'returnToStep' => $this->request->getParam('returnToStep'),
			'comment' => (string)$this->request->getParam('comment', ''),
			'advice' => (string)$this->request->getParam('advice', ''),
		];
	}//end requestedAction()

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
			$clearance = $this->accessibleClearance(subject: $subject, subjectSchema: $subjectSchema);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: could not answer a clearance question',
				['app' => AppIdentity::APP_ID, 'subject' => $subject, 'reason' => $e->getMessage()]
			);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($this->explained(clearance: $clearance, subject: $subject), Http::STATUS_OK);
	}//end clearance()

	/**
	 * The subject's clearance over its routes, once the caller may reach it.
	 *
	 * @param string $subject       The subject's id
	 * @param string $subjectSchema The subject's schema
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Throwable When the subject is not reachable or its routes cannot be read
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-004)
	 */
	private function accessibleClearance(string $subject, string $subjectSchema): array {
		$this->service->assertSubjectAccessible(
			subject: $subject,
			subjectSchema: $subjectSchema,
			subjectRegister: (string)$this->request->getParam('subjectRegister', '')
		);
		return $this->clearanceService->clearanceFor(
			routes: $this->service->routesWithStagesFor(subject: $subject)
		);
	}//end accessibleClearance()

	/**
	 * The clearance with its reason in words and the intake verdict.
	 *
	 * @param array<string, mixed> $clearance The clearance
	 * @param string               $subject   The subject's id
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-004)
	 */
	private function explained(array $clearance, string $subject): array {
		$clearance['reason'] = $this->clearanceService->describe(clearance: $clearance);
		// The case app reads the intake verdict here too: the verdict, its
		// ground and who gave it, or null when no intake step answered yet.
		$clearance['admissibility'] = $this->clearanceService->admissibilityOn(subject: $subject);
		return $clearance;
	}//end explained()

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
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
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
