// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Where a member's agenda item stands (REQ-BLD-008, REQ-BLD-006): a proposal
 * waits off the agenda for the chair, a rejected one stays off it, and
 * members add and withdraw items only until the meeting opens.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */

/** The meeting lifecycles in which members may still add or withdraw items. */
export const MEMBER_OPEN_LIFECYCLES = ['draft', 'scheduled']

/**
 * Whether an item is a proposal that waits for the chair.
 *
 * @param {?object} item The agenda item.
 * @return {boolean}
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function isProposed(item) {
	return item?.status === 'proposed'
}

/**
 * Whether an item waits off the agenda: a proposal, or a rejected one.
 *
 * @param {?object} item The agenda item.
 * @return {boolean}
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function isOffAgenda(item) {
	return isProposed(item) || item?.status === 'rejected'
}

/**
 * The items that are on the agenda, without proposals and rejected items.
 *
 * @param {?Array<object>} items The meeting's agenda items.
 * @return {Array<object>}
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function onAgenda(items) {
	return (items || []).filter((item) => !isOffAgenda(item))
}

/**
 * The agenda as a member reads it (board DcMeeting): the items on the
 * agenda, then the proposals, each proposal numbered by its place in that
 * list, and never a rejected item.
 *
 * @param {?Array<object>} items The meeting's agenda items.
 * @return {Array<object>} The items; a proposal carries `positionNumber`.
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function withProposalsLast(items) {
	const list = items || []
	const agenda = onAgenda(list)
	const last = agenda.reduce(
		(max, item) => Math.max(max, Number(item.orderNumber) || 0),
		0,
	)
	const proposals = list
		.filter(isProposed)
		.map((item, index) => ({ ...item, positionNumber: last + index + 1 }))
	return [...agenda, ...proposals]
}

/**
 * The number shown in an agenda row: for a proposal its place in the list,
 * never the stored order number that only keeps it off the agenda.
 *
 * @param {?object} item The agenda item.
 * @return {number|string} The number, or '' for a proposal without a place.
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function shownOrderNumber(item) {
	if (isProposed(item)) {
		return item.positionNumber ?? ''
	}
	return item?.orderNumber ?? ''
}

/**
 * Whether members may still add items to a meeting in this lifecycle.
 *
 * @param {?string} lifecycle The meeting's lifecycle; unset reads as draft.
 * @return {boolean}
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function agendaOpenToMembers(lifecycle) {
	return MEMBER_OPEN_LIFECYCLES.includes(lifecycle || 'draft')
}

/**
 * Whether the user may withdraw the item: they submitted it and the meeting has not opened.
 *
 * @param {?object} item The agenda item.
 * @param {{userId: ?string, lifecycle: ?string}} context The signed-in user and the meeting's lifecycle.
 * @return {boolean}
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function mayWithdraw(item, { userId, lifecycle } = {}) {
	return (
		Boolean(userId)
		&& item?.submitter === userId
		&& agendaOpenToMembers(lifecycle)
	)
}

/**
 * A duration as a positive number, or null when it is missing, zero, negative or not a number.
 *
 * @param {number|string|undefined} value The duration the dialog holds.
 * @return {?number}
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function positiveDuration(value) {
	const duration = Number(value)
	return Number.isFinite(duration) && duration > 0 ? duration : null
}

/**
 * A text field as a trimmed string; a missing value is empty.
 *
 * @param {?string} value The field's value.
 * @return {string}
 */
function trimmed(value) {
	return String(value || '').trim()
}

/**
 * The request body of a member's add: title and description, and a positive duration when given.
 *
 * @param {{title: string, description?: string, estimatedDuration?: number|string}} payload What the dialog submitted.
 * @return {object} The request body.
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
export function memberItemBody(payload) {
	const source = payload || {}
	const body = {
		title: trimmed(source.title),
		description: trimmed(source.description),
	}
	const duration = positiveDuration(source.estimatedDuration)
	if (duration !== null) {
		body.estimatedDuration = duration
	}
	if (source.itemType) {
		body.itemType = source.itemType
	}
	return body
}
