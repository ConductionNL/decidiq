// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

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
