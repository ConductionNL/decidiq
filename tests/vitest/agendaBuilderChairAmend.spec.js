/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scenarios of agenda-live-management (REQ-LIV-001): the chair adds and removes
 * items of a meeting in session from the builder; everyone else does not see the
 * controls, and a refusal from the guarded route reaches the confirm dialog.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
 */

import * as path from 'path'
import { describe, expect, it } from 'vitest'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

globalThis.t = (_app, text) => text

const deletes = []
const axiosAnswer = { error: null }
const component = loadSfcScript(
	path.resolve(__dirname, '../../src/components/AgendaBuilder.vue'),
	{
		'@conduction/nextcloud-vue': { CnDeleteDialog: {}, CnStatusBadge: {} },
		'@nextcloud/axios': {
			default: {
				delete: async (url) => {
					deletes.push(url)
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
		'../utils/saveOrThrow.js': { saveOrThrow: async () => ({}) },
		'../utils/statusLabels.js': { itemTypeLabel: (type) => type },
	},
)

/**
 * A builder for one meeting.
 *
 * @param {object} props Props on top of the meeting.
 * @param {Array} emitted Collects the emitted events.
 * @return {object} The instance.
 */
function builder(props = {}, emitted = []) {
	const vm = instanceOf(component, { meetingId: 'meeting-7', ...props })
	vm.$emit = (name, payload) => emitted.push([name, payload])
	vm.$refs = {}
	return vm
}

describe('agenda-live-management: the chair amends the agenda', () => {
	it('scenario: add and remove are offered to the chair of a meeting in session only', () => {
		const offered = (props) =>
			component.computed.canChairAmend.call(builder(props))

		expect(offered({ isChair: true, lifecycle: 'opened' })).toBe(true)
		expect(offered({ isChair: false, lifecycle: 'opened' })).toBe(false)
		for (const lifecycle of ['draft', 'scheduled', 'paused', 'closed']) {
			expect(offered({ isChair: true, lifecycle })).toBe(false)
		}
	})

	it("scenario: the remove dialog names the item's place on the agenda", () => {
		const vm = builder({ isChair: true, lifecycle: 'opened' })
		vm.t = (_app, text, vars = {}) =>
			text.replace(/{(\w+)}/g, (_m, key) => vars[key])
		const eyebrow = (target) => {
			vm.removeTarget = target
			return component.computed.removeEyebrow.call(vm)
		}

		expect(eyebrow({ id: 'item-4', title: 'Rondvraag', orderNumber: 4 })).toBe(
			'Agenda item 4',
		)
		expect(eyebrow({ id: 'item-4', title: 'Rondvraag' })).toBe('')
		expect(eyebrow(null)).toBe('')
	})

	// @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#scenario-the-row-and-the-remove-dialog-name-who-submitted-the-item
	it('scenario: the dialog and the row name the participant who submitted the item', () => {
		const vm = builder({
			isChair: true,
			lifecycle: 'opened',
			participants: [
				{ nextcloudUserId: 'marleen', displayName: 'Marleen' },
				{ nextcloudUserId: 'ruben', displayName: 'Ruben' },
			],
		})
		vm.t = (_app, text, vars = {}) =>
			text.replace(/{(\w+)}/g, (_m, key) => vars[key])
		const byMarleen = { id: 'item-4', '@self': { owner: 'marleen' } }
		const byOutsider = { id: 'item-5', '@self': { owner: 'someone-else' } }

		expect(vm.submitterOf(byMarleen)).toBe('Marleen')
		expect(vm.submitterOf(byOutsider)).toBe('')
		expect(vm.submitterOf({ id: 'item-6' })).toBe('')
		expect(vm.submitterOf(null)).toBe('')

		vm.removeTarget = byMarleen
		expect(component.computed.removeDescription.call(vm)).toBe(
			'The item was submitted by Marleen. The other items are renumbered.',
		)
		vm.removeTarget = byOutsider
		expect(component.computed.removeDescription.call(vm)).toBe(
			'The other items are renumbered.',
		)
	})

	it('scenario: the chair removes an item with confirmation, through the guarded route', async () => {
		deletes.length = 0
		axiosAnswer.error = null
		globalThis.OC = { generateUrl: (url) => `/index.php${url}` }
		const emitted = []
		const results = []
		const vm = builder({ isChair: true, lifecycle: 'opened' }, emitted)
		vm.$refs.removeDialog = { setResult: (result) => results.push(result) }
		vm.removeTarget = { id: 'item-4', title: 'Rondvraag' }

		await vm.confirmRemove()

		expect(deletes).toEqual([
			'/index.php/apps/decidiq/api/agendas/meeting-7/items/item-4',
		])
		expect(results).toEqual([{ success: true }])
		expect(emitted).toEqual([['itemUpdated', 'item-4']])
	})

	it('scenario: a refusal is shown in the dialog and the agenda is not reloaded', async () => {
		deletes.length = 0
		axiosAnswer.error = {
			response: {
				status: 403,
				data: { message: 'Only the chair may change the agenda' },
			},
		}
		const emitted = []
		const results = []
		const vm = builder({ isChair: false, lifecycle: 'opened' }, emitted)
		vm.$refs.removeDialog = { setResult: (result) => results.push(result) }
		vm.removeTarget = { id: 'item-4', title: 'Rondvraag' }

		await vm.confirmRemove()

		expect(results).toEqual([{ error: 'Only the chair may change the agenda' }])
		expect(emitted).toEqual([])
	})

	it("scenario: rejecting a proposal sends the chair's reason to the guarded route", async () => {
		const requests = []
		globalThis.OC = {
			generateUrl: (url) => `/index.php${url}`,
			requestToken: 'token',
		}
		globalThis.fetch = async (url, options) => {
			requests.push({
				url,
				body: JSON.parse(options.body),
				method: options.method,
			})
			return { ok: true }
		}
		const emitted = []
		const vm = builder({ isChair: true }, emitted)
		vm.rejectTarget = { id: 'item-9', title: 'Parkeren' }

		await vm.confirmReject('  Past niet bij deze vergadering ')

		expect(vm.rejectTarget).toBeNull()
		expect(requests).toEqual([
			{
				url: '/index.php/apps/decidiq/api/agendas/meeting-7/items/item-9/proposal',
				method: 'PUT',
				body: {
					decision: 'reject',
					reason: 'Past niet bij deze vergadering',
				},
			},
		])
		expect(emitted).toEqual([['itemUpdated', 'item-9']])
	})
})
