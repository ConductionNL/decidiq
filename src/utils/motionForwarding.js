/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Forward motions admin setting: whether a motion forwarded to another
 * body waits for that body's chair. MotionForwardingService reads it as the
 * string 'true' or '1'.
 */

import { generateUrl } from '@nextcloud/router'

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
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
export function forwardingRoles(settings) {
	const raw = String(settings?.motion_forwarding_roles ?? '').trim()
	return raw === '' ? ['chair', 'secretary'] : knownRoles(parseJson(raw))
}

/**
 * @param {string} raw JSON text
 * @return {unknown} The parsed value, or null when it is not JSON.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
function parseJson(raw) {
	try {
		return JSON.parse(raw)
	} catch {
		return null
	}
}

/**
 * @param {unknown} roles A parsed setting
 * @return {string[]} The known roles in stored order; none unless every entry is known.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
function knownRoles(roles) {
	if (!Array.isArray(roles) || roles.some((r) => !FORWARDING_ROLES.includes(r))) {
		return []
	}
	return FORWARDING_ROLES.filter((role) => roles.includes(role))
}

/**
 * The PUT /api/settings body for the roles that may forward.
 *
 * @param {string[]} roles The checked roles.
 * @return {object} The payload, in the order the server stores.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
export function forwardingRolesPayload(roles) {
	return {
		motion_forwarding_roles: JSON.stringify(
			FORWARDING_ROLES.filter((role) => roles.includes(role)),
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
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */
export function motionRoute(motionId) {
	return `/motions/${motionId}`
}

/**
 * @return {object} The headers of a request to the app's API.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */
function apiHeaders() {
	return {
		'Content-Type': 'application/json',
		Accept: 'application/json',
		requesttoken: OC.requestToken,
	}
}

/**
 * Read a motion's forwarding panel. Fails closed: without an answer the
 * Forward action is hidden.
 *
 * @param {string} motionId Motion uuid
 * @return {Promise<object>} The panel, as readForwardingAnswer gives it.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */
export async function fetchForwardingPanel(motionId) {
	try {
		const response = await fetch(generateUrl(forwardingPanelPath(motionId)), {
			headers: apiHeaders(),
		})
		return readForwardingAnswer(response.ok ? await response.json() : null)
	} catch {
		return readForwardingAnswer(null)
	}
}

/**
 * Forward a motion.
 *
 * @param {string} motionId Motion uuid
 * @param {{targetBodyId: string, justification: string}} request The receiving body and the reason.
 * @return {Promise<string|null>} null when it was forwarded, else the server's refusal ('' when it gave none).
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */
export async function postForward(motionId, request) {
	try {
		const response = await fetch(generateUrl(forwardPath(motionId)), {
			method: 'POST',
			headers: apiHeaders(),
			body: JSON.stringify(request),
		})
		return response.ok ? null : await refusalOf(response)
	} catch (e) {
		return e?.message || ''
	}
}

/**
 * @param {Response} response A refused forward
 * @return {Promise<string>} The server's message, or '' when it gave none.
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
 */
async function refusalOf(response) {
	const payload = await response.json().catch(() => ({}))
	return payload?.message || ''
}
