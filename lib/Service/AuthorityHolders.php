<?php

/**
 * Decidiq: who holds which authority.
 *
 * Two answers of the delegatie- en mandaatregister for another app, beside
 * the delegated authority check (REQ-DMR-009): the authorities an account
 * holds (REQ-DMR-011), and the accounts and groups that hold an authority for
 * an act (REQ-DMR-012). dossiq used to keep a mandate matrix of its own for
 * both (its `Mandaat*` classes); it asks here instead, in-process, as it asks
 * the check.
 *
 * A row is judged by {@see AllocationInForce}, the same rules the check
 * applies, so the three answers never disagree about one delegation.
 *
 * 🔑 DECIDIQ ANSWERS, THE ASKING APP ENFORCES (REQ-DMR-006 stands). An
 * unreadable register says so (`readable` false); it is never an empty list
 * that an asking app could read as "nobody holds anything".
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
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCP\IGroupManager;
use Throwable;

/**
 * Lists the authorities an account holds and the holders of an act.
 *
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
 */
class AuthorityHolders {

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectStore $store  Reads the delegations.
	 * @param IGroupManager       $groups Answers group membership for delegateGroup.
	 */
	public function __construct(
		private readonly RegisterObjectStore $store,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The in-force delegations that name the account (REQ-DMR-011).
	 *
	 * A delegation without acts is left out: it covers no act.
	 *
	 * @param string                 $actor  The Nextcloud account.
	 * @param DateTimeImmutable|null $moment The moment; now when null.
	 *
	 * @return array{readable: bool, authorities: array<int, array<string, mixed>>} Each authority:
	 *         allocation, acts, financialCeiling (float|null), validTo and delegateGroup (string|null).
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
	 */
	public function heldBy(string $actor, ?DateTimeImmutable $moment=null): array {
		$actor = trim($actor);
		$rows  = $this->effectiveRows();
		if ($rows === null) {
			return ['readable' => false, 'authorities' => []];
		}

		if ($actor === '') {
			return ['readable' => true, 'authorities' => []];
		}

		$moment = ($moment ?? new DateTimeImmutable());
		$rules  = new AllocationInForce(store: $this->store);
		$naming = new DelegatedAuthorityCheck(store: $this->store, groups: $this->groups);
		$held   = [];
		foreach ($rows as $row) {
			$acts = $rules->acts(row: $row);
			if ($acts === [] || $naming->namesActor(row: $row, actor: $actor) === false) {
				continue;
			}

			if ($rules->inForce(row: $row, moment: $moment) === true) {
				$held[] = $this->describe(row: $row, acts: $acts, rules: $rules);
			}
		}

		return ['readable' => true, 'authorities' => $held];
	}//end heldBy()

	/**
	 * The accounts, groups and delegations that cover the act (REQ-DMR-012).
	 *
	 * @param string                 $act    The act key.
	 * @param float|null             $amount The amount in euro, or null when the act has none.
	 * @param DateTimeImmutable|null $moment The moment; now when null.
	 *
	 * @return array{readable: bool, users: array<int, string>, groups: array<int, string>, allocations: array<int, string>}
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
	 */
	public function holdersOf(string $act, ?float $amount=null, ?DateTimeImmutable $moment=null): array {
		$act    = trim($act);
		$answer = ['readable' => true, 'users' => [], 'groups' => [], 'allocations' => []];
		$rows   = $this->effectiveRows();
		if ($rows === null) {
			return ['readable' => false] + $answer;
		}

		$moment = ($moment ?? new DateTimeImmutable());
		$rules  = new AllocationInForce(store: $this->store);
		foreach ($rows as $row) {
			if ($act === '' || $this->holds(row: $row, act: $act, amount: $amount, moment: $moment, rules: $rules) === false) {
				continue;
			}

			$answer = $this->addHolder(answer: $answer, row: $row, rules: $rules);
		}

		return $answer;
	}//end holdersOf()

	/**
	 * Whether a row covers the act within its ceiling and is in force.
	 *
	 * @param array<string, mixed> $row    The delegation.
	 * @param string               $act    The act key.
	 * @param float|null           $amount The amount in euro.
	 * @param DateTimeImmutable    $moment The moment.
	 * @param AllocationInForce    $rules  The row rules.
	 *
	 * @return bool
	 */
	private function holds(array $row, string $act, ?float $amount, DateTimeImmutable $moment, AllocationInForce $rules): bool {
		return $rules->coversAct(row: $row, act: $act) === true
			&& $rules->withinCeiling(row: $row, amount: $amount) === true
			&& $rules->inForce(row: $row, moment: $moment) === true;
	}//end holds()

	/**
	 * The answer with the row's account, group and id added, each once.
	 *
	 * @param array{readable: bool, users: array<int, string>, groups: array<int, string>, allocations: array<int, string>} $answer The answer so far.
	 * @param array<string, mixed>                                                                                          $row    The delegation.
	 * @param AllocationInForce                                                                                             $rules  The row rules.
	 *
	 * @return array{readable: bool, users: array<int, string>, groups: array<int, string>, allocations: array<int, string>}
	 */
	private function addHolder(array $answer, array $row, AllocationInForce $rules): array {
		$entries = [
			'users'       => trim((string)($row['delegateUser'] ?? '')),
			'groups'      => trim((string)($row['delegateGroup'] ?? '')),
			'allocations' => $rules->idOf(row: $row),
		];
		foreach ($entries as $key => $value) {
			if ($value !== '' && in_array($value, $answer[$key], true) === false) {
				$answer[$key][] = $value;
			}
		}

		return $answer;
	}//end addHolder()

	/**
	 * One held authority in the answer shape.
	 *
	 * @param array<string, mixed> $row   The delegation.
	 * @param array<int, string>   $acts  Its acts.
	 * @param AllocationInForce    $rules The row rules.
	 *
	 * @return array<string, mixed> allocation, acts, financialCeiling, validTo and delegateGroup.
	 */
	private function describe(array $row, array $acts, AllocationInForce $rules): array {
		$ceiling = null;
		if (is_numeric($row['financialCeiling'] ?? null) === true) {
			$ceiling = (float)$row['financialCeiling'];
		}

		return [
			'allocation'       => $rules->idOf(row: $row),
			'acts'             => $acts,
			'financialCeiling' => $ceiling,
			'validTo'          => $this->textOrNull(value: ($row['validTo'] ?? null)),
			'delegateGroup'    => $this->textOrNull(value: ($row['delegateGroup'] ?? null)),
		];
	}//end describe()

	/**
	 * The trimmed text, or null when it is empty.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 */
	private function textOrNull(mixed $value): ?string {
		$text = trim((string)$value);
		if ($text === '') {
			return null;
		}

		return $text;
	}//end textOrNull()

	/**
	 * The effective delegations, or null when the register cannot be read.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function effectiveRows(): ?array {
		try {
			return (new AuthorityDelegationRows(store: $this->store))->findAll(filters: ['status' => AllocationInForce::STATUS_EFFECTIVE]);
		} catch (Throwable) {
			return null;
		}
	}//end effectiveRows()
}//end class
