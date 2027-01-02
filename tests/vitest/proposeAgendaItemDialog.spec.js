/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The add dialog of the live agenda (board DcLiveMeeting): the chair's add
 * sends a type and a duration with the title; a member's proposal sends only
 * its title and description, as before.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
 */

import * as path from 'path'
import { describe, expect, it } from 'vitest'
import { positiveDuration } from '../../src/utils/agendaProposals.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

globalThis.t = (_app, text) => text

const component = loadSfcScript(
	path.resolve(__dirname, '../../src/dialogs/ProposeAgendaItemDialog.vue'),
	{
		'@conduction/nextcloud-vue': { CnDialog: {} },
		'@nextcloud/vue': {
			NcButton: {},
			NcSelect: {},
			NcTextArea: {},
			NcTextField: {},
		},
		'../utils/agendaProposals.js': { positiveDuration },
		'../utils/statusLabels.js': { itemTypeLabel: (type) => `label:${type}` },
	},
)

describe('agenda-live-management: the add dialog of the live agenda', () => {
	it('scenario: the chair adds an item with a type and a duration', () => {
		const vm = instanceOf(component, { direct: true, nextNumber: 7 })
		vm.title = 'Parkeren'
		vm.description = 'Vraag van de wijkraad'
		vm.itemType = { id: 'decision', label: 'label:decision' }
		vm.estimatedDuration = '15'

		expect(vm.payload()).toEqual({
			title: 'Parkeren',
			description: 'Vraag van de wijkraad',
			itemType: 'decision',
			estimatedDuration: 15,
		})
	})

	it('scenario: the chair leaves the duration empty and keeps the default type', () => {
		const vm = instanceOf(component, { direct: true, nextNumber: 7 })
		vm.title = 'Rondvraag'
		for (const duration of ['', '0', '-5', 'abc']) {
			vm.estimatedDuration = duration
			expect(vm.payload()).toEqual({
				title: 'Rondvraag',
				description: '',
				itemType: 'discussion',
			})
		}
	})

	it('scenario: a member proposal sends only its title and description', () => {
		const vm = instanceOf(component, { direct: false })
		vm.title = 'Bankje'
		vm.description = 'Bij de haven'
		vm.estimatedDuration = '10'

		expect(vm.payload()).toEqual({
			title: 'Bankje',
			description: 'Bij de haven',
		})
	})

	it('scenario: a member adding before the opening sends a duration but no type (REQ-BLD-008)', () => {
		const vm = instanceOf(component, { member: true })
		vm.title = 'Thuiswerkvergoeding 2027'
		vm.description = 'Voorstel uit de mail'
		vm.estimatedDuration = '15'

		expect(vm.payload()).toEqual({
			title: 'Thuiswerkvergoeding 2027',
			description: 'Voorstel uit de mail',
			estimatedDuration: 15,
		})
	})

	it('scenario: the type choice shows the translated labels', () => {
		const options = component.computed.typeOptions.call({})
		expect(options).toEqual([
			{ id: 'informational', label: 'label:informational' },
			{ id: 'discussion', label: 'label:discussion' },
			{ id: 'decision', label: 'label:decision' },
		])
	})
})
