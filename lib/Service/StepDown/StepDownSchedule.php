<?php

/**
 * Decidiq StepDownSchedule
 *
 * @category Service
 * @package  OCA\Decidiq\Service\StepDown
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service\StepDown;

use DateTimeImmutable;
use Throwable;

/**
 * The lines of a body's step-down schedule, the PHP twin of
 * src/utils/stepDownSchedule.js. Both read tests/fixtures/step-down-schedule.json,
 * so a drift between the two fails both suites. Pure: reads and writes nothing.
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 *
 * @psalm-api Built by StepDownScheduleExport for a routes.php controller, which psalm cannot see.
 */
final class StepDownSchedule {
	/**
	 * The window values, the first being the default.
	 */
	public const WINDOWS = ['next-12-months', 'this-term', 'all'];

	/**
	 * The last moment a window reaches, null when it is open-ended.
	 *
	 * @param string               $window One of WINDOWS; anything else is the default.
	 * @param array<string, mixed> $body   The governance body.
	 * @param DateTimeImmutable    $now    Today.
	 *
	 * @spec openspec/changes/bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-002-the-step-down-schedule-lists-every-term-that-ends-soonest-first
	 *
	 * @return int|null Epoch seconds, or null for no upper bound.
	 */
	public function windowUntil(string $window, array $body, DateTimeImmutable $now): ?int {
		if ($window === 'all') {
			return null;
		}

		if ($window === 'this-term') {
			return $this->timeOf(value: ($body['termEnd'] ?? null));
		}

		return $now->modify('+12 months')->getTimestamp();
	}//end windowUntil()

	/**
	 * Herbenoembaar of a position hold (REQ-TOS-003).
	 *
	 * @param array<string, mixed>      $hold         The position hold.
	 * @param array<string, mixed>|null $positionType Its position type.
	 *
	 * @spec openspec/changes/bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-003-herbenoembaar-follows-the-positions-rules
	 *
	 * @return string yes, no or last-term.
	 */
	public function holdReappointable(array $hold, ?array $positionType): string {
		if ($this->reappointmentOff(hold: $hold, positionType: $positionType) === true) {
			return 'no';
		}

		if ($this->atLastTerm(hold: $hold, positionType: $positionType) === true) {
			return 'last-term';
		}

		return 'yes';
	}//end holdReappointable()

	/**
	 * Whether the position type or the hold itself switches reappointment off.
	 *
	 * @param array<string, mixed>      $hold         The hold.
	 * @param array<string, mixed>|null $positionType Its position type.
	 *
	 * @return bool
	 */
	private function reappointmentOff(array $hold, ?array $positionType): bool {
		return ($positionType['reappointable'] ?? null) === false || ($hold['reappointable'] ?? null) === false;
	}//end reappointmentOff()

	/**
	 * Whether the hold's term number has reached the position type's whole, positive maximum.
	 *
	 * @param array<string, mixed>      $hold         The hold.
	 * @param array<string, mixed>|null $positionType Its position type.
	 *
	 * @return bool
	 */
	private function atLastTerm(array $hold, ?array $positionType): bool {
		$max = $positionType['maxConsecutiveTerms'] ?? null;
		if (is_numeric($max) === false || (float) (int) $max !== (float) $max) {
			return false;
		}

		return (int) $max > 0 && (int) ($hold['termNumber'] ?? 1) >= (int) $max;
	}//end atLastTerm()

	/**
	 * Every membership and position hold whose end date falls from today up
	 * to the window's end, soonest first, equal end dates by name.
	 *
	 * @param array<int, array<string, mixed>>    $memberships       The body's memberships.
	 * @param array<int, array<string, mixed>>    $holds             The body's position holds.
	 * @param array<string, array<string, mixed>> $personsById       People by id.
	 * @param array<string, array<string, mixed>> $positionTypesById Position types by id.
	 * @param int|null                            $until             Last moment included, null for none.
	 * @param DateTimeImmutable                   $now               Today.
	 *
	 * @spec openspec/changes/bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-002-the-step-down-schedule-lists-every-term-that-ends-soonest-first
	 *
	 * @return array<int, array<string, mixed>> The lines.
	 */
	public function lines(
		array $memberships,
		array $holds,
		array $personsById,
		array $positionTypesById,
		?int $until,
		DateTimeImmutable $now,
	): array {
		$membershipsById = [];
		foreach ($memberships as $membership) {
			$membershipsById[(string) ($membership['id'] ?? '')] = $membership;
		}

		$lines = [];
		foreach ($memberships as $membership) {
			$lines[] = $this->membershipLine(membership: $membership, personsById: $personsById);
		}

		$lookups = ['memberships' => $membershipsById, 'persons' => $personsById, 'positionTypes' => $positionTypesById];
		foreach ($holds as $hold) {
			$lines[] = $this->holdLine(hold: $hold, lookups: $lookups);
		}

		$kept = $this->inWindow(lines: $lines, window: ['from' => $now->setTime(0, 0)->getTimestamp(), 'until' => $until]);
		usort(
			$kept,
			fn (array $a, array $b): int => $this->compare(a: $a, b: $b)
		);

		return $kept;
	}//end lines()

