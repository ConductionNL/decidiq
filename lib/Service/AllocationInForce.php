<?php

/**
 * Decidiq: when one delegation grants anything.
 *
 * The rules a delegation (`authority-delegation`) must meet to grant an act,
 * in one place, so every answer the delegatie- en mandaatregister gives
 * another app judges a row the same way: the delegated authority check
 * (REQ-DMR-009), the authorities an account holds (REQ-DMR-011) and the
 * holders of an act (REQ-DMR-012).
 *
 * 🔴 EVERY UNCERTAIN ANSWER IS "NO". An empty `acts` list covers no act, an
 * unreadable date covers nothing, and an ondermandaat whose parent cannot be
 * read, does not permit ondermandaat or is not in force covers nothing.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/tasks.md#1-one-rule-for-a-delegation-in-force
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use Exception;
use Throwable;

/**
 * Judges one delegation row: does it cover an act, is it in force, is an amount within it.
 *
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/tasks.md#1-one-rule-for-a-delegation-in-force
 */
final class AllocationInForce {

	/**
	 * The one status under which a delegation grants anything.
	 */
	public const STATUS_EFFECTIVE = 'effective';

	/**
	 * How far up an ondermandaat chain the walk goes before it gives up.
	 */
	private const MAX_CHAIN_DEPTH = 10;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectStore $store Reads the parent delegations.
	 */
	public function __construct(
		private readonly RegisterObjectStore $store,
	) {
	}//end __construct()

	/**
	 * The acts a row covers; an empty or unreadable list covers none.
	 *
	 * @param array<string, mixed> $row The delegation.
	 *
	 * @return array<int, string> The act keys.
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/tasks.md#1-one-rule-for-a-delegation-in-force
	 */
	public function acts(array $row): array {
		$acts = ($row['acts'] ?? []);
		if (is_array($acts) === false) {
			return [];
		}

		$out = [];
		foreach ($acts as $act) {
			if (is_string($act) === true && trim($act) !== '') {
				$out[] = trim($act);
			}
		}

		return array_values(array_unique($out));
	}//end acts()

	/**
	 * Whether the row lists the act.
	 *
	 * @param array<string, mixed> $row The delegation.
	 * @param string               $act The act key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/tasks.md#1-one-rule-for-a-delegation-in-force
	 */
	public function coversAct(array $row, string $act): bool {
		$acts = ($row['acts'] ?? []);

		return is_array($acts) === true && in_array($act, $acts, true) === true;
	}//end coversAct()

	/**
	 * Whether the row, and every parent it is an ondermandaat of, is in force.
	 *
	 * Walks at most MAX_CHAIN_DEPTH parents up; a longer chain (or a cycle)
	 * covers nothing.
	 *
	 * @param array<string, mixed> $row    The delegation.
	 * @param DateTimeImmutable    $moment The moment.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/tasks.md#1-one-rule-for-a-delegation-in-force
	 */
	public function inForce(array $row, DateTimeImmutable $moment): bool {
		$current = $row;
		for ($depth = 0; $depth <= self::MAX_CHAIN_DEPTH; $depth++) {
			if ($this->rowInForce(row: $current, moment: $moment) === false) {
				return false;
			}

			$parentId = trim((string)($current['parentAllocation'] ?? ''));
			if ($parentId === '') {
				return true;
			}

			$current = $this->permittingParent(parentId: $parentId);
		}

		return false;
	}//end inForce()

	/**
	 * Whether the amount stays within the row's financial ceiling.
	 *
	 * An act without an amount has nothing to exceed; a row without a ceiling
	 * has no limit.
	 *
	 * @param array<string, mixed> $row    The delegation.
	 * @param float|null           $amount The amount in euro.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/tasks.md#1-one-rule-for-a-delegation-in-force
	 */
	public function withinCeiling(array $row, ?float $amount): bool {
		$ceiling = ($row['financialCeiling'] ?? null);
		if ($amount === null || is_numeric($ceiling) === false) {
			return true;
		}

		return $amount <= (float)$ceiling;
	}//end withinCeiling()

	/**
	 * The row's id as a reference holds it.
	 *
	 * @param array<string, mixed> $row The delegation.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/tasks.md#1-one-rule-for-a-delegation-in-force
	 */
	public function idOf(array $row): string {
		return (string)($row['id'] ?? $row['uuid'] ?? '');
	}//end idOf()

	/**
	 * Whether the row itself is effective and inside its validity window.
	 *
	 * @param array<string, mixed> $row    The delegation.
	 * @param DateTimeImmutable    $moment The moment.
	 *
	 * @return bool
	 */
	private function rowInForce(array $row, DateTimeImmutable $moment): bool {
		return (string)($row['status'] ?? '') === self::STATUS_EFFECTIVE
			&& $this->withinWindow(row: $row, moment: $moment) === true;
	}//end rowInForce()

	/**
	 * The parent delegation when it can be read and permits an ondermandaat.
	 *
	 * Anything else yields an empty row, which carries no status and so is
	 * never in force.
	 *
	 * @param string $parentId The parent's uuid.
	 *
	 * @return array<string, mixed> The parent, or [] when it covers nothing.
	 */
	private function permittingParent(string $parentId): array {
		try {
			$parent = (new AuthorityDelegationRows(store: $this->store))->find(uuid: $parentId);
		} catch (Throwable) {
			return [];
		}

		if ($parent === null || ($parent['subMandatePermitted'] ?? false) !== true) {
			return [];
		}

		return $parent;
	}//end permittingParent()

	/**
	 * Whether the moment lies inside the row's validity window.
	 *
	 * A date that cannot be read covers nothing.
	 *
	 * @param array<string, mixed> $row    The delegation.
	 * @param DateTimeImmutable    $moment The moment.
	 *
	 * @return bool
	 */
	private function withinWindow(array $row, DateTimeImmutable $moment): bool {
		$day  = $moment->format('Y-m-d');
		$from = trim((string)($row['validFrom'] ?? ''));
		$to   = trim((string)($row['validTo'] ?? ''));

		try {
			return $this->startedBy(from: $from, day: $day) === true && $this->runsUntil(to: $to, day: $day) === true;
		} catch (Throwable) {
			return false;
		}
	}//end withinWindow()

	/**
	 * Whether an open or readable start date lies on or before the day.
	 *
	 * @param string $from The row's validFrom, trimmed.
	 * @param string $day  The day as Y-m-d.
	 *
	 * @return bool
	 *
	 * @throws Exception When the date cannot be read.
	 */
	private function startedBy(string $from, string $day): bool {
		return $from === '' || (new DateTimeImmutable($from))->format('Y-m-d') <= $day;
	}//end startedBy()

	/**
	 * Whether an open or readable end date lies on or after the day.
	 *
	 * @param string $to  The row's validTo, trimmed.
	 * @param string $day The day as Y-m-d.
	 *
	 * @return bool
	 *
	 * @throws Exception When the date cannot be read.
	 */
	private function runsUntil(string $to, string $day): bool {
		return $to === '' || (new DateTimeImmutable($to))->format('Y-m-d') >= $day;
	}//end runsUntil()
}//end class
