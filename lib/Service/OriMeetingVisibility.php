<?php

/**
 * Decidiq ORI meeting visibility
 *
 * What an anonymous ORI caller sees of meetings and agenda items.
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
 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Pure predicates for the public visibility of a meeting and an agenda item.
 *
 * A meeting is public when it is marked `isPublic: true` and has left draft
 * without being cancelled. An agenda item is public when it is not marked
 * non-public, is not internal or confidential, and belongs to a public meeting.
 * Every missing field fails closed except an unset `public` or `confidentiality`
 * on an agenda item, which the schema treats as public.
 *
 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
 */
final class OriMeetingVisibility {

	/**
	 * The meeting lifecycle states an anonymous caller may see.
	 *
	 * @var list<string>
	 */
	public const PUBLIC_MEETING_STATES = ['scheduled', 'opened', 'paused', 'adjourned', 'closed'];

	/**
	 * Whether a meeting is public.
	 *
	 * @param array<string, mixed>|null $meeting The meeting, or null when unknown
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public static function isPublicMeeting(?array $meeting): bool {
		if ($meeting === null || ($meeting['isPublic'] ?? null) !== true) {
			return false;
		}

		return in_array(($meeting['lifecycle'] ?? null), self::PUBLIC_MEETING_STATES, true);
	}//end isPublicMeeting()

	/**
	 * Whether an agenda item is public on its own, before its meeting is read.
	 *
	 * @param array<string, mixed> $item The agenda item
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public static function isPublicItemOnItsOwn(array $item): bool {
		if (($item['public'] ?? null) === false) {
			return false;
		}

		$confidentiality = ($item['confidentiality'] ?? null);

		return $confidentiality === null || $confidentiality === '' || $confidentiality === 'public';
	}//end isPublicItemOnItsOwn()

	/**
	 * Whether an agenda item is public, given its meeting.
	 *
	 * @param array<string, mixed>      $item    The agenda item
	 * @param array<string, mixed>|null $meeting Its meeting, or null when unknown
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public static function isPublicAgendaItem(array $item, ?array $meeting): bool {
		return self::isPublicItemOnItsOwn(item: $item) === true && self::isPublicMeeting(meeting: $meeting) === true;
	}//end isPublicAgendaItem()

	/**
	 * The id of the meeting an agenda item belongs to.
	 *
	 * @param array<string, mixed> $item The agenda item
	 *
	 * @return string|null The meeting id, or null when the item names none
	 *
	 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public static function meetingIdOf(array $item): ?string {
		$meeting = ($item['meeting'] ?? null);
		if (is_array($meeting) === true) {
			$meeting = ($meeting['id'] ?? ($meeting['uuid'] ?? null));
		}

		if (is_string($meeting) === false || $meeting === '') {
			return null;
		}

		return $meeting;
	}//end meetingIdOf()
}//end class
