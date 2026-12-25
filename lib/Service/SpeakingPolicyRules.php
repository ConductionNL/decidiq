<?php

/**
 * Speaking Policy Rules
 *
 * What a body's speaking policy says about a meeting: which body applies,
 * whether it offers speaking rights, the registration deadline, the default
 * speaking time and the next free place in the order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use Exception;
use OCA\Decidiq\Exception\SpeakingRequestRefusedException;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * Policy lookups and rules used by SpeakingRequestService.
 */
class SpeakingPolicyRules {
	use TranslatesText;


	private const REGISTER = 'decidiq';

	private const SCHEMA = 'speaking-request';

	private const POLICY = 'speaking-policy';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object facade.
	 * @param ITimeFactory           $time          The clock.
	 * @param IL10N|null             $l10n          Translates the refusals; null keeps the English source.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ITimeFactory $time,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * The body whose policy applies: the meeting's own, never one the caller names instead.
	 *
	 * @param array<string, mixed> $meeting  The meeting.
	 * @param string               $supplied The body the caller named, if any.
	 *
	 * @return string
	 *
	 * @throws SpeakingRequestRefusedException When no body is known or the caller names another.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
	 */
	public function bodyOf(array $meeting, string $supplied): string {
		$own = trim((string)($meeting['governanceBody'] ?? ''));
		if ($own !== '' && $supplied !== '' && $own !== $supplied) {
			throw new SpeakingRequestRefusedException(message: $this->translate(text: 'The meeting belongs to another body.'), status: 400);
		}

		$body = $this->chosenBody(own: $own, supplied: $supplied);
		if ($body === '') {
			throw new SpeakingRequestRefusedException(
				message: $this->translate(text: 'A speaking request needs the body whose meeting it is.'),
				status: 400
			);
		}

		return $body;
	}//end bodyOf()

	/**
	 * The meeting's own body when it has one, else the supplied one.
	 *
	 * @param string $own      The body on the meeting.
	 * @param string $supplied The body the caller named.
	 *
	 * @return string The body, empty when neither is known.
	 */
	private function chosenBody(string $own, string $supplied): string {
		if ($own !== '') {
			return $own;
		}

		return $supplied;
	}//end chosenBody()

	/**
	 * The body's speaking policy when it offers speaking rights.
	 *
	 * @param string $bodyId The body.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws SpeakingRequestRefusedException When the body has no policy or does not offer speaking rights.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
	 */
	public function policyOf(string $bodyId): array {
		$policy = $this->findPolicy(bodyId: $bodyId);
		if ($policy === null || ($policy['enabled'] ?? false) !== true) {
			throw new SpeakingRequestRefusedException(
				message: 'This body does not offer the public a chance to speak at its meetings.',
				status: 409
			);
		}

		return $policy;
	}//end policyOf()

	/**
	 * The body's speaking policy, enabled or not.
	 *
	 * @param string $bodyId The body.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
	 */
	public function findPolicy(string $bodyId): ?array {
		if ($bodyId === '') {
			return null;
		}

		$rows = $this->objectService->findAll(
			config: ['filters' => ['register' => self::REGISTER, 'schema' => self::POLICY, 'governanceBody' => $bodyId], 'limit' => 1],
			_rbac: false,
			_multitenancy: false
		);
		if ($rows === []) {
			return null;
		}

		$policy = $rows[0]->jsonSerialize();
		unset($policy['@self']);
		return $policy;
	}//end findPolicy()

	/**
	 * Whether the registration deadline (meeting start minus the policy's hours) has passed.
	 *
	 * A meeting without a start date has no deadline yet.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 * @param array<string, mixed> $policy  The speaking policy.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
	 */
	public function deadlinePassed(array $meeting, array $policy): bool {
		$start = trim((string)($meeting['scheduledDate'] ?? ''));
		if ($start === '') {
			return false;
		}

		try {
			$deadline = (new DateTimeImmutable($start))->modify(sprintf('-%d hours', $this->deadlineHours(policy: $policy)));
		} catch (Exception $e) {
			return false;
		}

		return $this->time->getTime() > $deadline->getTimestamp();
	}//end deadlinePassed()

	/**
	 * The policy's registration deadline in hours before the meeting.
	 *
	 * @param array<string, mixed> $policy The speaking policy.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
	 */
	public function deadlineHours(array $policy): int {
		return max(0, (int)($policy['registrationDeadlineHours'] ?? 24));
	}//end deadlineHours()

	/**
	 * The policy's default speaking time.
	 *
	 * @param array<string, mixed>|null $policy The speaking policy.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
	 */
	public function defaultMinutes(?array $policy): int {
		return max(1, (int)(($policy ?? [])['defaultSpeakingMinutes'] ?? 5));
	}//end defaultMinutes()

	/**
	 * The next free place among the approved speakers on the same item, or meeting.
	 *
	 * @param array<string, mixed> $request The request being approved.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
	 */
	public function nextPosition(array $request): int {
		$filters = ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'meeting' => (string)$request['meeting']];
		if (isset($request['agendaItem']) === true && $request['agendaItem'] !== '') {
			$filters['agendaItem'] = (string)$request['agendaItem'];
		}

		$highest = 0;
		foreach ($this->objectService->findAll(config: ['filters' => $filters], _rbac: false, _multitenancy: false) as $row) {
			$other = $row->jsonSerialize();
			if (in_array(($other['lifecycle'] ?? ''), ['approved', 'spoke', 'no-show'], true) === true) {
				$highest = max($highest, (int)($other['position'] ?? 0));
			}
		}

		return $highest + 1;
	}//end nextPosition()
}//end class
