<?php

/**
 * Decidiq: the append-only log of authority uses.
 *
 * Records that an account used a delegation or mandate for an act on a
 * subject (REQ-DMR-013), and lists those uses per subject and per delegation.
 * dossiq kept this log itself (`MandaatGebruikService`); it records here
 * instead, in-process, as it asks the delegated authority check.
 *
 * 🔴 A USE IS RECORDED ONLY WHEN THE CHECK AUTHORISES IT. The log never holds
 * a row the register would not have granted at that moment: `record()` asks
 * {@see DelegatedAuthorityCheck} first, writes the covering delegation's id
 * with the row, and writes nothing when the answer is no.
 *
 * APPEND-ONLY. The `authority-use` schema opens no write on the object API
 * (fragment 151); this class writes in system context after the check, and
 * offers no update or delete. The asking app decides who may read a list it
 * shows; this class reads in system context, as the asking app's audit trail.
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
use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use RuntimeException;
use Throwable;

/**
 * Writes and lists authority uses.
 *
 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
 */
class AuthorityUseLog {

	/**
	 * The schema the uses live on.
	 */
	public const SCHEMA = 'authority-use';

	/**
	 * The reason when the check authorised the use but the row could not be written.
	 */
	public const REASON_UNWRITABLE = 'log-unwritable';

	/**
	 * The register the uses live in.
	 */
	private const REGISTER = 'decidiq';

	/**
	 * Constructor.
	 *
	 * @param DelegatedAuthorityCheck $check         Decides whether the use is authorised.
	 * @param ObjectServiceInterface  $objectService OpenRegister's object facade.
	 */
	public function __construct(
		private readonly DelegatedAuthorityCheck $check,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Record one use, when the check authorises it.
	 *
	 * @param AuthorityUse $use The use.
	 *
	 * @return array{recorded: bool, reason: string, allocation: string|null, use: string|null}
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
	 */
	public function record(AuthorityUse $use): array {
		$moment = ($use->moment ?? new DateTimeImmutable());
		$answer = $this->check->check(actor: $use->actor, act: $use->act, amount: $use->amount, moment: $moment);
		if ($answer['authorised'] === false) {
			return ['recorded' => false, 'reason' => $answer['reason'], 'allocation' => null, 'use' => null];
		}

		$subject = trim($use->subject);
		if ($subject === '') {
			return ['recorded' => false, 'reason' => DelegatedAuthorityCheck::REASON_NO_ACT, 'allocation' => null, 'use' => null];
		}

		$subjectApp = null;
		if (trim($use->subjectApp) !== '') {
			$subjectApp = trim($use->subjectApp);
		}

		$row = [
			'actor'      => trim($use->actor),
			'act'        => trim($use->act),
			'subject'    => $subject,
			'subjectApp' => $subjectApp,
			'amount'     => $use->amount,
			'allocation' => $answer['allocation'],
			'usedAt'     => $moment->format(DateTimeInterface::ATOM),
		];

		try {
			$stored = (new SystemObjectStore())->write(objectService: $this->objectService, schema: self::SCHEMA, object: $row, uuid: null);
		} catch (Throwable) {
			return ['recorded' => false, 'reason' => self::REASON_UNWRITABLE, 'allocation' => $answer['allocation'], 'use' => null];
		}

		return ['recorded' => true, 'reason' => $answer['reason'], 'allocation' => $answer['allocation'], 'use' => (string)$stored['id']];
	}//end record()

	/**
	 * The uses recorded on one subject, oldest first.
	 *
	 * @param string $subject The subject's id in the asking app.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When OpenRegister is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
	 */
	public function usesOf(string $subject): array {
		$subject = trim($subject);
		if ($subject === '') {
			return [];
		}

		return $this->rows(filters: ['subject' => $subject]);
	}//end usesOf()

	/**
	 * The uses made under one delegation, oldest first, optionally inside a window.
	 *
	 * @param string                 $allocation The delegation's id.
	 * @param DateTimeImmutable|null $from       The first moment counted, or null for no start.
	 * @param DateTimeImmutable|null $until      The last moment counted, or null for no end.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When OpenRegister is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-12-07-authority-holders-and-uses/specs/delegatie-mandaatregister/spec.md
	 */
	public function usesUnder(string $allocation, ?DateTimeImmutable $from=null, ?DateTimeImmutable $until=null): array {
		$allocation = trim($allocation);
		if ($allocation === '') {
			return [];
		}

		$window = ['from' => $from, 'until' => $until];
		$inWindow = array_filter(
			$this->rows(filters: ['allocation' => $allocation]),
			fn (array $row): bool => $this->within(usedAt: (string)($row['usedAt'] ?? ''), window: $window)
		);

		return array_values($inWindow);
	}//end usesUnder()

	/**
	 * Whether a use's moment lies inside the window; an unreadable moment does not.
	 *
	 * @param string                                                          $usedAt The use's moment.
	 * @param array{from: DateTimeImmutable|null, until: DateTimeImmutable|null} $window The first and last moment counted.
	 *
	 * @return bool
	 */
	private function within(string $usedAt, array $window): bool {
		if ($window['from'] === null && $window['until'] === null) {
			return true;
		}

		$moment = $this->momentOf(usedAt: $usedAt);
		if ($moment === false) {
			return false;
		}

		return $this->notBefore(moment: $moment, from: $window['from']) && $this->notAfter(moment: $moment, until: $window['until']);
	}//end within()

	/**
	 * A use's moment, or false when it cannot be read.
	 *
	 * @param string $usedAt The use's moment.
	 *
	 * @return DateTimeImmutable|false
	 */
	private function momentOf(string $usedAt): DateTimeImmutable|false {
		try {
			return new DateTimeImmutable($usedAt);
		} catch (Throwable) {
			return false;
		}
	}//end momentOf()

	/**
	 * Whether a moment is not before the window's start; no start never excludes.
	 *
	 * @param DateTimeImmutable      $moment The use's moment.
	 * @param DateTimeImmutable|null $from   The first moment counted.
	 *
	 * @return bool
	 */
	private function notBefore(DateTimeImmutable $moment, DateTimeImmutable|null $from): bool {
		return $from === null || $moment >= $from;
	}//end notBefore()

	/**
	 * Whether a moment is not after the window's end; no end never excludes.
	 *
	 * @param DateTimeImmutable      $moment The use's moment.
	 * @param DateTimeImmutable|null $until  The last moment counted.
	 *
	 * @return bool
	 */
	private function notAfter(DateTimeImmutable $moment, DateTimeImmutable|null $until): bool {
		return $until === null || $moment <= $until;
	}//end notAfter()

	/**
	 * The use rows matching the filters, oldest first, unscoped.
	 *
	 * @param array<string, string> $filters The field filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(array $filters): array {
		$config = ['filters' => (['register' => self::REGISTER, 'schema' => self::SCHEMA] + $filters)];
		$rows   = [];
		foreach ($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false) as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			$rows[] = (array)$row;
		}

		usort($rows, static fn (array $a, array $b): int => strcmp((string)($a['usedAt'] ?? ''), (string)($b['usedAt'] ?? '')));

		return $rows;
	}//end rows()
}//end class
