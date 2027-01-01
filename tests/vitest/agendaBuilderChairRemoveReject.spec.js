/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * AgendaBuilder: the chair removes an item through the guarded route with a
 * confirmation, and rejects a proposal with a reason.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md
 */

import * as path from 'path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

globalThis.t = (_app, text) => text

const deleted = []
let failure = null
const component = loadSfcScript(
	path.resolve(__dirname, '../../src/components/AgendaBuilder.vue'),
	{
		'@conduction/nextcloud-vue': { CnStatusBadge: {} },
		'@nextcloud/axios': {
			default: {
				post: async () => ({ data: {} }),
				delete: async (url) => {
					deleted.push(url)
					if (failure) {
						throw failure
					}
					return { data: {} }
				},
			},
		},
		'@nextcloud/vue': { NcButton: {}, NcNoteCard: {}, NcUserBubble: {} },
		'../dialogs/AddSubItemDialog.vue': { default: {} },
		'../dialogs/AgendaItemRemoveDialog.vue': { default: {} },
		'../dialogs/ProposeAgendaItemDialog.vue': { default: {} },
		'../dialogs/RecurringItemsDialog.vue': { default: {} },
		'../dialogs/RejectProposalDialog.vue': { default: {} },
		'../dialogs/SpokespersonDialog.vue': { default: {} },
		'../services/agendaRules.js': {
			buildAgendaTree: (items) => items,
			flattenTree: (tree) => tree,
			missingStatutoryItems: () => [],
		},
		'../services/recurringAgendaItems.js': {
			fetchRecurringAgendaItems: async () => [],
		},
		'../store/store.js': { useObjectStore: () => ({}) },
		'../utils/saveOrThrow.js': { saveOrThrow: async (_s, _t, o) => o },
		'../utils/statusLabels.js': { itemTypeLabel: (type) => type },
	},
)

globalThis.OC = { generateUrl: (url) => '/index.php' + url, requestToken: 'rt' }

afterEach(() => {
	vi.unstubAllGlobals()
	deleted.length = 0
	failure = null
})

/**
 * A builder of one meeting with a remove dialog whose results are recorded.
 *
 * @return {{vm: object, emits: Array, results: Array}} The instance and what it reported.
 */
function recorded() {
	const vm = instanceOf(component, { meetingId: 'meeting-7' })
	const emits = []
	const results = []
	vm.$emit = (...args) => emits.push(args)
	vm.$refs = { removeDialog: { setResult: (r) => results.push(r) } }
	return { vm, emits, results }
}

describe('agenda-builder: the chair removes an item', () => {
	it('offers Remove to the chair of a meeting in session only', () => {
		const offered = (props) =>
			component.computed.canRemoveItem.call(
				instanceOf(component, { meetingId: 'meeting-7', ...props }),
			)

		expect(offered({ isChair: true, lifecycle: 'opened' })).toBe(true)
		expect(offered({ isChair: false, lifecycle: 'opened' })).toBe(false)
		for (const lifecycle of ['draft', 'scheduled', 'paused', 'closed']) {
			expect(offered({ isChair: true, lifecycle })).toBe(false)
		}
	})

	it('deletes through the chair route, confirms in the dialog and reloads', async () => {
		const { vm, emits, results } = recorded()

		await vm.confirmRemove({ id: 'ai-3', title: 'Budget' })

		expect(deleted).toEqual(['/index.php/apps/decidiq/api/agendas/meeting-7/items/ai-3'])
		expect(results).toEqual([{ success: true }])
		expect(emits).toEqual([['item-updated', 'ai-3']])
	})

	it('shows the refusal in the dialog and keeps the item when the route refuses', async () => {
		failure = { response: { data: { message: 'Only the chair may remove items.' } } }
		const { vm, emits, results } = recorded()

		await vm.confirmRemove({ id: 'ai-3', title: 'Budget' })

		expect(results).toEqual([{ error: 'Only the chair may remove items.' }])
		expect(emits).toEqual([])
	})

	it('says the item could not be removed when the route gives no message', async () => {
		failure = new Error('network')
		const { vm, results } = recorded()

		await vm.confirmRemove({ id: 'ai-3', title: 'Budget' })

		expect(results).toEqual([{ error: 'The agenda item could not be removed.' }])
	})
})

describe('agenda-builder: the chair rejects a proposal with a reason', () => {
	it('sends the typed reason to the proposal route and closes the dialog', async () => {
		const fetchMock = vi.fn(async () => ({ ok: true, status: 200 }))
		vi.stubGlobal('fetch', fetchMock)
		const { vm } = recorded()
		vm.rejectTarget = { id: 'ai-9', title: 'Parking' }

		await vm.confirmReject('Not for this meeting')

		expect(vm.rejectTarget).toBeNull()
		const [url, init] = fetchMock.mock.calls[0]
		expect(url).toBe('/index.php/apps/decidiq/api/agendas/meeting-7/items/ai-9/proposal')
		expect(JSON.parse(init.body)).toEqual({
			decision: 'reject',
			reason: 'Not for this meeting',
		})
	})
})
