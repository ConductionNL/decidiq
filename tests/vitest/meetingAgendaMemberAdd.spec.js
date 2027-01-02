/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A member adds an item from the meeting's agenda tab (REQ-BLD-008, board
 * DcMeeting): the member dialog posts to the guarded route instead of the
 * object form, adding closes once the meeting opened, a proposal shows
 * with its place in the list (never 999), and a member gets Withdraw on their own item but no
 * Edit or Delete.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */

import * as path from 'path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import * as jsonRequests from '../../src/components/tabs/jsonRequests.js'
import * as agendaRules from '../../src/services/agendaRules.js'
import * as agendaCopy from '../../src/utils/agendaCopy.js'
import * as agendaItemTypeFields from '../../src/utils/agendaItemTypeFields.js'
import * as agendaProposals from '../../src/utils/agendaProposals.js'
import * as agendaPublication from '../../src/utils/agendaPublication.js'
import * as closedAgendaPlaceholders from '../../src/utils/closedAgendaPlaceholders.js'
import * as requestHeaders from '../../src/utils/requestHeaders.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

const ICONS = [
	'ArrowDown',
	'ArrowUp',
	'ContentCopy',
	'DragVertical',
	'EyeOutline',
	'Gavel',
	'Pencil',
	'Plus',
	'Presentation',
	'TrashCanOutline',
	'Undo',
]

const modules = {
	'@conduction/nextcloud-vue': {},
	'@nextcloud/auth': { getCurrentUser: () => ({ uid: 'marleen' }) },
	'@nextcloud/router': { generateUrl: (url) => `/index.php${url}` },
	'@nextcloud/vue': { NcButton: {} },
	'../../dialogs/AccessibilityGateDialog.vue': { default: {} },
	'../../dialogs/AgendaCopyDialog.vue': { default: {} },
	'../../dialogs/ProposeAgendaItemDialog.vue': { default: {} },
	'../AgendaItemTypeFields.vue': { default: {} },
	'../../services/agendaRules.js': agendaRules,
	'../../utils/agendaCopy.js': agendaCopy,
	'../../utils/agendaItemTypeFields.js': agendaItemTypeFields,
	'../../utils/agendaProposals.js': agendaProposals,
	'../../utils/agendaPublication.js': agendaPublication,
	'../../utils/annotations.js': { countOf: () => 0 },
	'../../utils/closedAgendaPlaceholders.js': closedAgendaPlaceholders,
	'../../utils/documentAccessibility.js': { gateRefusal: () => null },
	'../../utils/formalities.js': { formalityUrl: () => '' },
	'../../utils/requestHeaders.js': requestHeaders,
	'../../utils/saveOrThrow.js': { saveOrThrow: async () => ({}) },
	'../../store/annotation.js': {
		useAnnotationStore: () => ({ loadCounts: async () => ({}) }),
	},
	'./jsonRequests.js': jsonRequests,
	'./useRelationStore.js': { ensureRelationType: () => ({}) },
}
for (const icon of ICONS) {
	modules[`vue-material-design-icons/${icon}.vue`] = { default: {} }
}

const component = loadSfcScript(
	path.resolve(__dirname, '../../src/components/tabs/MeetingAgendaTab.vue'),
	modules,
)

/**
 * The tab for one meeting, with its computed properties as getters.
 *
 * @param {object} state The caller's roles and the meeting.
 * @return {object} The instance.
 */
function tab({ myRoles = { chair: false }, meeting = null } = {}) {
	const vm = instanceOf(component, { objectId: 'meeting-1' })
	for (const [name, fn] of Object.entries(component.computed)) {
		Object.defineProperty(vm, name, { get: fn.bind(vm) })
	}
	vm.myRoles = myRoles
	vm.meeting = meeting
	vm.refresh = vi.fn(async () => {})
	vm.openCreate = vi.fn(async () => {})
	return vm
}

/**
 * A fetch answer.
 *
 * @param {number} status The HTTP status.
 * @param {object} body The JSON body.
 * @return {object} The response.
 */
function answer(status, body = {}) {
	return { ok: status < 300, status, json: async () => body }
}

afterEach(() => {
	delete globalThis.window
	delete globalThis.fetch
	delete globalThis.OC
})

