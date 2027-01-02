/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * AgendaBuilder's proposal inbox: the chair's accept and reject go to the
 * guarded proposal route, which checks the chair server-side, instead of
 * writing the agenda item straight through the object store.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md
 */

import * as path from 'path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import * as agendaProposals from '../../src/utils/agendaProposals.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

globalThis.t = (_app, text) => text

const saves = []
const component = loadSfcScript(
	path.resolve(__dirname, '../../src/components/AgendaBuilder.vue'),
	{
		'@conduction/nextcloud-vue': { CnStatusBadge: {} },
		'@nextcloud/axios': { default: { post: async () => ({ data: {} }) } },
		'@nextcloud/vue': { NcButton: {}, NcNoteCard: {}, NcUserBubble: {} },
		'../dialogs/AddSubItemDialog.vue': { default: {} },
		'../dialogs/ProposeAgendaItemDialog.vue': { default: {} },
		'../dialogs/RejectProposalDialog.vue': { default: {} },
		'../dialogs/RecurringItemsDialog.vue': { default: {} },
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
		'../utils/agendaProposals.js': agendaProposals,
		'../utils/saveOrThrow.js': {
			saveOrThrow: async (_store, schema, object) => {
				saves.push({ schema, object })
				return object
			},
		},
		'../utils/statusLabels.js': { itemTypeLabel: (type) => type },
	},
)

/**
 * The builder of one meeting.
 *
 * @return {object} The instance.
 */
function builder() {
	const vm = instanceOf(component, { meetingId: 'meeting-7' })
	vm.$emit = () => {}
	return vm
}

globalThis.OC = { generateUrl: (url) => '/index.php' + url, requestToken: 'rt' }

afterEach(() => {
	vi.unstubAllGlobals()
	saves.length = 0
})

/**
 * A builder whose emits are recorded.
 *
 * @return {{vm: object, emits: Array}} The instance and its emits.
 */
function recorded() {
	const vm = builder()
	const emits = []
	vm.$emit = (...args) => emits.push(args)
	return { vm, emits }
}

describe('agenda-builder: the chair decides a proposal through the guarded route', () => {
	it('accepting puts the decision to the proposal route and reloads the item', async () => {
		const fetchMock = vi.fn(async () => ({ ok: true, status: 200 }))
		vi.stubGlobal('fetch', fetchMock)
		const { vm, emits } = recorded()

		await vm.approveProposal({ id: 'ai-9', status: 'proposed' })

		expect(fetchMock).toHaveBeenCalledTimes(1)
		const [url, init] = fetchMock.mock.calls[0]
		expect(url).toBe(
			'/index.php/apps/decidiq/api/agendas/meeting-7/items/ai-9/proposal',
		)
		expect(init.method).toBe('PUT')
		expect(init.headers.requesttoken).toBe('rt')
		expect(JSON.parse(init.body)).toEqual({ decision: 'accept', reason: '' })
		expect(emits).toEqual([['itemUpdated', 'ai-9']])
		expect(saves).toEqual([])
	})

	it('rejecting sends the reason, and a refusal by the server changes nothing', async () => {
		const fetchMock = vi.fn(async () => ({ ok: false, status: 403 }))
		vi.stubGlobal('fetch', fetchMock)
		vi.spyOn(console, 'error').mockImplementation(() => {})
		const { vm, emits } = recorded()

		await vm.rejectProposal({ id: 'ai-9', status: 'proposed' }, 'Too late')

		expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({
			decision: 'reject',
			reason: 'Too late',
		})
		expect(emits).toEqual([])
		expect(saves).toEqual([])
	})
})
