<?php

/**
 * Urgency Declaration Service
 *
 * Declares a decision urgent: loads it with the caller's object rights,
 * resolves its body's urgency policy and the caller's role through
 * UrgencyTriggerGuard (fail closed), stores the urgency fields under a write
 * grant so the field guard lets this save through, and appends the
 * ratification. The decision's lifecycle, outcome and publication are not
 * touched. The save lands in OpenRegister's audit trail with the actor, the
 * time and the reason.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-001-guarded-urgency-declaration
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\ProcessTemplateServiceInterface;
use OCA\Decidiq\Lifecycle\UrgencyTriggerGuard;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the guarded urgency declaration.
 *
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-001-guarded-urgency-declaration
 */
class UrgencyDeclarationService {

	/**
	 * The urgency fields only the urgency flows write: the declaration, and
	 * the report to the ratifying body (UrgentReportService).
	 *
	 * @var list<string>
	 *
	 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/tasks.md#task-1-fields
	 */
	public const URGENCY_FIELDS = [
		'isUrgent',
		'urgencyReason',
		'urgencyDeclaredBy',
		'urgencyDeclaredAt',
		'urgencyDeclaredByBody',
		'urgencyDeclaredInOffice',
		'reportedToRatifyingBodyAt',
	];

	/**
	 * The longest office name accepted, as the schema declares it.
	 *
	 * @var int
	 */
	public const MAX_OFFICE_LENGTH = 255;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface              $container    Resolves OpenRegister's object service.
	 * @param DecisionContextResolver         $context      The decision's meeting, body and chair.
	 * @param ProcessTemplateServiceInterface $templates    The body's urgency policy.
	 * @param UrgencyTriggerGuard             $guard        Who may declare urgency.
	 * @param UrgencyWriteGrant               $grant        Lets this flow's own save past the field guard.
	 * @param UrgentRatificationService       $ratification Appends and places the ratification.
	 * @param ITimeFactory                    $timeFactory  The declaration time.
	 * @param LoggerInterface                 $logger       Logs a failed save.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly DecisionContextResolver $context,
		private readonly ProcessTemplateServiceInterface $templates,
		private readonly UrgencyTriggerGuard $guard,
		private readonly UrgencyWriteGrant $grant,
		private readonly UrgentRatificationService $ratification,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Declare a decision urgent.
	 *
	 * The declaration names the body on whose behalf it is made and, when the
	 * power belongs to one office, that office. A declaration without a body
	 * is refused after the role check, so an unauthorised caller learns
	 * nothing about what a valid request holds.
	 *
	 * @param string             $decisionId   The decision.
	 * @param string             $userId       The acting user.
	 * @param string             $reason       Why it is urgent.
	 * @param string|null        $bodyOverride A ratifying body other than the policy's, or null.
	 * @param array<string, mixed> $declarer   `body` (governance body uuid, required) and `office` (optional).
	 *
	 * @return array{status: int, data: array<string, mixed>} The HTTP status and the body to answer with.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-001-guarded-urgency-declaration
	 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-020-the-declaration-records-the-declaring-body-or-office
	 */
	public function declare(string $decisionId, string $userId, string $reason, ?string $bodyOverride=null, array $declarer=[]): array {
		$opened = $this->openDecision(decisionId: $decisionId);
		if ($opened['refusal'] !== null) {
			return $opened['refusal'];
		}

		$objectService = $opened['objectService'];
		$decision      = $opened['decision'];
		$checked = $this->authorise(objectService: $objectService, ask: ['decision' => $decision, 'userId' => $userId, 'reason' => $reason]);
		if ($checked['refusal'] !== null) {
			return self::envelope(status: $checked['refusal']['status'], message: $checked['refusal']['message']);
		}

		$declaredBy = self::declaredBy(declarer: $declarer);
		$refusal    = self::declarationRefusal(decision: $decision, declaredBy: $declaredBy);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->saveAndAccept(
			objectService: $objectService,
			declaration: [
				'decision'     => $decision,
				'id'           => $decisionId,
				'userId'       => $userId,
				'reason'       => $reason,
				'declaredBy'   => $declaredBy,
				'policy'       => (array)$checked['policy'],
				'bodyOverride' => $bodyOverride,
			]
		);
	}//end declare()

