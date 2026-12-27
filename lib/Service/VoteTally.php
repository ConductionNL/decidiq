<?php

/**
 * Decidiq Vote Tally
 *
 * The weighted for, against and abstain counts a result is computed from.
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
 * @spec openspec/specs/voting-system/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Weighted counts of one voting round.
 *
 * @spec openspec/specs/voting-system/spec.md
 */
final class VoteTally {
	/**
	 * Weighted abstentions.
	 *
	 * @var int
	 */
	public int $abstentions = 0;

	/**
	 * How many members could vote when the round opened; 0 when unknown.
	 *
	 * @var int
	 */
	public int $eligibleVoters = 0;

	/**
	 * Describe one tally; the abstentions are set beside it.
	 *
	 * @param int $votesFor     Weighted for-votes
	 * @param int $votesAgainst Weighted against-votes
	 */
	public function __construct(
		public readonly int $votesFor,
		public readonly int $votesAgainst,
	) {
	}//end __construct()

	/**
	 * Every vote cast, abstentions included.
	 *
	 * @return int The total
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function total(): int {
		return ($this->votesFor + $this->votesAgainst + $this->abstentions);
	}//end total()

	/**
	 * The calculation base: for plus against, or every vote when abstentions count.
	 *
	 * @param string $abstentionHandling The effective abstention mode ('exclude' or 'count')
	 *
	 * @return int The base
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function base(string $abstentionHandling): int {
		if ($abstentionHandling === 'count') {
			return $this->total();
		}

		return ($this->votesFor + $this->votesAgainst);
	}//end base()

	/**
	 * The base a threshold counts against: the round's eligible voters for an
	 * absolute majority (REQ-MSM-003), else base() under the abstention mode.
	 *
	 * @param EffectiveVoteRules $rules The effective rules
	 *
	 * @return int The base; 0 when an absolute majority has no known electorate
	 *
	 * @spec openspec/specs/motion-status-management/spec.md#requirement-req-msm-003-majority-rule-is-configurable-per-governancebody
	 */
	public function baseUnder(EffectiveVoteRules $rules): int {
		if ($rules->threshold === 'absolute-majority') {
			return max(0, $this->eligibleVoters);
		}

		return $this->base(abstentionHandling: $rules->abstentionHandling);
	}//end baseUnder()
}//end class
