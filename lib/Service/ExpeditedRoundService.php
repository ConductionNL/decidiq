<?php

/**
 * Expedited Round Service
 *
 * Opens the expedited written round of an urgent decision: a VotingRound on
 * the decision's decisive stage whose votingDeadline lies the requested number
 * of hours after opening, within the body's urgencyPolicy.responseDeadlineHours
 * bounds. Everything after opening (votes, outcome, the deadline reminder) is
 * the existing written-resolution path, unchanged.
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
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\ProcessTemplateServiceInterface;
use OCA\Decidiq\Lifecycle\UrgencyTriggerGuard;
use OCA\Decidiq\Support\TranslatesText;
use OCP\AppFramework\Http;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Opens an expedited written round within the configured hour bounds.
 *
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
 */
class ExpeditedRoundService {
	use TranslatesText;


	/**
	 * Stage states that can no longer take a round.
	 *
	 * @var list<string>
	 */
	private const TERMINAL_STAGE_STATES = ['decided', 'skipped'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface              $container   Resolves OpenRegister's object service.
	 * @param DecisionContextResolver         $context     The decision's meeting, body and chair.
	 * @param ProcessTemplateServiceInterface $templates   The body's urgency policy.
	 * @param UrgencyTriggerGuard             $guard       Who may open the round.
	 * @param ExpeditedRoundWriter            $writer      Saves the round on the stage.
	 * @param LoggerInterface                 $logger      Logs a failed save.
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly DecisionContextResolver $context,
		private readonly ProcessTemplateServiceInterface $templates,
		private readonly UrgencyTriggerGuard $guard,
		private readonly ExpeditedRoundWriter $writer,
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Open the expedited written round.
	 *
	 * @param string $decisionId The urgent decision.
	 * @param string $userId     The acting user.
	 * @param mixed  $hours      The response deadline in hours, as requested.
	 *
	 * @return array{status: int, data: array<string, mixed>} The HTTP status and the body to answer with.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
	 */
	public function open(string $decisionId, string $userId, mixed $hours): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable) {
			return self::envelope(status: Http::STATUS_SERVICE_UNAVAILABLE, message: 'OpenRegister is not available.');
		}

		$ready = $this->readyRound(objectService: $objectService, request: ['decisionId' => $decisionId, 'userId' => $userId, 'hours' => $hours]);
		if (isset($ready['stage']) === false) {
			return $ready;
		}