	/**
	 * Open OpenRegister and load the decision; a refusal envelope when either is not there.
	 *
	 * @param string $decisionId The decision.
	 *
	 * @return array{refusal: array{status: int, data: array<string, mixed>}|null, objectService: object|null, decision: array<string, mixed>|null}
	 */
	private function openDecision(string $decisionId): array {
		$objectService = $this->objectService();
		if ($objectService === null) {
			$refusal = self::envelope(status: Http::STATUS_SERVICE_UNAVAILABLE, message: 'OpenRegister is not available.');
			return ['refusal' => $refusal, 'objectService' => null, 'decision' => null];
		}

		$decision = $this->context->loadDecision(objectService: $objectService, decisionId: $decisionId);
		if ($decision === null) {
			$refusal = self::envelope(status: Http::STATUS_NOT_FOUND, message: sprintf('Decision "%s" not found.', $decisionId));
			return ['refusal' => $refusal, 'objectService' => $objectService, 'decision' => null];
		}

		return ['refusal' => null, 'objectService' => $objectService, 'decision' => $decision];
	}//end openDecision()

	/**
	 * Save the urgency marks and build the accepted envelope; a 500 envelope when the save fails.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $declaration   What is declared and by whom, plus the policy and body override.
	 *
	 * @return array{status: int, data: array<string, mixed>} The envelope.
	 */
	private function saveAndAccept(object $objectService, array $declaration): array {
		$saved = $this->markUrgent(objectService: $objectService, declaration: $declaration);
		if ($saved === null) {
			return self::envelope(status: Http::STATUS_INTERNAL_SERVER_ERROR, message: 'The urgency declaration could not be saved.');
		}

		$accepted = [
			'decisionId'   => $declaration['id'],
			'saved'        => (array)$saved->jsonSerialize(),
			'policy'       => $declaration['policy'],
			'bodyOverride' => $declaration['bodyOverride'],
		];
		return ['status' => Http::STATUS_OK, 'data' => $this->withRatification(objectService: $objectService, accepted: $accepted)];
	}//end saveAndAccept()