describe('REQ-BLD-008: a member adds items from the agenda tab', () => {
	it('opens the member dialog for a member and the object form for the chair', () => {
		const member = tab({ meeting: { lifecycle: 'scheduled' } })
		member.openAdd()
		expect(member.memberAddOpen).toBe(true)
		expect(member.openCreate).not.toHaveBeenCalled()

		const chair = tab({
			myRoles: { chair: true },
			meeting: { lifecycle: 'scheduled' },
		})
		chair.openAdd()
		expect(chair.memberAddOpen).toBe(false)
		expect(chair.openCreate).toHaveBeenCalled()
	})

	it('posts the member item to the guarded route and reloads the agenda', async () => {
		globalThis.OC = { requestToken: 'tok' }
		globalThis.fetch = vi.fn(async () => answer(201, { id: 'item-9' }))
		const vm = tab({ meeting: { lifecycle: 'scheduled' } })
		vm.memberAddOpen = true

		await vm.submitMemberItem({
			title: ' Home working allowance ',
			description: 'From the mail of 3 January',
			estimatedDuration: 15,
		})

		const [url, options] = globalThis.fetch.mock.calls[0]
		expect(url).toBe('/index.php/apps/decidiq/api/agendas/meeting-1/items')
		expect(options.method).toBe('POST')
		expect(JSON.parse(options.body)).toEqual({
			title: 'Home working allowance',
			description: 'From the mail of 3 January',
			estimatedDuration: 15,
		})
		expect(vm.memberAddOpen).toBe(false)
		expect(vm.memberError).toBe('')
		expect(vm.refresh).toHaveBeenCalled()
	})

	it('shows the refusal of the route when the meeting has started', async () => {
		globalThis.OC = { requestToken: 'tok' }
		globalThis.fetch = vi.fn(async () =>
			answer(403, {
				message: 'The meeting has started; ask the chair to add the item',
			}),
		)
		const vm = tab({ meeting: { lifecycle: 'scheduled' } })

		await vm.submitMemberItem({ title: 'Late item' })

		expect(vm.memberError).toBe(
			'The meeting has started; ask the chair to add the item',
		)
		expect(vm.refresh).not.toHaveBeenCalled()
	})

	it('closes adding for a member once the meeting opened, never for the chair', () => {
		expect(tab({ meeting: { lifecycle: 'scheduled' } }).memberAddClosed).toBe(
			false,
		)
		expect(tab({ meeting: { lifecycle: 'draft' } }).memberAddClosed).toBe(false)
		expect(tab({ meeting: { lifecycle: 'opened' } }).memberAddClosed).toBe(true)
		expect(tab({ meeting: null }).memberAddClosed).toBe(false)
		expect(
			tab({ myRoles: { chair: true }, meeting: { lifecycle: 'opened' } })
				.memberAddClosed,
		).toBe(false)
	})

	it('offers a member Withdraw on their own item before the opening, and no Edit or Delete', () => {
		const vm = tab({ meeting: { lifecycle: 'scheduled' } })
		const byLabel = Object.fromEntries(
			vm.rowActions.map((action) => [action.label, action]),
		)
		const own = { id: 'item-6', submitter: 'marleen' }
		const other = { id: 'item-5', submitter: 'remco' }

		expect(byLabel.Withdraw.visible(own)).toBe(true)
		expect(byLabel.Withdraw.visible(other)).toBe(false)
		expect(byLabel.Edit.visible(own)).toBe(false)
		expect(byLabel.Delete.visible(own)).toBe(false)

		vm.meeting = { lifecycle: 'opened' }
		expect(byLabel.Withdraw.visible(own)).toBe(false)

		const chair = tab({
			myRoles: { chair: true },
			meeting: { lifecycle: 'scheduled' },
		})
		const chairActions = Object.fromEntries(
			chair.rowActions.map((action) => [action.label, action]),
		)
		expect(chairActions.Edit.visible(own)).toBe(true)
		expect(chairActions.Delete.visible(own)).toBe(true)
		expect(chairActions.Withdraw.visible(own)).toBe(false)
	})

	it('withdraws through the guarded DELETE route', async () => {
		globalThis.OC = { requestToken: 'tok' }
		globalThis.fetch = vi.fn(async () => answer(200, { withdrawn: 'item-6' }))
		globalThis.window = { OC: globalThis.OC }
		const vm = tab({ meeting: { lifecycle: 'scheduled' } })

		await vm.withdrawItem({ id: 'item-6' })

		const [url, options] = globalThis.fetch.mock.calls[0]
		expect(url).toBe(
			'/index.php/apps/decidiq/api/agendas/meeting-1/items/item-6',
		)
		expect(options.method).toBe('DELETE')
		expect(vm.refresh).toHaveBeenCalled()
	})

	it('opens the item page, not the edit form, when a member clicks a row', () => {
		const vm = tab({ meeting: { lifecycle: 'scheduled' } })
		vm.openItem = vi.fn()
		vm.openEdit = vi.fn()
		vm.onRowClick({ id: 'item-1' })
		expect(vm.openItem).toHaveBeenCalledWith({ id: 'item-1' })
		expect(vm.openEdit).not.toHaveBeenCalled()
	})
})