	/**
	 * The line of a position hold.
	 *
	 * @param array<string, mixed>                               $hold    The position hold.
	 * @param array<string, array<string, array<string, mixed>>> $lookups Memberships, persons and position types by id.
	 *
	 * @spec openspec/changes/bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-002-the-step-down-schedule-lists-every-term-that-ends-soonest-first
	 *
	 * @return array<string, mixed>
	 */
	private function holdLine(array $hold, array $lookups): array {
		$positionType = ($lookups['positionTypes'][(string) ($hold['position'] ?? '')] ?? null);
		$person       = (string) (($lookups['memberships'][(string) ($hold['membership'] ?? '')] ?? [])['person'] ?? '');
		return [
			'id'            => 'position-hold:' . (string) ($hold['id'] ?? ''),
			'kind'          => 'position-hold',
			'objectId'      => (string) ($hold['id'] ?? ''),
			'person'        => $person,
			'name'          => (string) ($lookups['persons'][$person]['name'] ?? ''),
			'position'      => (string) ($positionType['name'] ?? ''),
			'termNumber'    => ($hold['termNumber'] ?? 1),
			'endDate'       => ($hold['endDate'] ?? null),
			'reappointable' => $this->holdReappointable(hold: $hold, positionType: $positionType),
		];
	}//end holdLine()

	/**
	 * The lines whose end date falls inside the window, each with its `time`.
	 *
	 * @param array<int, array<string, mixed>>   $lines  The lines.
	 * @param array{from: int, until: int|null} $window First and last moment included; until null for none.
	 *
	 * @spec openspec/changes/bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-002-the-step-down-schedule-lists-every-term-that-ends-soonest-first
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function inWindow(array $lines, array $window): array {
		$kept = [];
		foreach ($lines as $line) {
			$time = $this->timeOf(value: $line['endDate']);
			if ($this->inside(time: $time, window: $window) === true) {
				$line['time'] = $time;
				$kept[]       = $line;
			}
		}

		return $kept;
	}//end inWindow()

	/**
	 * Whether a moment falls inside the window; an unreadable one never does.
	 *
	 * @param int|null                          $time   Epoch seconds, or null.
	 * @param array{from: int, until: int|null} $window First and last moment included; until null for none.
	 *
	 * @spec openspec/changes/bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-002-the-step-down-schedule-lists-every-term-that-ends-soonest-first
	 *
	 * @return bool
	 */
	private function inside(?int $time, array $window): bool {
		return $time !== null && $time >= $window['from'] && ($window['until'] === null || $time <= $window['until']);
	}//end inside()

	/**
	 * Soonest end first, equal end dates by name.
	 *
	 * @param array<string, mixed> $a A line.
	 * @param array<string, mixed> $b Another line.
	 *
	 * @return int
	 */
	private function compare(array $a, array $b): int {
		$byTime = ($a['time'] <=> $b['time']);
		if ($byTime !== 0) {
			return $byTime;
		}

		return strcmp((string) $a['name'], (string) $b['name']);
	}//end compare()

	/**
	 * The line of a membership.
	 *
	 * @param array<string, mixed>                $membership  The membership.
	 * @param array<string, array<string, mixed>> $personsById People by id.
	 *
	 * @return array<string, mixed>
	 */
	private function membershipLine(array $membership, array $personsById): array {
		$person = (string) ($membership['person'] ?? '');
		return [
			'id'            => 'membership:' . (string) ($membership['id'] ?? ''),
			'kind'          => 'membership',
			'objectId'      => (string) ($membership['id'] ?? ''),
			'person'        => $person,
			'name'          => (string) ($personsById[$person]['name'] ?? ''),
			'position'      => '',
			'termNumber'    => null,
			'endDate'       => ($membership['endDate'] ?? null),
			'reappointable' => 'yes',
		];
	}//end membershipLine()

	/**
	 * Epoch seconds of a date value, null when empty or unreadable.
	 *
	 * A date-only value reads as UTC midnight, as JavaScript's Date does.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null
	 */
	private function timeOf(mixed $value): ?int {
		$text = $this->dateText(value: $value);
		if ($text === null) {
			return null;
		}

		try {
			return (new DateTimeImmutable($text))->getTimestamp();
		} catch (Throwable) {
			return null;
		}
	}//end timeOf()

	/**
	 * The parseable text of a date value, a date-only value at UTC midnight, or null when empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function dateText(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
			return $value . 'T00:00:00Z';
		}

		return $value;
	}//end dateText()
}//end class
