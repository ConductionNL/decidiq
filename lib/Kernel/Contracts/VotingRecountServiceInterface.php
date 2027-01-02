<?php

/**
 * Contract of VotingRecountService
 *
 * The public surface of VotingRecountService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Decidiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Kernel\Contracts;

/**
 * Contract of VotingRecountService.
 *
 * @category Kernel
 * @package  OCA\Decidiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/decidiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface VotingRecountServiceInterface {

	/**
	 * Recount a closed round once and compare it with the stored counts.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array{disputed: bool, result: string, note: array<string, mixed>} The outcome of the recount
	 *
	 * @throws \InvalidArgumentException When the round is open or cannot be recounted
	 * @throws \RuntimeException When the round is not found (message contains "not found"), or was already recounted (code 409)
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-001-chair-or-secretary-can-request-a-recount-after-votinground-closes
	 */
	public function recount(string $votingRoundId): array;

	/**
	 * Settle a disputed result with the chair's final result and counts.
	 *
	 * @param string              $votingRoundId The voting round UUID
	 * @param array<string,mixed> $final         finalResult and the corrected votesFor, votesAgainst and votesAbstain
	 * @param string              $actorName     Who settled it, for the activity entry
	 *
	 * @return array{result: string, votesFor: int, votesAgainst: int, votesAbstain: int} The settled round
	 *
	 * @throws \InvalidArgumentException When the round is not disputed or the final result is not valid
	 * @throws \RuntimeException When the round is not found (message contains "not found")
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-003-chair-or-secretary-can-resolve-a-disputed-result
	 */
	public function resolve(string $votingRoundId, array $final, string $actorName): array;
}//end interface
