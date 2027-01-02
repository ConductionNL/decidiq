/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scenarios of agenda-builder on what the builder writes: a spokesperson is a
 * relation from the agenda item to the participant and is removed as one, and
 * a member's item is posted to the guarded agenda route, and a proposal (status
 * proposed) lands in the chair's proposal inbox, not on the agenda.
 *
 * @spec openspec/specs/agenda-builder/spec.md
 */

import * as path from 'path'
import { describe, expect, it } from 'vitest'
import * as agendaProposals from '../../src/utils/agendaProposals.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

globalThis.t = (_app, text) => text

const saves = []
const posts = []
const axiosAnswer = { error: null }
const component = loadSfcScript(
	path.resolve(__dirname, '../../src/components/AgendaBuilder.vue'),
	{
		'@conduction/nextcloud-vue': { CnStatusBadge: {} },
		'@nextcloud/axios': {
			default: {
				post: async (url, data) => {
					posts.push({ url, data })
					if (axiosAnswer.error) {
						throw axiosAnswer.error
					}
					return { data: {} }
				},
			},
		},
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

// What the builders emitted, in order; LiveMeeting listens with @itemUpdated.
const emitted = []

/**
 * The builder of one meeting.
 *
 * @return {object} The instance.
 */
function builder() {
	const vm = instanceOf(component, { meetingId: 'meeting-7' })
	vm.$emit = (name, payload) => emitted.push([name, payload])
	return vm
}

describe('agenda-builder: spokesperson and proposals', () => {
	it('scenario: assign spokesperson saves a spokesperson relation to the participant', async () => {
		saves.length = 0
		const item = {
			id: 'item-3',
			title: 'Bestemmingsplan Centrum',
			relations: { meeting: [{ id: 'meeting-7' }] },
		}

		emitted.length = 0
		await builder().assignSpokesperson(item, { id: 'participant-anna' })
		expect(emitted).toEqual([['itemUpdated', 'item-3']])

		expect(saves).toHaveLength(1)
		expect(saves[0].schema).toBe('agenda-item')
		expect(saves[0].object.relations).toEqual({
			meeting: [{ id: 'meeting-7' }],
			spokesperson: [{ id: 'participant-anna' }],
		})
		expect(
			builder().getSpokesperson({
				relations: { spokesperson: [{ id: 'p', owner: 'anna' }] },
			}),
		).toBe('anna')
	})

	it('scenario: remove spokesperson deletes the relation, leaving the item without one', async () => {
		saves.length = 0
		const item = {
			id: 'item-3',
			relations: {
				meeting: [{ id: 'meeting-7' }],
				spokesperson: [{ id: 'participant-anna', owner: 'anna' }],
			},
		}

		emitted.length = 0
		await builder().removeSpokesperson(item)
		expect(emitted).toEqual([['itemUpdated', 'item-3']])

		expect(saves[0].object.relations).toEqual({
			meeting: [{ id: 'meeting-7' }],
		})
		expect(builder().getSpokesperson(saves[0].object)).toBeNull()
	})

	it("scenario: the chair's add sends the item's type and duration to the guarded route", async () => {
		posts.length = 0
		axiosAnswer.error = null
		globalThis.OC = {
			generateUrl: (url) => `/index.php${url}`,
			requestToken: 'token',
		}

		await builder().submitProposal({
			title: 'Parkeren',
			description: '',
			itemType: 'decision',
			estimatedDuration: 15,
		})
		expect(posts).toHaveLength(1)
		expect(posts[0].data).toEqual({
			title: 'Parkeren',
			description: '',
			itemType: 'decision',
			estimatedDuration: 15,
		})
	})

	it('scenario: a member adds an item through the guarded route; a proposal lands in the chair inbox and not on the agenda', async () => {
		saves.length = 0
		posts.length = 0
		axiosAnswer.error = null
		globalThis.OC = {
			generateUrl: (url) => `/index.php${url}`,
			requestToken: 'token',
		}

		emitted.length = 0
		await builder().submitProposal({
			title: 'Parkeren Oude Haven',
			description: 'Graag bespreken',
		})
		expect(emitted).toEqual([['itemUpdated', null]])

		expect(saves).toHaveLength(0)
		expect(posts).toHaveLength(1)
		expect(posts[0].url).toBe(
			'/index.php/apps/decidiq/api/agendas/meeting-7/items',
		)
		expect(posts[0].data).toEqual({
			title: 'Parkeren Oude Haven',
			description: 'Graag bespreken',
		})

		const proposal = {
			id: 'item-2',
			title: 'Parkeren Oude Haven',
			status: 'proposed',
		}
		const rejected = { id: 'item-3', title: 'Oud punt', status: 'rejected' }
		const vm = builder()
		vm.localItems = [{ id: 'item-1', title: 'Opening' }, proposal, rejected]
		expect(component.computed.proposalItems.call(vm)).toEqual([proposal])
		expect(component.computed.agendaTree.call(vm)).toEqual([
			{ id: 'item-1', title: 'Opening' },
		])
	})

	it('scenario: adding closes when the meeting opens, and the refusal is shown', async () => {
		axiosAnswer.error = {
			response: {
				status: 403,
				data: {
					message:
						'The meeting has started; ask the chair to add the item',
				},
			},
		}

		const vm = builder()
		for (const lifecycle of ['draft', 'scheduled']) {
			vm.lifecycle = lifecycle
			expect(component.computed.canAddItem.call(vm)).toBe(true)
		}
		for (const lifecycle of ['opened', 'paused', 'closed']) {
			vm.lifecycle = lifecycle
			expect(component.computed.canAddItem.call(vm)).toBe(false)
		}

		await vm.submitProposal({ title: 'Te laat' })
		expect(vm.submitError).toBe(
			'The meeting has started; ask the chair to add the item',
		)
	})

	it('scenario: the items the builder creates name the body, so its chair may create them', () => {
		const vm = builder()
		expect(vm.bodyFields()).toEqual({})
		vm.governanceBody = 'body-3'
		expect(vm.bodyFields()).toEqual({ governanceBody: 'body-3' })
	})
})

describe('agenda-builder: the changes the live meeting refreshes on', () => {
	it('scenario: a new sub-item makes the live meeting reload the agenda', async () => {
		saves.length = 0
		emitted.length = 0
		const vm = builder()
		vm.localItems = [{ id: 'item-1', orderNumber: 2 }]
		vm.addSubItemDialog = { open: true, parent: { id: 'item-1' } }

		await vm.createSubItem({
			title: 'Toelichting',
			itemType: 'discussion',
			estimatedDuration: 5,
		})

		expect(saves[0].object.parentItem).toBe('item-1')
		expect(saves[0].object.orderNumber).toBe(3)
		expect(emitted).toEqual([['itemUpdated', null]])
	})

	it('scenario: added recurring items make the live meeting reload the agenda', async () => {
		saves.length = 0
		emitted.length = 0
		const vm = builder()
		vm.localItems = []
		vm.recurringItems = [
			{
				id: 'rec-1',
				title: 'Opening',
				itemType: 'opening',
				estimatedDuration: 2,
			},
		]

		await vm.addSelectedRecurring(['rec-1', 'unknown'])

		expect(saves).toHaveLength(1)
		expect(saves[0].object.isRecurring).toBe(true)
		expect(emitted).toEqual([['itemUpdated', null]])
	})
})
