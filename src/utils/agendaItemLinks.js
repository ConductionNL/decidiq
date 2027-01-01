// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { canManageAgenda } from '../services/agendaRules.js'
import { saveOrThrow } from './saveOrThrow.js'

/**
 * The most links one agenda item may carry. The server refuses more
 * (REQ-AIL-001-S3); the component stops offering "Add link" at this number.
 */
export const MAX_AGENDA_ITEM_LINKS = 20

/**
 * The links of an agenda item, as the list CnPlaceLinks shows.
 *
 * An item saved before the `links` property existed has none, and a stored
 * value that is not a list is treated the same way.
 *
 * @param {object|null} item The agenda item
 * @return {Array<{label: string, path: string, newTab: boolean}>} Its links
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
 */
export function agendaItemLinks(item) {
	return Array.isArray(item?.links) ? item.links : []
}

/**
 * Save a new list of links on an agenda item.
 *
 * The server checks every link (only places in this Nextcloud, at most 20,
 * only editors of the item) and refuses the whole save otherwise. On a
 * refusal the item is returned unchanged with the server's message, so the
 * caller shows the message and keeps the links the item still has.
 *
 * @param {object} store The nextcloud-vue object store
 * @param {object} change The save to make
 * @param {object} change.item The agenda item as it is stored now
 * @param {Array<object>} change.links The new list of links
 * @param {string} change.fallback The message to show when the server gives none
 * @return {Promise<{item: object, error: string}>} The saved item, or the unchanged item and the refusal
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-008-whoever-may-edit-the-item-may-change-its-links
 */
export async function saveAgendaItemLinks(store, { item, links, fallback }) {
	try {
		const saved = await saveOrThrow(store, 'agenda-item', { ...item, links })
		return { item: saved, error: '' }
	} catch (e) {
		return { item, error: e?.message || fallback }
	}
}

/**
 * The meeting lifecycles in which the member who added an item may still
 * change it (REQ-BLD-008); AgendaItemSubmissions::OPEN_LIFECYCLES on the server.
 */
export const SUBMITTER_LIFECYCLES = ['draft', 'scheduled']

/**
 * Whether the viewer may change an agenda item's links: the chair, the
 * secretary or an administrator, and before the meeting opens also the member
 * who added the item (REQ-AIL-008). Unknown roles count as none, so a reader
 * never gets controls the server would refuse.
 *
 * @param {object} viewer What is known about the viewer and the item
 * @param {object|null} viewer.roles The viewer's roles on the item's meeting, from my-roles
 * @param {object|null} viewer.item The agenda item
 * @param {object|null} viewer.meeting The item's meeting, when it was read
 * @param {string} viewer.userId The signed-in user's id
 * @return {boolean} True when the viewer may edit the links
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-008-whoever-may-edit-the-item-may-change-its-links
 */
export function canEditAgendaItemLinks({ roles, item, meeting, userId }) {
	if (canManageAgenda(roles)) {
		return true
	}
	const isSubmitter = Boolean(userId) && item?.submitter === userId
	return isSubmitter && Boolean(meeting) && SUBMITTER_LIFECYCLES.includes(meeting.lifecycle || 'draft')
}

