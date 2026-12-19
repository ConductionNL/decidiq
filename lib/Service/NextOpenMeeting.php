<?php

/**
 * Decidiq Next Open Meeting
 *
 * Picks a body's earliest meeting inside a date window that still takes agenda
 * items. Shared by the ratification of an imposed confidentiality (next meeting
 * from today) and the lift-by sweep (next meeting before the end date).
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md#scenario-geheimhouding-lands-on-the-confirming-bodys-next-agenda
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * The earliest open meeting of a body inside a `Y-m-d` window.
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md#scenario-geheimhouding-lands-on-the-confirming-bodys-next-agenda
 */
final class NextOpenMeeting {

	/**
	 * Meeting states that still take agenda items.
	 *
	 * @var list<string>
	 */
	private const OPEN_MEETING_STATES = ['draft', 'scheduled'];

	/**
	 * The earliest meeting of the scope's body in its window that still takes items.
	 *
	 * @param array<int, array<string, mixed>>            $meetings The candidate meeting rows.
	 * @param array{body:string,from:string,until:string} $scope    The body and the `Y-m-d` window, both ends inclusive.
	 *
	 * @return array<string, mixed>|null The meeting, or null when none fits.
	 *
	 * @spec openspec/specs/embargo-geheimhouding/spec.md#scenario-geheimhouding-lands-on-the-confirming-bodys-next-agenda
	 */
	public static function pick(array $meetings, array $scope): ?array {
		$next = null;
		foreach ($meetings as $meeting) {
			if (self::takesItems(meeting: $meeting, scope: $scope) === true && self::isEarlier(meeting: $meeting, next: $next) === true) {
				$next = $meeting;
			}
		}

		return $next;
	}//end pick()

	/**
	 * Whether a meeting of the scope's body falls in its window and still takes agenda items.
	 *
	 * @param array<string, mixed>                        $meeting The meeting row.
	 * @param array{body:string,from:string,until:string} $scope   The body and the window.
	 *
	 * @return bool True when the meeting can take the item.
	 */
	private static function takesItems(array $meeting, array $scope): bool {
		return ($meeting['governanceBody'] ?? null) === $scope['body']
			&& in_array(($meeting['lifecycle'] ?? 'draft'), self::OPEN_MEETING_STATES, true) === true
			&& self::inWindow(date: self::dateOf(meeting: $meeting), scope: $scope) === true;
	}//end takesItems()

	/**
	 * Whether a `Y-m-d` date lies inside the scope's window.
	 *
	 * @param string                                      $date  The date, or ''.
	 * @param array{body:string,from:string,until:string} $scope The window.
	 *
	 * @return bool True when inside.
	 */
	private static function inWindow(string $date, array $scope): bool {
		return $date !== '' && $date >= $scope['from'] && $date <= $scope['until'];
	}//end inWindow()

	/**
	 * Whether a meeting is scheduled before the current pick (or there is no pick yet).
	 *
	 * @param array<string, mixed>      $meeting The candidate.
	 * @param array<string, mixed>|null $next    The current pick.
	 *
	 * @return bool True when the candidate comes first.
	 */
	private static function isEarlier(array $meeting, ?array $next): bool {
		return $next === null || self::dateOf(meeting: $meeting) < self::dateOf(meeting: $next);
	}//end isEarlier()

	/**
	 * The meeting's scheduled date as `Y-m-d`, or ''.
	 *
	 * @param array<string, mixed> $meeting The meeting row.
	 *
	 * @return string The date.
	 */
	private static function dateOf(array $meeting): string {
		return substr((string)($meeting['scheduledDate'] ?? ''), 0, 10);
	}//end dateOf()
}//end class
