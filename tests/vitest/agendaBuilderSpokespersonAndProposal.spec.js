/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scenarios of agenda-builder on what the builder writes: a spokesperson is a
 * relation from the agenda item to the participant and is removed as one, and
 * a proposal is an agenda item with status voorstel that lands in the chair's
 * proposal inbox, not on the agenda.
 *
 * @spec openspec/specs/agenda-builder/spec.md
 */

import * as path from 'path'
import { describe, expect, it } from 'vitest'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

globalThis.t = (_app, text) => text

const saves = []
const component = loadSfcScript(
	path.resolve(__dirname, '../../src/components/AgendaBuilder.vue'),
	{
		'@conduction/nextcloud-vue': { CnStatusBadge: {} },
		'@nextcloud/vue': { NcButton: {}, NcNoteCard: {}, NcUserBubble: {} },
		'../dialogs/AddSubItemDialog.vue': { default: {} },
		'../dialogs/ProposeAgendaItemDialog.vue': { default: {} },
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

describe('agenda-builder: spokesperson and proposals', () => {
	it('scenario: assign spokesperson saves a spokesperson relation to the participant', async () => {
		saves.length = 0
		const item = {
			id: 'item-3',
			title: 'Bestemmingsplan Centrum',
			relations: { meeting: [{ id: 'meeting-7' }] },
		}

		await builder().assignSpokesperson(item, { id: 'participant-anna' })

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

		await builder().removeSpokesperson(item)

		expect(saves[0].object.relations).toEqual({
			meeting: [{ id: 'meeting-7' }],
		})
		expect(builder().getSpokesperson(saves[0].object)).toBeNull()
	})

	it('scenario: participant submits a proposal, which lands in the chair inbox and not on the agenda', async () => {
		saves.length = 0
		await builder().submitProposal({
			title: 'Parkeren Oude Haven',
			description: 'Graag bespreken',
		})

		const proposal = saves[0].object
		expect(proposal).toMatchObject({
			title: 'Parkeren Oude Haven',
			status: 'voorstel',
			meeting: 'meeting-7',
			relations: { meeting: [{ id: 'meeting-7' }] },
		})

		const vm = builder()
		vm.localItems = [{ id: 'item-1', title: 'Opening' }, proposal]
		expect(component.computed.proposalItems.call(vm)).toEqual([proposal])
		expect(component.computed.agendaTree.call(vm)).toEqual([
			{ id: 'item-1', title: 'Opening' },
		])
	})
})
