<?php

/**
 * Decision Withdrawal Service
 *
 * A decision that has been taken can be withdrawn, and a withdrawal is an
 * APPEND. The original outcome is never cleared.
 *
 * WHY IT IS NOT AN EDIT OF THE OUTCOME
 * -------------------------------------
 * A decision that was granted and then withdrawn is a different fact from a
 * decision that was refused. Somebody acted on the grant in between. Setting
 * the outcome to something else loses that, and the record then cannot answer
 * the only question anybody asks afterwards: what were people entitled to rely
 * on, and until when.
 *
 * WHY THE ACTOR KIND IS REQUIRED
 * -------------------------------
 * A withdrawal by the deciding body and a withdrawal by the party who asked are
 * different acts with different consequences: one is the government changing
 * its mind, the other is somebody dropping their own request. A record that
 * does not say which is not a record.
 *
 * WHY A DECISION IN FLIGHT CAN BE WITHDRAWN TOO
 * ---------------------------------------------
 * The Decision lifecycle declares `withdrawn` reachable from every state
 * before `enacted`, draft included (decision-management: "Withdrawal never
 * demands an outcome"). A motion withdrawn before the vote has no outcome to
 * keep, so none is invented: the history entry records `outcomeAtWithdrawal`
 * as null. A taken decision keeps its outcome exactly as before.
 *
 * REACHABLE THROUGH decision#withdraw
 * -----------------------------------
 * POST /api/decisions/{decisionId}/withdraw (DecisionController::withdraw,
 * administrators only) → DecisionWithdrawFlow::withdraw(), which checks the
 * lifecycle edge, calls this class, persists the decision as `withdrawn` and
 * appends the hash-chained audit entry. The decision's Lifecycle widget offers
 * the action (#1380). readFrom() still has no caller.
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-005)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Withdraws a decision without losing what it decided.
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-005)
 *
 * @psalm-api Reached from DecisionWithdrawFlow, whose own entry is a routes.php controller psalm cannot see.
 */
final class DecisionWithdrawalService {
	/**
	 * The deciding body withdrew its own decision.
	 *
	 * @var string
	 */
	public const BY_BESTUURSORGAAN = 'bestuursorgaan';

	/**
	 * The party who asked withdrew their request.
	 *
	 * @var string
	 */
	public const BY_BELANGHEBBENDE = 'belanghebbende';

	/**
	 * Who a withdrawal may come from.
	 *
	 * @var array<int, string>
	 */
	public const ACTOR_KINDS = [self::BY_BESTUURSORGAAN, self::BY_BELANGHEBBENDE];

	/**
	 * Withdraw a decision.
	 *
	 * @param array<string, mixed> $decision The decision as stored.
	 * @param string $withdrawnBy Which kind of actor withdrew it.
	 * @param string $reason Why, written for the person who receives it.
	 * @param string $withdrawnAt When, as an ISO-8601 instant; now when empty.
	 *
	 * @return array<string, mixed> The decision, withdrawn, with its outcome intact.
	 *
	 * @throws InvalidArgumentException When the actor kind is missing or unknown, or the decision is already withdrawn.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-005)
	 */
	public function withdraw(
		array $decision,
		string $withdrawnBy,
		string $reason = '',
		string $withdrawnAt = '',
	): array {
		self::assertWithdrawable(decision: $decision, withdrawnBy: $withdrawnBy);

		$when = $withdrawnAt;
		if ($when === '') {
			$when = (new DateTimeImmutable())->format(DateTimeImmutable::ATOM);
		}

		// Deliberately NOT touching `outcome`. What was decided stays readable
		// beside the withdrawal, because somebody relied on it in between.
		$decision['withdrawn'] = true;
		$decision['withdrawnAt'] = $when;
		$decision['withdrawnBy'] = $withdrawnBy;
		$decision['withdrawnReason'] = trim($reason);

		$decision['history'] = self::withEvent(
			history: ($decision['history'] ?? []),
			event: [
				'event' => 'withdrawn',
				'at' => $when,
				'by' => $withdrawnBy,
				'reason' => trim($reason),
				'outcomeAtWithdrawal' => self::outcomeAtWithdrawal(decision: $decision),
			]
		);

		return $decision;
	}//end withdraw()

	/**
	 * Refuse a withdrawal that does not say who withdrew, or of a decision
	 * that is already withdrawn.
	 *
	 * @param array<string, mixed> $decision    The decision.
	 * @param string               $withdrawnBy One of self::ACTOR_KINDS.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the actor kind is unknown or the decision is already withdrawn.
	 */
	private static function assertWithdrawable(array $decision, string $withdrawnBy): void {
		if (in_array($withdrawnBy, self::ACTOR_KINDS, true) === false) {
			throw new InvalidArgumentException(
				sprintf(
					'A withdrawal has to say who withdrew it: %s. The two are different acts with different consequences.',
					implode(' or ', self::ACTOR_KINDS)
				)
			);
		}

		if (($decision['withdrawn'] ?? false) === true) {
			throw new InvalidArgumentException('This decision has already been withdrawn.');
		}
	}//end assertWithdrawable()

	/**
	 * The outcome the decision had when it was withdrawn.
	 *
	 * A decision still in flight has no outcome; it is withdrawn without
	 * acquiring one (null), never with a placeholder.
	 *
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return string|null
	 */
	private static function outcomeAtWithdrawal(array $decision): ?string {
		$outcome = (string)($decision['outcome'] ?? '');
		if ($outcome === '') {
			return null;
		}

		return $outcome;
	}//end outcomeAtWithdrawal()

	/**
	 * A decision's history with one event appended; a history that is not a
	 * list starts over.
	 *
	 * @param mixed                $history The stored history.
	 * @param array<string, mixed> $event   The event to append.
	 *
	 * @return array<int, mixed>
	 */
	private static function withEvent(mixed $history, array $event): array {
		if (is_array($history) === false) {
			$history = [];
		}

		$history[] = $event;
		return $history;
	}//end withEvent()

	/**
	 * How a withdrawn decision reads: withdrawn, by whom, and still showing what
	 * it originally decided.
	 *
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return array<string, mixed> The projection.
	 *
	 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-005)
	 */
	public function readFrom(array $decision): array {
		return [
			'outcome' => (string)($decision['outcome'] ?? ''),
			'withdrawn' => (($decision['withdrawn'] ?? false) === true),
			'withdrawnBy' => (string)($decision['withdrawnBy'] ?? ''),
			'withdrawnAt' => (string)($decision['withdrawnAt'] ?? ''),
			'withdrawnReason' => (string)($decision['withdrawnReason'] ?? ''),
		];
	}//end readFrom()
}//end class
