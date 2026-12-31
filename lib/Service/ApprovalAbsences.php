<?php

/**
 * Approval Absences
 *
 * Who stands in for an approver who is away: read from the person's
 * notification preferences (an active absence with a delegate). A route sent
 * as a flow makes that delegate a candidate on the person's step task beside
 * the person (REQ-RAS-001, REQ-ARF-006).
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
 * @spec openspec/specs/decision-route/spec.md#requirement-req-ras-001-a-substitute-approves-while-someone-is-away
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the delegate of a person who is away.
 *
 * @spec openspec/specs/decision-route/spec.md#requirement-req-ras-001-a-substitute-approves-while-someone-is-away
 */
class ApprovalAbsences {
	/**
	 * Constructor.
	 *
	 * @param NotificationPreferenceService|null $preferences Holds each person's absence and delegate; null reads nobody as away.
	 * @param LoggerInterface|null               $logger      Logs an absence that could not be read.
	 */
	public function __construct(
		private readonly ?NotificationPreferenceService $preferences = null,
		private readonly ?LoggerInterface $logger = null,
	) {
	}//end __construct()

	/**
	 * Who stands in for a person who is away at a moment, or null.
	 *
	 * An unreadable preference is not an absence: the work waits on the person
	 * it names.
	 *
	 * @param string            $person The person the step names.
	 * @param DateTimeImmutable $now    The moment the absence must cover.
	 *
	 * @return string|null The delegate; null when the person is not away or names nobody else.
	 *
	 * @spec openspec/specs/decision-route/spec.md#requirement-req-ras-001-a-substitute-approves-while-someone-is-away
	 */
	public function absenceDelegateOf(string $person, DateTimeImmutable $now): ?string {
		$person = trim($person);
		if ($this->preferences === null || $person === '') {
			return null;
		}

		$delegate = $this->activeDelegateOf(person: $person, now: $now);
		if ($delegate === '') {
			return null;
		}

		return $delegate;
	}//end absenceDelegateOf()

	/**
	 * The delegate the person's active absence names, trimmed; '' when there
	 * is none, it names the person again, or the absence cannot be read
	 * (logged as a warning).
	 *
	 * @param string            $person The person the step names.
	 * @param DateTimeImmutable $now    The moment the absence must cover.
	 *
	 * @return string The delegate, or ''.
	 */
	private function activeDelegateOf(string $person, DateTimeImmutable $now): string {
		try {
			$delegate = $this->preferences?->getActiveDelegate(personId: $person, today: $now);
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Decidiq: could not read the absence of an approver',
				['actor' => $person, 'reason' => $e->getMessage()]
			);
			return '';
		}

		$delegate = trim((string)$delegate);
		if ($delegate === $person) {
			return '';
		}

		return $delegate;
	}//end activeDelegateOf()
}//end class
