<?php

/**
 * Meeting Body Resolver
 *
 * Finds the governance body a meeting belongs to.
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
 * @spec openspec/specs/meeting-efficiency/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;


/**
 * Governance body lookup for MeetingService.
 */
class MeetingBodyResolver {

	/**
	 * Extract the owning GovernanceBody UUID from a serialised meeting object
	 * (relations map or a direct governanceBody property). Used only to select
	 * the chair scope to consult for chair-only transitions.
	 *
	 * @param array<string, mixed> $meetingData Current meeting object
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-003-chair-only-lifecycle-transitions-are-enforced-by-openregister-property-rbac
	 */
	public function resolveBodyId(array $meetingData): ?string {
		foreach ($this->collectBodyIdCandidates(meetingData: $meetingData) as $value) {
			$id = $this->idOf(value: $value);
			if ($id !== null) {
				return $id;
			}
		}

		return null;
	}//end resolveBodyId()

	/**
	 * The body id a candidate holds: the string itself, or the id of a relation entry; null when empty.
	 *
	 * @param mixed $value A raw governance-body reference.
	 *
	 * @return string|null
	 */
	private function idOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value[0] ?? null));
		}

		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end idOf()

	/**
	 * Collect the raw governance-body references a meeting may carry.
	 *
	 * Relations entries are preferred over the flat property, and both the
	 * camelCase and PascalCase key spellings are honoured — the order returned
	 * is the order the candidates are tried in.
	 *
	 * @param array<string, mixed> $meetingData Current meeting object
	 *
	 * @return array<int, mixed> The candidate references, most preferred first
	 *
	 * @spec openspec/specs/meeting-efficiency/spec.md
	 */
	private function collectBodyIdCandidates(array $meetingData): array {
		$relations = ($meetingData['relations'] ?? []);
		if (is_array($relations) === false) {
			$relations = [];
		}

		return array_merge(
			$this->bodyKeysIn(source: $relations),
			$this->bodyKeysIn(source: $meetingData)
		);
	}//end collectBodyIdCandidates()

	/**
	 * The values a source holds under either spelling of the body key.
	 *
	 * @param array<mixed> $source A relations map or the meeting data
	 *
	 * @return array<int, mixed> The values found, camelCase first
	 */
	private function bodyKeysIn(array $source): array {
		$found = [];
		foreach (['governanceBody', 'GovernanceBody'] as $key) {
			if (isset($source[$key]) === true) {
				$found[] = $source[$key];
			}
		}

		return $found;
	}//end bodyKeysIn()
}//end class
