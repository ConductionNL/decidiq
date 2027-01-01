<?php

/**
 * A member's own answer on the written round open on a decision.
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
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Support\TranslatesText;
use OCP\IL10N;

/**
 * Reads, for one user, whether a decision has an open written round, whether
 * they are in its electorate, what they answered and when the round closes,
 * so the decision page can tell the member what to do during the round.
 *
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
 */
class WrittenRoundOwnAnswer {
	use TranslatesText;

	/**
	 * Constructor.
	 *
	 * @param WrittenRoundStore $store Reads rounds and answers.
	 * @param IL10N|null        $l10n  Translates the answer label.
	 */
	public function __construct(
		private readonly WrittenRoundStore $store,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * The user's answer state on the decision's open written round.
	 *
	 * @param string $decisionId The decision.
	 * @param string $userId     The Nextcloud user.
	 *
	 * @return array{open: bool, inElectorate: bool, answered: bool, answer: string|null, answerLabel: string|null, deadline: string|null}
	 *
	 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#scenario-req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
	 */
	public function stateFor(string $decisionId, string $userId): array {
		$state = ['open' => false, 'inElectorate' => false, 'answered' => false, 'answer' => null, 'answerLabel' => null, 'deadline' => null];
		$round = $this->openRound(decisionId: $decisionId);
		if ($round === null) {
			return $state;
		}

		$state['open']     = true;
		$state['deadline'] = (string)($round['votingDeadline'] ?? '');
		$membership        = self::membershipOf(round: $round, userId: $userId);
		if ($membership === null) {
			return $state;
		}

		$roundId = (string)$this->store->idOf(value: $round['id'] ?? null);

		return $this->withAnswer(state: $state, answer: $this->answerOf(roundId: $roundId, membership: $membership));
	}//end stateFor()

	/**
	 * The state of a member of the electorate, with their latest answer.
	 *
	 * @param array<string, mixed> $state  The state so far.
	 * @param string|null          $answer The member's latest answer, or null.
	 *
	 * @return array<string, mixed>
	 */
	private function withAnswer(array $state, ?string $answer): array {
		return [
			...$state,
			'inElectorate' => true,
			'answer' => $answer,
			'answered' => ($answer !== null),
			'answerLabel' => $this->labelOf(answer: $answer),
		];
	}//end withAnswer()

	/**
	 * The answer as the member reads it: For, Against or Abstain, translated.
	 *
	 * @param string|null $answer The stored answer value.
	 *
	 * @return string|null
	 */
	private function labelOf(?string $answer): ?string {
		return match ($answer) {
			null => null,
			'for' => $this->translate(text: 'For'),
			'against' => $this->translate(text: 'Against'),
			'abstain' => $this->translate(text: 'Abstain'),
			default => $answer,
		};
	}//end labelOf()

	/**
	 * The written round on the decision that has not closed, or null.
	 *
	 * @param string $decisionId The decision.
	 *
	 * @return array<string, mixed>|null
	 */
	private function openRound(string $decisionId): ?array {
		foreach ($this->store->findAll(schema: 'voting-round', filters: ['decision' => $decisionId]) as $round) {
			$written = (($round['procedure'] ?? '') === 'written');
			if ($written === true && in_array(($round['closedAt'] ?? null), [null, ''], true) === true) {
				return $round;
			}
		}

		return null;
	}//end openRound()

	/**
	 * The user's membership in the round's electorate, or null.
	 *
	 * @param array<string, mixed> $round  The round.
	 * @param string               $userId The Nextcloud user.
	 *
	 * @return string|null
	 */
	private static function membershipOf(array $round, string $userId): ?string {
		foreach ((array)($round['electorate'] ?? []) as $member) {
			if ($userId !== '' && (string)($member['userId'] ?? '') === $userId) {
				return (string)($member['membership'] ?? '');
			}
		}

		return null;
	}//end membershipOf()

	/**
	 * The latest answer of a membership on the round, or null.
	 *
	 * @param string $roundId    The round.
	 * @param string $membership The membership.
	 *
	 * @return string|null
	 */
	private function answerOf(string $roundId, string $membership): ?string {
		$latest = null;
		foreach ($this->store->findAll(schema: 'vote', filters: ['votingRound' => $roundId]) as $vote) {
			if ($this->store->idOf(value: ($vote['membership'] ?? null)) === $membership) {
				$latest = self::later(latest: $latest, vote: $vote);
			}
		}

		if ($latest === null) {
			return null;
		}

		return (string)($latest['value'] ?? '');
	}//end answerOf()

	/**
	 * The later cast of two votes; the first one seen wins a tie.
	 *
	 * @param array<string, mixed>|null $latest The latest vote so far, or null.
	 * @param array<string, mixed>      $vote   The next vote.
	 *
	 * @return array<string, mixed>
	 */
	private static function later(?array $latest, array $vote): array {
		if ($latest === null || strcmp((string)($vote['castAt'] ?? ''), (string)($latest['castAt'] ?? '')) > 0) {
			return $vote;
		}

		return $latest;
	}//end later()
}//end class
