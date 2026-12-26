/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Forward motions admin setting: whether a motion forwarded to another
 * body waits for that body's chair. MotionForwardingService reads it as the
 * string 'true' or '1'.
 */

/**
 * The switch as the admin section shows it.
 *
 * @param {object} settings The GET /api/settings answer.
 * @return {{requiresApproval: boolean}} The state.
 */
export function forwardingSetting(settings) {
	const value = String(settings?.motion_forwarding_requires_approval ?? 'false')
		.trim()
		.toLowerCase()
	return { requiresApproval: ['true', '1'].includes(value) }
}

/**
 * The PUT /api/settings body for the switch.
 *
 * @param {boolean} on Whether a forwarded motion waits for the receiving chair.
 * @return {object} The payload.
 */
export function forwardingPayload(on) {
	return { motion_forwarding_requires_approval: on ? 'true' : 'false' }
}

/**
 * The roles the admin page offers for forwarding (motion_forwarding_roles).
 *
 * @type {string[]}
 */
export const FORWARDING_ROLE_CHOICES = ['chair', 'secretary', 'member']

/**
 * The membership roles the register knows (Membership.role).
 *
 * @type {string[]}
 */
const KNOWN_ROLES = [
	'chair',
	'vice-chair',
	'secretary',
	'treasurer',
	'member',
	'observer',
	'guest',
]

/**
 * The known roles of a decoded value, in order and without repeats.
 *
 * @param {unknown} decoded The parsed setting.
 * @return {string[]} The roles; empty when the value is not a list.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
function knownRoles(decoded) {
	if (!Array.isArray(decoded)) {
		return []
	}
	return decoded.filter(
		(role, index) =>
			typeof role === 'string'
			&& KNOWN_ROLES.includes(role)
			&& decoded.indexOf(role) === index,
	)
}

/**
 * The roles that may forward, read as MotionForwardingService::allowedRoles()
 * reads them: anything that names no known role is chair and secretary.
 *
 * @param {object} settings The GET /api/settings answer.
 * @return {string[]} The roles.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
export function forwardingRoles(settings) {
	let decoded = null
	try {
		decoded = JSON.parse(String(settings?.motion_forwarding_roles ?? ''))
	} catch {
		// An unreadable value reads as the default below.
	}
	const roles = knownRoles(decoded)
	return roles.length > 0 ? roles : ['chair', 'secretary']
}

/**
 * The PUT /api/settings body for the roles, a JSON array as the server stores it.
 *
 * @param {string[]} roles The roles that may forward.
 * @return {object} The payload.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
export function forwardingRolesPayload(roles) {
	return { motion_forwarding_roles: JSON.stringify(roles) }
}