describe('REQ-BLD-008: where a member item stands', () => {
	it('lists proposals after the agenda, numbered by their place, and leaves rejected items out', () => {
		const items = [
			{ id: 'p', status: 'proposed', orderNumber: 999 },
			{ id: 'a', orderNumber: 1 },
			{ id: 'r', status: 'rejected', orderNumber: 999 },
			{ id: 'b', status: 'accepted', orderNumber: 2 },
		]
		expect(agendaProposals.withProposalsLast(items).map((i) => i.id)).toEqual(
			['a', 'b', 'p'],
		)
		expect(agendaProposals.onAgenda(items).map((i) => i.id)).toEqual([
			'a',
			'b',
		])
		const listed = agendaProposals.withProposalsLast([
			...items,
			{ id: 'q', status: 'proposed', orderNumber: 999 },
		])
		expect(listed.map((i) => agendaProposals.shownOrderNumber(i))).toEqual([
			1, 2, 3, 4,
		])
		expect(agendaProposals.shownOrderNumber(items[0])).toBe('')
		expect(agendaProposals.shownOrderNumber(items[3])).toBe(2)
	})

	it('numbers copied items after the agenda, not after a proposal', () => {
		const vm = tab()
		vm.rawRows = [
			{ id: 'a', orderNumber: 1 },
			{ id: 'p', status: 'proposed', orderNumber: 999 },
		]
		expect(agendaCopy.nextOrderNumber(agendaProposals.onAgenda(vm.rawRows))).toBe(
			2,
		)
		expect(vm.orderableRows().map((row) => row.id)).toEqual(['a'])
	})

	it('keeps only a positive duration in the request body', () => {
		expect(
			agendaProposals.memberItemBody({ title: 'A', estimatedDuration: '0' }),
		).toEqual({ title: 'A', description: '' })
		expect(
			agendaProposals.memberItemBody({ title: 'A', estimatedDuration: '20' }),
		).toEqual({ title: 'A', description: '', estimatedDuration: 20 })
	})

	it('reads a duration as a positive number or null', () => {
		expect(agendaProposals.positiveDuration('15')).toBe(15)
		expect(agendaProposals.positiveDuration(0)).toBeNull()
		expect(agendaProposals.positiveDuration(-5)).toBeNull()
		expect(agendaProposals.positiveDuration('abc')).toBeNull()
		expect(agendaProposals.positiveDuration(undefined)).toBeNull()
		expect(agendaProposals.positiveDuration(Infinity)).toBeNull()
	})

	it('builds an empty body from no payload and keeps a given item type', () => {
		expect(agendaProposals.memberItemBody(null)).toEqual({ title: '', description: '' })
		expect(
			agendaProposals.memberItemBody({ title: ' B ', description: ' x ', itemType: 'decision' }),
		).toEqual({ title: 'B', description: 'x', itemType: 'decision' })
	})

	it('lets only the submitter withdraw, and only before the opening', () => {
		const item = { submitter: 'marleen' }
		expect(agendaProposals.mayWithdraw(item, { userId: 'marleen', lifecycle: 'scheduled' })).toBe(true)
		expect(agendaProposals.mayWithdraw(item, { userId: 'marleen', lifecycle: undefined })).toBe(true)
		expect(agendaProposals.mayWithdraw(item, { userId: 'marleen', lifecycle: 'opened' })).toBe(false)
		expect(agendaProposals.mayWithdraw(item, { userId: 'remco', lifecycle: 'scheduled' })).toBe(false)
		expect(agendaProposals.mayWithdraw(item, { userId: '', lifecycle: 'scheduled' })).toBe(false)
	})
})
