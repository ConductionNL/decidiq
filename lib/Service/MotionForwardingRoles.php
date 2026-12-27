<?php

/**
 * Motion Forwarding Roles
 *
 * Reads and writes the "Doorzending" admin setting: the governance-body roles
 * that may forward a motion to another body.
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
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;

/**
 * The roles that may forward a motion, as stored under `motion_forwarding_roles`.
 *
 * The setting is a JSON array of participant roles. Unset, it keeps the
 * behaviour from before the setting existed: chair and secretary. Anything
 * stored that is not a list of known roles grants nobody (fail closed).
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
final class MotionForwardingRoles {

	/**
	 * The app config key.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'motion_forwarding_roles';

	/**
	 * The roles the "Doorzending" setting offers: Voorzitter, Griffier, Lid.
	 *
	 * @var array<string>
	 */
	public const KNOWN = ['chair', 'secretary', 'member'];

	/**
	 * The roles that may forward while the setting is unset.
	 *
	 * @var array<string>
	 */
	public const DEFAULT = ['chair', 'secretary'];

	/**
	 * The roles a stored setting grants.
	 *
	 * @param string $raw The stored value; '' when unset.
	 *
	 * @return array<string> The allowed roles, in the order of KNOWN; empty grants nobody.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
	 */
	public static function parse(string $raw): array {
		if (trim($raw) === '') {
			return self::DEFAULT;
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false || array_is_list($decoded) === false) {
			return [];
		}

		foreach ($decoded as $role) {
			if (in_array($role, self::KNOWN, true) === false) {
				return [];
			}
		}

		return array_values(array_intersect(self::KNOWN, $decoded));

	}//end parse()

	/**
	 * The value to store for a list of roles chosen in the admin settings.
	 *
	 * @param array<mixed> $roles The chosen roles.
	 *
	 * @return string The JSON array to store, in the order of KNOWN.
	 *
	 * @throws InvalidArgumentException When a role is not one of KNOWN.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
	 */
	public static function encode(array $roles): string {
		foreach ($roles as $role) {
			if (in_array($role, self::KNOWN, true) === false) {
				throw new InvalidArgumentException('Unknown forwarding role.');
			}
		}

		return (string)json_encode(array_values(array_intersect(self::KNOWN, $roles)));

	}//end encode()
}//end class
