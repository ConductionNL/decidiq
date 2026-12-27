<?php

/**
 * What a meeting made before the configurable types needs written.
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
 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Pure rules of the backfill: which MeetingType a legacy meeting type value
 * names within the meeting's own body, and which empty fields the deprecated
 * attendance fields fill. Only empty fields are ever written, so applying the
 * result twice changes nothing.
 *
 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
 */
final class MeetingLegacyFields {

	/**
	 * The English label of each legacy meeting type value, matched as well as the value.
	 *
	 * @var array<string, string>
	 */
	private const LABELS = [
		'regular'          => 'regular meeting',
		'extraordinary'    => 'extraordinary meeting',
		'committee'        => 'committee meeting',
		'public hearing'   => 'public hearing',
		'general_assembly' => 'general assembly',
	];

	/**
	 * The schema.org attendance modes and the attendance mode each means.
	 *
	 * @var array<string, string>
	 */
	private const MODES = [
		'schema:OfflineEventAttendanceMode' => 'in-person',
		'schema:OnlineEventAttendanceMode'  => 'digital',
		'schema:MixedEventAttendanceMode'   => 'hybrid',
	];

	/**
	 * The fields to write on one meeting, and whether its legacy type was left unmatched.
	 *
	 * @param array<string, mixed>                       $meeting The meeting.
	 * @param array<string, array<int, array{id: string, name: string}>> $types   The MeetingTypes per governance body id.
	 *
	 * @return array{patch: array<string, mixed>, unmatched: string|null}
	 *
	 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
	 */
	public function patchFor(array $meeting, array $types): array {
		$type = self::typePatch(meeting: $meeting, types: $types);

		return [
			'patch'     => array_merge(self::attendancePatch(meeting: $meeting), $type['patch']),
			'unmatched' => $type['unmatched'],
		];
	}//end patchFor()

	/**
	 * The type and marker to write for a meeting still on the legacy list.
	 *
	 * @param array<string, mixed>                                      $meeting The meeting.
	 * @param array<string, array<int, array{id: string, name: string}>> $types   The MeetingTypes per body.
	 *
	 * @return array{patch: array<string, mixed>, unmatched: string|null}
	 */
	private static function typePatch(array $meeting, array $types): array {
		$legacy = self::legacyOf(meeting: $meeting);
		if ($legacy === '') {
			return ['patch' => [], 'unmatched' => null];
		}

		$typeId = self::typeFor(legacy: $legacy, candidates: ($types[self::text(value: ($meeting['governanceBody'] ?? ''))] ?? []));
		if ($typeId === null) {
			return ['patch' => self::withMarker(meeting: $meeting, patch: []), 'unmatched' => $legacy];
		}

		return ['patch' => self::withMarker(meeting: $meeting, patch: ['type' => $typeId]), 'unmatched' => null];
	}//end typePatch()

	/**
	 * The patch with the `meetingTypeDeprecated` marker: true while the patch
	 * names no type. Left out when the meeting already holds that value.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 * @param array<string, mixed> $patch   The patch so far.
	 *
	 * @return array<string, mixed>
	 */
	private static function withMarker(array $meeting, array $patch): array {
		$legacy = (isset($patch['type']) === false);
		if (($meeting['meetingTypeDeprecated'] ?? null) !== $legacy) {
			$patch['meetingTypeDeprecated'] = $legacy;
		}

		return $patch;
	}//end withMarker()

	/**
	 * The legacy meeting type of a meeting that has no type yet, '' otherwise.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return string
	 */
	private static function legacyOf(array $meeting): string {
		if (self::text(value: ($meeting['type'] ?? '')) !== '') {
			return '';
		}

		return self::text(value: ($meeting['meetingType'] ?? ''));
	}//end legacyOf()

	/**
	 * The one MeetingType whose name is the legacy value or its label; null for none or several.
	 *
	 * @param string                                   $legacy     The legacy value.
	 * @param array<int, array{id: string, name: string}> $candidates The body's MeetingTypes.
	 *
	 * @return string|null
	 */
	private static function typeFor(string $legacy, array $candidates): ?string {
		$wanted = [mb_strtolower($legacy), (self::LABELS[$legacy] ?? '')];
		$found  = array_values(
			array_filter($candidates, static fn (array $candidate): bool => self::named(candidate: $candidate, wanted: $wanted))
		);
		if (count($found) !== 1) {
			return null;
		}

		return $found[0]['id'];
	}//end typeFor()

	/**
	 * Whether a MeetingType has an id and one of the wanted names.
	 *
	 * @param array<string, mixed> $candidate The MeetingType.
	 * @param array<int, string>   $wanted    The lower-cased names.
	 *
	 * @return bool
	 */
	private static function named(array $candidate, array $wanted): bool {
		$name = mb_strtolower(self::text(value: ($candidate['name'] ?? '')));

		return $name !== '' && self::text(value: ($candidate['id'] ?? '')) !== '' && in_array($name, $wanted, true) === true;
	}//end named()

	/**
	 * The attendance mode and location the deprecated fields fill, only where empty.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return array<string, string>
	 */
	private static function attendancePatch(array $meeting): array {
		$patch = [];
		$mode  = (self::MODES[self::text(value: ($meeting['eventAttendanceMode'] ?? ''))] ?? '');
		if ($mode !== '' && self::text(value: ($meeting['meetingMode'] ?? '')) === '') {
			$patch['meetingMode'] = $mode;
		}

		$link = self::text(value: ($meeting['virtualLocation'] ?? ''));
		if ($link !== '' && self::text(value: ($meeting['location'] ?? '')) === '') {
			$patch['location'] = $link;
		}

		return $patch;
	}//end attendancePatch()

	/**
	 * A value as trimmed text, '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()
}//end class
