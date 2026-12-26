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
 * @spec openspec/changes/meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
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
 * @spec openspec/changes/meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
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
	 * @spec openspec/changes/meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
	 */
	public function patchFor(array $meeting, array $types): array {
		$patch     = self::attendancePatch(meeting: $meeting);
		$unmatched = null;
		$legacy    = self::text(value: ($meeting['meetingType'] ?? ''));
		if (self::text(value: ($meeting['type'] ?? '')) === '' && $legacy !== '') {
			$typeId = self::typeFor(legacy: $legacy, candidates: ($types[self::text(value: ($meeting['governanceBody'] ?? ''))] ?? []));
			$unmatched = $legacy;
			if ($typeId !== null) {
				$unmatched     = null;
				$patch['type'] = $typeId;
			}

			$deprecated = ($typeId === null);
			if (($meeting['meetingTypeDeprecated'] ?? null) !== $deprecated) {
				$patch['meetingTypeDeprecated'] = $deprecated;
			}
		}

		return ['patch' => $patch, 'unmatched' => $unmatched];
	}//end patchFor()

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
		$found  = [];
		foreach ($candidates as $candidate) {
			$name = mb_strtolower(self::text(value: ($candidate['name'] ?? '')));
			if ($name !== '' && in_array($name, $wanted, true) === true && self::text(value: ($candidate['id'] ?? '')) !== '') {
				$found[] = $candidate['id'];
			}
		}

		if (count($found) !== 1) {
			return null;
		}

		return $found[0];
	}//end typeFor()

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