	/**
	 * OpenRegister's object service, or null when OpenRegister is not available.
	 *
	 * @return object|null The object service.
	 */
	private function objectService(): ?object {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable) {
			return null;
		}
	}//end objectService()

	/**
	 * Why a declaration is refused before anything is written, or null when it may proceed.
	 *
	 * The declarer fields are checked first, then whether the decision is urgent already.
	 *
	 * @param array<string, mixed>                     $decision   The decision.
	 * @param array<string, string|null>|string        $declaredBy The declarer fields, or the refusal message.
	 *
	 * @return array{status: int, data: array<string, mixed>}|null The refusal envelope.
	 */
	private static function declarationRefusal(array $decision, array|string $declaredBy): ?array {
		if (is_string($declaredBy) === true) {
			return self::envelope(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: $declaredBy);
		}

		if (($decision['isUrgent'] ?? false) === true) {
			return self::envelope(status: Http::STATUS_CONFLICT, message: 'This decision has already been declared urgent.');
		}

		return null;
	}//end declarationRefusal()

	/**
	 * Write the urgency marks onto the decision; null (logged) when the save fails.
	 *
	 * The declaration carries the decision, its id, the acting user, the
	 * reason and the declarer fields.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $declaration   What is declared, and by whom.
	 *
	 * @return object|null The saved entity.
	 */
	private function markUrgent(object $objectService, array $declaration): ?object {
		$marks = [
			'isUrgent'          => true,
			'urgencyReason'     => trim($declaration['reason']),
			'urgencyDeclaredBy' => $declaration['userId'],
			'urgencyDeclaredAt' => $this->timeFactory->getDateTime()->format(DATE_ATOM),
		];
		$row   = self::urgentRow(decision: $declaration['decision'], marks: array_merge($marks, $declaration['declaredBy']));

		return $this->saveUrgent(objectService: $objectService, write: ['id' => $declaration['id'], 'row' => $row]);
	}//end markUrgent()

	/**
	 * The body's urgency policy and the guard's refusal (null when the user may declare).
	 *
	 * @param object                                                         $objectService OpenRegister's object service.
	 * @param array{decision: array<string, mixed>, userId: string, reason: string} $ask           The decision, the acting user and the reason.
	 *
	 * @return array{policy: mixed, refusal: array{status: int, message: string}|null}
	 */
	private function authorise(object $objectService, array $ask): array {
		$decision = $ask['decision'];
		$meeting  = $this->context->resolveLinkedMeeting(objectService: $objectService, decision: $decision);
		$bodyId   = $this->context->resolveGovernanceBodyId(decision: $decision, meeting: $meeting);
		$policy   = $this->templates->resolveUrgencyPolicyForBody(governanceBodyId: $bodyId);
		$refusal  = $this->guard->refusal(
			policy: $policy,
			meetingId: $this->context->resolveRelationId(value: $this->context->readMeetingReference(decision: $decision)),
			chairUserId: $this->context->resolveChairUserId(objectService: $objectService, meeting: $meeting),
			userId: $ask['userId'],
			reason: $ask['reason']
		);

		return ['policy' => $policy, 'refusal' => $refusal];
	}//end authorise()

	/**
	 * The decision as it is written back: without `@self`, with the urgency marks.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param array<string, mixed> $marks    The urgency fields and who declared it.
	 *
	 * @return array<string, mixed>
	 */
	private static function urgentRow(array $decision, array $marks): array {
		unset($decision['@self']);

		return array_merge($decision, $marks);
	}//end urgentRow()

	/**
	 * Save the urgent decision under a one-write grant; null (logged) when the save fails.
	 *
	 * @param object                                         $objectService OpenRegister's object service.
	 * @param array{id: string, row: array<string, mixed>} $write         The decision's id and its new row.
	 *
	 * @return object|null The saved entity
	 */
	private function saveUrgent(object $objectService, array $write): ?object {
		$this->grant->grant(decisionId: $write['id']);
		try {
			return $objectService->saveObject(
				object: $write['row'],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'), uuid: $write['id'])
			);
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: declaring a decision urgent failed', ['decision' => $write['id'], 'reason' => $e->getMessage()]);
			return null;
		} finally {
			$this->grant->revoke(decisionId: $write['id']);
		}
	}//end saveUrgent()

	/**
	 * The response body: the saved decision with its appended ratification stage,
	 * or with a warning when the stage could not be added (the decision stays urgent).
	 *
	 * The accepted declaration carries the decision id, its saved row, the
	 * body's urgency policy and the ratifying body asked for, if any.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $accepted      The accepted declaration.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-001-guarded-urgency-declaration
	 */
	private function withRatification(object $objectService, array $accepted): array {
		$decisionId = $accepted['decisionId'];
		$saved      = $accepted['saved'];
		$policy     = $accepted['policy'];
		$override   = self::ratifyingOverride(bodyOverride: $accepted['bodyOverride']);

		try {
			$ratification = $this->ratification->appendRatification(
				objectService: $objectService,
				decision: $saved,
				policy: $policy,
				bodyOverride: $override
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq: the ratification of an urgent decision could not be appended',
				['decision' => $decisionId, 'reason' => $e->getMessage()]
			);
			$warning = 'The decision is urgent, but its ratification stage could not be added: ' . $e->getMessage();
			return ['decision' => $saved, 'ratification' => null, 'warning' => $warning];
		}

		return ['decision' => $saved, 'ratification' => $ratification];
	}//end withRatification()

	/**
	 * The ratifying body asked for, trimmed; null when none was asked for.
	 *
	 * @param string|null $bodyOverride The ratifying body as posted.
	 *
	 * @return string|null The body, or null.
	 */
	private static function ratifyingOverride(?string $bodyOverride): ?string {
		if ($bodyOverride === null || trim($bodyOverride) === '') {
			return null;
		}

		return trim($bodyOverride);
	}//end ratifyingOverride()

	/**
	 * The declaring body and office as decision fields, or why they are refused.
	 *
	 * @param array<string, mixed> $declarer `body` and `office` as posted.
	 *
	 * @return array<string, string|null>|string The fields, or the refusal message naming the field.
	 *
	 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-020-the-declaration-records-the-declaring-body-or-office
	 */
	private static function declaredBy(array $declarer): array|string {
		$body = $declarer['body'] ?? null;
		if (is_string($body) === false || trim($body) === '') {
			return 'urgencyDeclaredByBody is required: name the body on whose behalf the decision is declared urgent.';
		}

		$office = self::officeOf(declarer: $declarer);
		if ($office !== null && mb_strlen($office) > self::MAX_OFFICE_LENGTH) {
			return 'urgencyDeclaredInOffice is longer than ' . self::MAX_OFFICE_LENGTH . ' characters.';
		}

		return ['urgencyDeclaredByBody' => trim($body), 'urgencyDeclaredInOffice' => $office];
	}//end declaredBy()

	/**
	 * The declaring office as posted, trimmed, or null when none was named.
	 *
	 * @param array<string, mixed> $declarer `body` and `office` as posted.
	 *
	 * @return string|null The office, or null.
	 */
	private static function officeOf(array $declarer): ?string {
		$office = $declarer['office'] ?? null;
		if (is_string($office) === false || trim($office) === '') {
			return null;
		}

		return trim($office);
	}//end officeOf()

	/**
	 * A refusal with its message.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $message The message.
	 *
	 * @return array{status: int, data: array<string, mixed>}
	 */
	private static function envelope(int $status, string $message): array {
		return ['status' => $status, 'data' => ['message' => $message]];
	}//end envelope()
}//end class