		return $this->writeRound(objectService: $objectService, ready: $ready);
	}//end open()

	/**
	 * The decision with its meeting and the body's urgency policy, or the refusal envelope.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $decisionId    The decision.
	 *
	 * @return array<string, mixed> `decision`, `meeting` and `policy`, or an envelope with `status`.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
	 */
	private function policyContext(object $objectService, string $decisionId): array {
		$decision = $this->context->loadDecision(objectService: $objectService, decisionId: $decisionId);
		if ($decision === null) {
			return self::envelope(status: Http::STATUS_NOT_FOUND, message: sprintf('Decision "%s" not found.', $decisionId));
		}

		$meeting = $this->context->resolveLinkedMeeting(objectService: $objectService, decision: $decision);
		$bodyId  = $this->context->resolveGovernanceBodyId(decision: $decision, meeting: $meeting);
		$policy  = $this->templates->resolveUrgencyPolicyForBody(governanceBodyId: $bodyId);
		if ($policy === null) {
			return self::envelope(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: 'The urgent procedure is not configured for this body.');
		}

		return ['decision' => $decision, 'meeting' => $meeting, 'policy' => $policy];
	}//end policyContext()

	/**
	 * The decisive stage and the deadline in hours when the round may open, or the refusal envelope.
	 *
	 * @param object                                                  $objectService OpenRegister's object service.
	 * @param array{decisionId: string, userId: string, hours: mixed} $request       The request.
	 *
	 * @return array<string, mixed> `stage`, `hours` and `decisionId`, or an envelope with `status`.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
	 */
	private function readyRound(object $objectService, array $request): array {
		$found = $this->policyContext(objectService: $objectService, decisionId: $request['decisionId']);
		if (isset($found['policy']) === false) {
			return $found;
		}

		$refused = $this->refusal(objectService: $objectService, found: $found + ['userId' => $request['userId']]);
		if ($refused !== null) {
			return self::envelope(status: $refused['status'], message: $refused['message']);
		}

		return $this->stagedRound(objectService: $objectService, request: $request + ['policy' => $found['policy']]);
	}//end readyRound()

	/**
	 * The deadline within the policy's bounds and the decisive stage, or the refusal envelope.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $request       The request with the body's `policy`.
	 *
	 * @return array<string, mixed> `stage`, `hours` and `decisionId`, or an envelope with `status`.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
	 */
	private function stagedRound(object $objectService, array $request): array {
		$deadline = self::deadlineHours(policy: $request['policy'], hours: $request['hours']);
		if ($deadline === null) {
			return self::envelope(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: self::boundsMessage(bounds: self::bounds(policy: $request['policy'])));
		}

		$stage = $this->decisiveStage(objectService: $objectService, decisionId: $request['decisionId']);
		if ($stage === null) {
			return self::envelope(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: 'The decision has no open decisive stage to hold the round.');
		}

		return ['stage' => $stage, 'hours' => $deadline, 'decisionId' => $request['decisionId']];
	}//end stagedRound()

	/**
	 * Write the round on the decisive stage.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $ready         The `stage`, the deadline in `hours` and the `decisionId`.
	 *
	 * @return array{status: int, data: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
	 */
	private function writeRound(object $objectService, array $ready): array {
		try {
			$round = $this->writer->write(objectService: $objectService, stage: (array) $ready['stage'], hours: (int) $ready['hours']);
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: opening an expedited round failed', ['decision' => $ready['decisionId'], 'reason' => $e->getMessage()]);
			return self::envelope(status: Http::STATUS_INTERNAL_SERVER_ERROR, message: 'The expedited round could not be opened.');
		}

		return ['status' => Http::STATUS_CREATED, 'data' => $round];
	}//end writeRound()

	/**
	 * Why the user may not open the round on this decision, or null when they may.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $found         The `decision`, its `meeting` (or null), the body's `policy` and the acting `userId`.
	 *
	 * @return array{status: int, message: string}|null
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
	 */
	private function refusal(object $objectService, array $found): ?array {
		$allowed = $this->guard->mayTrigger(
			policy: $found['policy'],
			meetingId: $this->context->resolveRelationId(value: $this->context->readMeetingReference(decision: $found['decision'])),
			chairUserId: $this->context->resolveChairUserId(objectService: $objectService, meeting: $found['meeting']),
			userId: $found['userId']
		);
		if ($allowed === false) {
			return [
				'status'  => Http::STATUS_FORBIDDEN,
				'message' => $this->translate(text: 'Only the chair or a role the urgency policy allows may open the expedited round.'),
			];
		}

		if (($found['decision']['isUrgent'] ?? false) !== true) {
			return ['status' => Http::STATUS_UNPROCESSABLE_ENTITY, 'message' => $this->translate(text: 'Only an urgent decision has an expedited round.')];
		}

		return null;
	}//end refusal()

	/**
	 * The requested deadline as whole hours within the policy's bounds, or null.
	 *
	 * @param array<string, mixed> $policy The urgency policy.
	 * @param mixed                $hours  The deadline as requested.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/urgent-decision-procedure/spec.md#requirement-req-003-expedited-variant-b--written-round-with-an-hours-based-response-deadline
	 */
	private static function deadlineHours(array $policy, mixed $hours): ?int {
		if (self::isWholeNumber(hours: $hours) === false) {
			return null;
		}

		$bounds = self::bounds(policy: $policy);
		$hours  = (int)$hours;
		if ($hours < $bounds['min'] || $hours > $bounds['max']) {
			return null;
		}

		return $hours;
	}//end deadlineHours()

	/**
	 * Whether a deadline is a whole number of hours: an int or a digits-only string.
	 *
	 * @param mixed $hours The posted deadline.
	 *
	 * @return bool True when it is.
	 */
	private static function isWholeNumber(mixed $hours): bool {
		return is_int($hours) === true || (is_string($hours) === true && preg_match('/^\d+$/', $hours) === 1);
	}//end isWholeNumber()

	/**
	 * The decisive stage the round belongs to: the first one not yet decided or skipped.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $decisionId    The decision.
	 *
	 * @return array<string, mixed>|null
	 */
	private function decisiveStage(object $objectService, string $decisionId): ?array {
		$result = $objectService->findAll(['filters' => ['register' => 'decidiq', 'schema' => 'decision-stage', 'decision' => $decisionId]]);

		$found = null;
		foreach (self::resultsOf(result: $result) as $item) {
			$stage = self::rowOf(item: $item);
			if (self::isOpenDecisive(stage: $stage) === true && self::precedes(stage: $stage, found: $found) === true) {
				$found = $stage;
			}
		}

		return $found;
	}//end decisiveStage()

	/**
	 * The rows of a findAll() answer, paged (`results`) or plain.
	 *
	 * @param mixed $result The answer.
	 *
	 * @return array<mixed> The rows.
	 */
	private static function resultsOf(mixed $result): array {
		if (is_array($result) === true && isset($result['results']) === true) {
			return (array)$result['results'];
		}

		return (array)$result;
	}//end resultsOf()

	/**
	 * A findAll() item as an array, whether it came back as an entity or a row.
	 *
	 * @param mixed $item The item.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowOf(mixed $item): array {
		if (is_object($item) === true && method_exists($item, 'jsonSerialize') === true) {
			return (array)$item->jsonSerialize();
		}

		return (array)$item;
	}//end rowOf()

	/**
	 * Whether a stage comes before the current pick (or there is no pick yet).
	 *
	 * @param array<string, mixed>      $stage The candidate.
	 * @param array<string, mixed>|null $found The current pick.
	 *
	 * @return bool True when the candidate has the lower sequence.
	 */
	private static function precedes(array $stage, ?array $found): bool {
		return $found === null || (int)($stage['sequence'] ?? 0) < (int)($found['sequence'] ?? 0);
	}//end precedes()

	/**
	 * Whether a stage is decisive and can still take a round.
	 *
	 * @param array<string, mixed> $stage The stage.
	 *
	 * @return bool
	 */
	private static function isOpenDecisive(array $stage): bool {
		return ($stage['stageType'] ?? '') === 'decisive'
			&& in_array((string)($stage['status'] ?? 'pending'), self::TERMINAL_STAGE_STATES, true) === false;
	}//end isOpenDecisive()

	/**
	 * The policy's response-deadline bounds.
	 *
	 * @param array<string, mixed> $policy The urgency policy (validated on save).
	 *
	 * @return array{min: int, max: int}
	 */
	private static function bounds(array $policy): array {
		$bounds = (array)($policy['responseDeadlineHours'] ?? []);
		return ['min' => (int)($bounds['min'] ?? 0), 'max' => (int)($bounds['max'] ?? 0)];
	}//end bounds()

	/**
	 * The refusal that names the bounds.
	 *
	 * @param array{min: int, max: int} $bounds The bounds.
	 *
	 * @return string
	 */
	private static function boundsMessage(array $bounds): string {
		return sprintf('responseDeadlineHours must be a whole number of hours between %d and %d.', $bounds['min'], $bounds['max']);
	}//end boundsMessage()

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
