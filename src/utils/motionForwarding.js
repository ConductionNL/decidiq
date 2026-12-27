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
 * The roles the Doorzending setting offers, in the order the server stores them.
 */
export const FORWARDING_ROLES = ['chair', 'secretary', 'member']

/**
 * The roles that may forward a motion, as the admin section shows them.
 * Unset means chair and secretary; a stored value that is not a list of
 * known roles grants nobody, as MotionForwardingRoles reads it.
 *
 * @param {object} settings The GET /api/settings answer.
 * @return {string[]} The checked roles.
 */
export function forwardingRoles(settings) {
	const raw = settings?.motion_forwarding_roles
	if (raw === undefined || raw === null || String(raw).trim() === '') {
		return ['chair', 'secretary']
	}
	let roles = raw
	if (typeof raw === 'string') {
		try {
			roles = JSON.parse(raw)
		} catch {
			return []
		}
	}
	if (
		!Array.isArray(roles)
		|| roles.some((role) => !FORWARDING_ROLES.includes(role))
	) {
		return []
	}
	return FORWARDING_ROLES.filter((role) => roles.includes(role))
}

/**
 * The PUT /api/settings body after one role is checked or unchecked.
 *
 * @param {string[]} current The roles checked now.
 * @param {string} role The role that changed.
 * @param {boolean} on Whether it is now checked.
 * @return {object} The payload.
 */
export function forwardingRolesPayload(current, role, on) {
	const next = on ? [...current, role] : current.filter((r) => r !== role)
	return {
		motion_forwarding_roles: JSON.stringify(
			FORWARDING_ROLES.filter((r) => next.includes(r)),
		),
	}
}

/**
 * @param {string} motionId Motion uuid
 * @return {string} The path of the motion's forwarding panel
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */
export function forwardingPanelPath(motionId) {
	return `/apps/decidiq/api/motions/${motionId}/forwarding`
}

/**
 * @param {string} motionId Motion uuid
 * @return {string} The path that forwards the motion
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */
export function forwardPath(motionId) {
	return `/apps/decidiq/api/motions/${motionId}/forward`
}

/**
 * The forwarding panel as the widget shows it. Fails closed: without an
 * answer, or with one that does not grant it, the Forward action is hidden.
 *
 * @param {object|null} answer The GET /api/motions/{id}/forwarding answer.
 * @return {{canForward: boolean, forwardedTo: object[], forwardedFrom: object|null, targets: object[]}} The panel.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */
export function readForwardingAnswer(answer) {
	const list = (value) => (Array.isArray(value) ? value : [])
	const from = answer?.forwardedFrom
	return {
		canForward: answer?.canForward === true,
		forwardedTo: list(answer?.forwardedTo).filter((entry) => entry?.motionId),
		forwardedFrom: from && from.motionId ? from : null,
		targets: answer?.canForward === true ? list(answer?.targets) : [],
	}
}

/**
 * The route of another motion's page.
 *
 * @param {string} motionId Motion uuid
 * @return {string} The in-app route
 */
export function motionRoute(motionId) {
	return `/motions/${motionId}`
}
