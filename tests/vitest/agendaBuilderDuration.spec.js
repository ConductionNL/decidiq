/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scenarios of agenda-builder on the total duration the builder header shows:
 * the sum of the items' estimated minutes, leaving out an item with no duration.
 *
 * @spec openspec/specs/agenda-builder/spec.md
 */

import * as path from 'path'
import { describe, expect, it } from 'vitest'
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
 * The builder of one meeting holding these items.
 *
 * @param {Array<object>} items The agenda items.
 *
 * @return {object} The instance.
 */
function builderWith(items) {
	const vm = instanceOf(component, { meetingId: 'meeting-7' })
	vm.localItems = items
	return vm
}

describe('agenda-builder: total duration', () => {
	it('scenario: total meeting duration shown sums the estimated minutes', () => {
		const vm = builderWith(
			[5, 10, 45, 60, 10].map((min, i) => ({
				id: `item-${i}`,
				estimatedDuration: min,
			})),
		)

		expect(component.computed.totalDuration.call(vm)).toBe(130)
	})

	it('scenario: an item without duration is excluded from the total sum', () => {
		const vm = builderWith([
			{ id: 'a', estimatedDuration: 5 },
			{ id: 'b' },
			{ id: 'c', estimatedDuration: null },
			{ id: 'd', estimatedDuration: 10 },
		])

		expect(component.computed.totalDuration.call(vm)).toBe(15)
	})
})
