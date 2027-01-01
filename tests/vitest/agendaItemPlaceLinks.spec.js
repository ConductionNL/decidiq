/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Saving the links of an agenda item from the live meeting and the agenda
 * pages: a saved list comes back on the item, a refused save keeps the
 * links the item still has and names the server's reason.
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-008-whoever-may-edit-the-item-may-change-its-links
 */

import { describe, expect, it, vi } from 'vitest'
import {
	agendaItemLinks,
	MAX_AGENDA_ITEM_LINKS,
	saveAgendaItemLinks,
} from '../../src/utils/agendaItemLinks.js'

const SALES = {
	label: 'Sales dashboard',
	path: '/apps/launchpad/board/sales',
	newTab: false,
}
const ITEM = { id: 'i1', title: 'Sales', links: [] }

describe('agendaItemLinks', () => {
	it('gives the stored links', () => {
		expect(agendaItemLinks({ links: [SALES] })).toEqual([SALES])
	})

	it('gives no links for an item saved before links existed, or a stored value that is not a list', () => {
		expect(agendaItemLinks({})).toEqual([])
		expect(agendaItemLinks({ links: 'x' })).toEqual([])
		expect(agendaItemLinks(null)).toEqual([])
	})

	it('allows twenty links, as the server does', () => {
		expect(MAX_AGENDA_ITEM_LINKS).toBe(20)
	})
})

describe('saveAgendaItemLinks', () => {
	it('REQ-AIL-008-S3: the chair adds a link during the meeting and it is saved on the item', async () => {
		const store = {
			saveObject: vi.fn(async (type, data) => ({ ...data, updated: 'now' })),
		}
		const result = await saveAgendaItemLinks(store, {
			item: ITEM,
			links: [SALES],
			fallback: 'fallback',
		})

		expect(store.saveObject).toHaveBeenCalledWith('agenda-item', {
			...ITEM,
			links: [SALES],
		})
		expect(result.error).toBe('')
		expect(result.item.links).toEqual([SALES])
	})

	it("REQ-AIL-002-S2: a refused link keeps the item unchanged and shows the server's message", async () => {
		const message =
			'Only links to places in this Nextcloud can be added. Put other links in the description.'
		const store = {
			saveObject: vi.fn(async () => null),
			getError: () => ({ message }),
		}
		const result = await saveAgendaItemLinks(store, {
			item: ITEM,
			links: [{ label: 'Site', path: 'https://example.org', newTab: false }],
			fallback: 'fallback',
		})

		expect(result.item).toBe(ITEM)
		expect(result.item.links).toEqual([])
		expect(result.error).toBe(message)
	})

	it('REQ-AIL-008-S2: a refusal without a message shows the fallback', async () => {
		const store = {
			saveObject: vi.fn(async () => {
				throw new Error('')
			}),
		}
		const result = await saveAgendaItemLinks(store, {
			item: ITEM,
			links: [SALES],
			fallback: 'The links could not be saved.',
		})

		expect(result.item).toBe(ITEM)
		expect(result.error).toBe('The links could not be saved.')
	})
})
