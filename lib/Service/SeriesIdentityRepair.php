<?php

/**
 * Gives every body its own series id where older series shared one.
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-req-msr-001-s5-old-series-that-share-an-id-are-split-per-body
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Splits a series id that several governance bodies share.
 *
 * A series made before the template id was part of its slug was named by
 * title and year, so two bodies with an "MT-overleg" in 2027 both used
 * `mt-overleg-2027`. Each body's meetings get `<id>-<first 8 characters of
 * the body id>`. A meeting in such a series that names no body keeps the old
 * id, because it cannot be told which body it belongs to. Idempotent: after a
 * run no id is shared, so the next run changes nothing.
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-req-msr-001-s5-old-series-that-share-an-id-are-split-per-body
 *
 * @psalm-api Resolved from the container by the RepairSeriesTimezones repair step.
 */
class SeriesIdentityRepair {

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectStore $store Reads and patches the meetings.
	 */
	public function __construct(
		private readonly RegisterObjectStore $store,
	) {
	}//end __construct()

	/**
	 * Give each body its own id for every series id that bodies share.
	 *
	 * @return integer How many meetings got a new series id.
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-req-msr-001-s5-old-series-that-share-an-id-are-split-per-body
	 */
	public function repair(): int {
		$groups = (new SeriesIdentity())->group(meetings: $this->store->findAll(schema: 'meeting', filters: []));
		$perId  = array_count_values(array_column($groups, 'series'));

		$renamed = 0;
		foreach ($groups as $group) {
			if ($perId[$group['series']] > 1) {
				$renamed += $this->rename(group: $group);
			}
		}

		return $renamed;
	}//end repair()

	/**
	 * Give one body's meetings of a shared series id their own id.
	 *
	 * @param array{series: string, body: string, meetings: array<int, array<string, mixed>>} $group The body's meetings.
	 *
	 * @return integer How many meetings were patched.
	 */
	private function rename(array $group): int {
		$series = $this->idFor(series: $group['series'], body: $group['body']);
		foreach ($group['meetings'] as $meeting) {
			$this->store->patch(schema: 'meeting', data: ['series' => $series], uuid: (string)($meeting['id'] ?? ''));
		}

		return count($group['meetings']);
	}//end rename()

	/**
	 * The series id a body's part of a shared series gets.
	 *
	 * @param string $series The shared series id.
	 * @param string $body   The body's id.
	 *
	 * @return string The new series id.
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-req-msr-001-s5-old-series-that-share-an-id-are-split-per-body
	 */
	private function idFor(string $series, string $body): string {
		return $series . '-' . strtolower(substr((string)preg_replace('/[^a-zA-Z0-9]+/', '', $body), 0, 8));
	}//end idFor()
}//end class
