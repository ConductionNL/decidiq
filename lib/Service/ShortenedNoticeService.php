<?php

/**
 * Shortened Notice Service
 *
 * The deviation an emergency convocation records when it is sent below the
 * body's regular notice period: only for an `extraordinary` meeting, only
 * for a body with an urgency policy, never below that policy's
 * minimumNoticeFloorHours, and always with a reason (by default the urgency
 * reason of the urgent decision on that meeting).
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
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/meeting-management/spec.md#requirement-shortened-notice-deviation-recording-for-emergency-convocations
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Decidiq\Kernel\Contracts\ProcessTemplateServiceInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use Throwable;

/**
 * Checks and builds the shortened-notice deviation of an emergency convocation.
 *
 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/meeting-management/spec.md#requirement-shortened-notice-deviation-recording-for-emergency-convocations
 */
class ShortenedNoticeService {
	use TranslatesText;


	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface          $objectService The urgent decisions on the meeting.
	 * @param ProcessTemplateServiceInterface $templates     The body's urgency policy.
	 * @param ITimeFactory                    $timeFactory   The send time.
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ProcessTemplateServiceInterface $templates,
		private readonly ITimeFactory $timeFactory,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * The deviation fields to store with the convocation.
	 *
	 * @param string               $meetingId The meeting.
	 * @param array<string, mixed> $meeting   The meeting as stored.
	 * @param string               $reason    The deviation reason given; empty for the urgency reason.
	 *
	 * @return array{shortenedNotice: true, actualNoticeHours: int, noticeDeviationReason: string}
	 *
	 * @throws InvalidArgumentException When the deviation is not allowed; nothing is sent then.
	 *
	 * @spec openspec/changes/archive/2026-11-20-urgent-decision-procedure/specs/meeting-management/spec.md#requirement-shortened-notice-deviation-recording-for-emergency-convocations
	 */
	public function deviationFor(string $meetingId, array $meeting, string $reason): array {
		$policy = $this->urgencyPolicyFor(meeting: $meeting);
		$hours  = $this->allowedNoticeHours(meeting: $meeting, policy: $policy);

		return [
			'shortenedNotice' => true,
			'actualNoticeHours' => $hours,
			'noticeDeviationReason' => $this->deviationReason(meetingId: $meetingId, reason: $reason),
		];
	}//end deviationFor()

	/**
	 * The urgency policy of an extraordinary meeting's body.
	 *
	 * @param array<string, mixed> $meeting The meeting as stored.
	 *
	 * @return array<string, mixed> The policy.
	 *
	 * @throws InvalidArgumentException When the meeting is not extraordinary or its body has no urgent procedure.
	 */
	private function urgencyPolicyFor(array $meeting): array {
		if (($meeting['meetingType'] ?? '') !== 'extraordinary') {
			throw new InvalidArgumentException($this->translate(text: 'Only an extraordinary meeting can be convened at shortened notice.'));
		}

		$policy = $this->policyOfBody(body: ($meeting['governanceBody'] ?? null));
		if ($policy === null) {
			throw new InvalidArgumentException(
				$this->translate(text: 'The urgent procedure is not configured for this body, so its notice cannot be shortened.')
			);
		}

		return $policy;
	}//end urgencyPolicyFor()

	/**
	 * The urgency policy configured for a body, or null.
	 *
	 * @param mixed $body The meeting's governance body reference.
	 *
	 * @return array<string, mixed>|null
	 */
	private function policyOfBody(mixed $body): ?array {
		if (is_string($body) === false || $body === '') {
			return null;
		}

		return $this->templates->resolveUrgencyPolicyForBody(governanceBodyId: $body);
	}//end policyOfBody()

	/**
	 * The notice the meeting gets, in whole hours, when the policy's floor allows it.
	 *
	 * @param array<string, mixed> $meeting The meeting as stored.
	 * @param array<string, mixed> $policy  The body's urgency policy.
	 *
	 * @return int The notice hours.
	 *
	 * @throws InvalidArgumentException When the notice is shorter than the floor or the meeting has no start.
	 */
	private function allowedNoticeHours(array $meeting, array $policy): int {
		$hours = $this->hoursUntil(meeting: $meeting);
		$floor = (int)($policy['minimumNoticeFloorHours'] ?? 0);
		if ($hours === null || $hours < $floor) {
			throw new InvalidArgumentException(sprintf('The convocation was not sent: the notice may not be shorter than %d hours.', $floor));
		}

		return $hours;
	}//end allowedNoticeHours()

	/**
	 * The deviation reason: the one given, else the urgency reason recorded on the meeting.
	 *
	 * @param string $meetingId The meeting.
	 * @param string $reason    The deviation reason given; empty for the urgency reason.
	 *
	 * @return string The reason.
	 *
	 * @throws InvalidArgumentException When there is no reason at all.
	 */
	private function deviationReason(string $meetingId, string $reason): string {
		$reason = trim($reason);
		if ($reason === '') {
			$reason = $this->urgencyReasonOn(meetingId: $meetingId);
		}

		if ($reason === '') {
			throw new InvalidArgumentException('noticeDeviationReason is required for a shortened notice.');
		}

		return $reason;
	}//end deviationReason()

	/**
	 * Whole hours from now until the meeting starts, or null without a start.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return int|null
	 */
	private function hoursUntil(array $meeting): ?int {
		$start = (string)($meeting['scheduledDate'] ?? '');
		if ($start === '') {
			return null;
		}

		try {
			$startsAt = new DateTimeImmutable($start);
		} catch (Throwable) {
			return null;
		}

		return intdiv(($startsAt->getTimestamp() - $this->timeFactory->getDateTime()->getTimestamp()), 3600);
	}//end hoursUntil()

	/**
	 * The urgency reason of the first urgent decision on the meeting, or ''.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return string
	 */
	private function urgencyReasonOn(string $meetingId): string {
		try {
			$decisions = $this->objectService->findAll(
				['filters' => ['register' => 'decidiq', 'schema' => 'decision', 'meeting' => $meetingId, 'isUrgent' => true]]
			);
		} catch (Throwable) {
			return '';
		}

		foreach ($decisions as $decision) {
			$reason = self::reasonOf(decision: $decision);
			if ($reason !== '') {
				return $reason;
			}
		}

		return '';
	}//end urgencyReasonOn()

	/**
	 * The urgency reason of one decision row or entity, trimmed; '' when it has none.
	 *
	 * @param mixed $decision The decision row or entity.
	 *
	 * @return string The reason.
	 */
	private static function reasonOf(mixed $decision): string {
		$row = $decision;
		if (is_object($decision) === true && method_exists($decision, 'jsonSerialize') === true) {
			$row = $decision->jsonSerialize();
		}

		return trim((string)(((array)$row)['urgencyReason'] ?? ''));
	}//end reasonOf()
}//end class
