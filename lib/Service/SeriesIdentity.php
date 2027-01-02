<?php

/**
 * The identity of a meeting series: its series id together with its governance body.
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Tells which meetings belong to one series.
 *
 * Series made before the template id was part of the slug were named by title
 * and year only, so two bodies could share one name. Grouping by the name and
 * the body keeps their meetings apart.
 *
 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series
 */
final class SeriesIdentity {

	/**
	 * The governance body a meeting belongs to, or ''.
	 *
	 * @param array<string, mixed> $meeting The meeting payload.
	 *
	 * @return string The body's id, or ''.
	 *
	 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series
	 */
	public function bodyOf(array $meeting): string {
		$body = ($meeting['governanceBody'] ?? '');
		if (is_array($body) === true) {
			$body = ($body['id'] ?? $body['uuid'] ?? '');
		}

		if (is_string($body) === false) {
			return '';
		}

		return $body;

	}//end bodyOf()

	/**
	 * The meetings grouped per series, in the order each series first appears.
	 *
	 * Meetings with the same series id are one series while they name at most
	 * one governance body. An id that several bodies share is split per body;
	 * a meeting in such a group that names no body is left out, because it
	 * cannot be told which series it belongs to.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meeting payloads.
	 *
	 * @return array<int, array{series: string, body: string, meetings: array<int, array<string, mixed>>}>
	 *
	 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series
	 */
	public function group(array $meetings): array {
		$groups = [];
		foreach ($this->bySeriesId(meetings: $meetings) as $series => $named) {
			foreach ($this->splitByBody(meetings: $named) as $body => $members) {
				$groups[] = ['series' => (string)$series, 'body' => (string)$body, 'meetings' => $members];
			}
		}

		return $groups;

	}//end group()

	/**
	 * The meetings per series id, leaving out meetings without one.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meeting payloads.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The meetings per series id.
	 */
	private function bySeriesId(array $meetings): array {
		$byName = [];
		foreach ($meetings as $meeting) {
			$series = ($meeting['series'] ?? '');
			if (is_string($series) === true && $series !== '') {
				$byName[$series][] = $meeting;
			}
		}

		return $byName;

	}//end bySeriesId()

	/**
	 * The meetings of one series id per body; one entry when they name at most one body.
	 *
	 * @param array<int, array<string, mixed>> $meetings Meetings sharing one series id.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The meetings per body id.
	 */
	private function splitByBody(array $meetings): array {
		$perBody = [];
		foreach ($meetings as $meeting) {
			$perBody[$this->bodyOf(meeting: $meeting)][] = $meeting;
		}

		$bodies = array_values(array_filter(array_map('strval', array_keys($perBody)), static fn (string $body): bool => $body !== ''));
		if (count($bodies) <= 1) {
			return [($bodies[0] ?? '') => $meetings];
		}

		unset($perBody['']);

		return $perBody;

	}//end splitByBody()

	/**
	 * Whether a meeting belongs to the series with this id and body.
	 *
	 * @param array<string, mixed>              $meeting The meeting payload.
	 * @param array{name: string, body: string} $series  The series id (`name`) and its body id (`body`, '' to match on the id alone).
	 *
	 * @return bool True when the meeting has the series id and the body, or names no body.
	 *
	 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series
	 */
	public function belongsTo(array $meeting, array $series): bool {
		if ((string)($meeting['series'] ?? '') !== $series['name']) {
			return false;
		}

		$own = $this->bodyOf(meeting: $meeting);

		return $series['body'] === '' || $own === '' || $own === $series['body'];

	}//end belongsTo()
}//end class
