<?php

/**
 * Decidiq Proposal Tally Write Scope
 *
 * Marks the saves through which Decidiq's own services write a budget
 * proposal's tally (`votesFor`, `votesAgainst`) or review outcome (`status`).
 * Those saves run in the caller's request through the same
 * `ObjectService::saveObject()` path as an object-API write, so an
 * `ObjectUpdatingEvent` guard cannot tell them apart by themselves; the
 * services enter this scope around the save and
 * `BudgetProposalTallyGuardListener` lets a tally change through only inside it.
 *
 * The depth is process-wide (static) on purpose: the services and the
 * listener are resolved independently from the container, and the scope must
 * hold whichever instances they get (the depth is static, the methods are not). `run()` always leaves the scope again,
 * also when the save throws, so a long-running worker never keeps it open.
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
 * @spec openspec/specs/citizen-participation/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * A request-scoped marker for the trusted budget-proposal tally writes.
 *
 * @spec openspec/specs/citizen-participation/spec.md
 */
final class ProposalTallyWriteScope {

	/**
	 * How many trusted tally writes are running in this process.
	 *
	 * @var integer
	 */
	private static int $depth = 0;

	/**
	 * Run a trusted tally write inside the scope.
	 *
	 * @param callable $write The save to run.
	 *
	 * @return mixed What the save returned.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function run(callable $write): mixed {
		self::$depth++;
		try {
			return $write();
		} finally {
			self::$depth--;
		}

	}//end run()

	/**
	 * Save a budget proposal as a trusted tally write.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $proposal      The proposal to save.
	 *
	 * @return mixed What the save returned.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public static function saveProposal(object $objectService, array $proposal): mixed {
		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'budget-proposal'));
		return (new self())->run(write: fn (): mixed => $objectService->saveObject(object: $proposal, options: $options));
	}//end saveProposal()

	/**
	 * Whether a trusted tally write is running right now.
	 *
	 * @return bool True inside run().
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function isOpen(): bool {
		return self::$depth > 0;

	}//end isOpen()
}//end class
