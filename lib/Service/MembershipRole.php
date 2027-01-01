<?php

/**
 * Decidiq Membership Role
 *
 * The rules a body's membership role follows wherever it is read: the legacy
 * participant role names and whether a membership holds on a day.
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
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Reads a membership's role and dates.
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
 */
final class MembershipRole {

	/**
	 * Legacy role names and the role they mean.
	 *
	 * @var array<string, string>
	 */
	public const ALIASES = ['chairman' => 'chair', 'vice-chairman' => 'vice-chair'];

	/**
	 * The role a role name means, reading the legacy names as their new ones.
	 *
	 * @param string $role The stored role
	 *
	 * @return string
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function canonical(string $role): string {
		return (self::ALIASES[$role] ?? $role);
	}//end canonical()

	/**
	 * Whether a membership holds on the day: started (or no start) and not
	 * ended (or no end).
	 *
	 * @param array<string, mixed> $membership The membership
	 * @param string               $day        The day as Y-m-d
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
	 */
	public function isActiveOn(array $membership, string $day): bool {
		$start = substr(trim((string)($membership['startDate'] ?? '')), 0, 10);
		if ($start !== '' && $start > $day) {
			return false;
		}

		$end = substr(trim((string)($membership['endDate'] ?? '')), 0, 10);
		return ($end === '' || $end >= $day);
	}//end isActiveOn()
}//end class
