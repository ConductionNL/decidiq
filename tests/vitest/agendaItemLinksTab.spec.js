/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The agenda item's Links widget loads the item, saves a new list of links on
 * it, and keeps the links it had when the server refuses the save.
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
 */

import { readFileSync } from 'node:fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import * as agendaItemLinks from '../../src/utils/agendaItemLinks.js'
import * as saveOrThrow from '../../src/utils/saveOrThrow.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

const FILE = path.resolve(
	__dirname,
	'../../src/components/tabs/AgendaItemLinksTab.vue',
)

const ITEM = {
	id: 'i1',
	title: 'Incidents',
	links: [
		{
			label: 'Incidents dashboard',
			path: '/apps/launchpad/board/1',
			newTab: false,
		},
	],
}

function widget(store, { roles = null, uid = 'marleen', rolesFail = false } = {}) {
	const component = loadSfcScript(FILE, {
		'@conduction/nextcloud-vue': { CnNoteCard: {}, CnPlaceLinks: {} },
		'@nextcloud/auth': { getCurrentUser: () => ({ uid }) },
		'@nextcloud/axios': {
			default: {
				get: async (url) => {
					if (rolesFail) throw new Error('down')
					return { data: roles, url }
				},
			},
		},
		'@nextcloud/router': { generateUrl: (url) => url },
		'@nextcloud/vue': { NcLoadingIcon: {} },
		'../../utils/agendaItemLinks.js': agendaItemLinks,
		'../../utils/saveOrThrow.js': saveOrThrow,
		'./useRelationStore.js': { ensureRelationType: () => store },
	})
	return { component, vm: instanceOf(component, { objectId: 'i1' }) }
}

describe('AgendaItemLinksTab', () => {
	it('loads the agenda item it is shown on', async () => {
		const calls = []
		const { vm } = widget({
			async fetchObject(type, id) {
				calls.push([type, id])
				return ITEM
			},
		})
		await vm.load()

		expect(calls).toEqual([['agenda-item', 'i1']])
		expect(vm.item).toBe(ITEM)
		expect(vm.error).toBe('')
	})

	it('saves the item with the new links and shows what the server stored', async () => {
		const saved = []
		const { vm } = widget({
			async saveObject(type, object) {
				saved.push([type, object])
				return {
					...object,
					links: [
						{
							label: 'Hours board',
							path: '/apps/deck/board/7',
							newTab: true,
						},
					],
				}
			},
		})
		vm.item = ITEM
		const next = [
			...ITEM.links,
			{ label: 'Hours board', path: '/apps/deck/board/7', newTab: true },
		]
		await vm.save(next)

		expect(saved).toHaveLength(1)
		expect(saved[0][0]).toBe('agenda-item')
		expect(saved[0][1]).toEqual({ ...ITEM, links: next })
		expect(vm.item.links).toEqual([
			{ label: 'Hours board', path: '/apps/deck/board/7', newTab: true },
		])
		expect(vm.saving).toBe(false)
	})

	it('shows the server refusal and keeps the links the item had', async () => {
		const refusal =
			'Only links to places in this Nextcloud can be added. Put other links in the description.'
		const { vm } = widget({
			async saveObject() {
				const error = new Error('Request failed with status code 400')
				error.response = { data: { message: refusal } }
				throw error
			},
		})
		vm.item = ITEM
		await vm.save([
			{ label: 'Site', path: 'https://example.org', newTab: false },
		])

		expect(vm.error).toBe(refusal)
		expect(vm.item).toBe(ITEM)
		expect(vm.saving).toBe(false)
	})

	it('names the store error when the store answers nothing', async () => {
		const { vm } = widget({
			errors: {
				'agenda-item': {
					message: 'An agenda item can have at most 20 links',
				},
			},
			async saveObject() {
				return null
			},
		})
		vm.item = ITEM
		await vm.save(
			new Array(21).fill({ label: 'x', path: '/apps/files', newTab: false }),
		)

		expect(vm.error).toBe('An agenda item can have at most 20 links')
		expect(vm.item).toBe(ITEM)
	})

	it('offers at most 20 links', () => {
		const { vm } = widget({})
		expect(vm.maxLinks).toBe(20)
	})

	it('gives a member who may only read the item no editing controls (REQ-AIL-008)', async () => {
		const { vm } = widget(
			{ fetchObject: async () => ({ ...ITEM, meeting: 'm1', submitter: 'remco' }) },
			{ roles: { chair: false, secretary: false, admin: false } },
		)
		await vm.load()
		expect(vm.mayEdit).toBe(false)
	})

	it('gives the chair the editing controls', async () => {
		const { vm } = widget(
			{ fetchObject: async () => ({ ...ITEM, meeting: 'm1' }) },
			{ roles: { chair: true, secretary: false, admin: false } },
		)
		await vm.load()
		expect(vm.mayEdit).toBe(true)
	})

	it('gives the member who added the item the controls until the meeting opens', async () => {
		const meetings = { m1: { id: 'm1', lifecycle: 'scheduled' }, m2: { id: 'm2', lifecycle: 'opened' } }
		const store = {
			fetchObject: async (type, id) => (type === 'meeting' ? meetings[id] : null),
		}
		const member = { roles: { chair: false, secretary: false, admin: false } }
		const { vm } = widget(store, member)
		expect(await vm.loadMayEdit({ ...ITEM, meeting: 'm1', submitter: 'marleen' })).toBe(true)
		expect(await vm.loadMayEdit({ ...ITEM, meeting: 'm2', submitter: 'marleen' })).toBe(false)
	})

	it('shows no controls when the roles cannot be read or the item has no meeting', async () => {
		const { vm } = widget({}, { rolesFail: true })
		expect(await vm.loadMayEdit({ ...ITEM, meeting: 'm1' })).toBe(false)
		expect(await vm.loadMayEdit({ ...ITEM })).toBe(false)
	})

	it('binds the controls to the edit right', () => {
		const source = readFileSync(FILE, 'utf8')
		expect(source).toMatch(/:editable="mayEdit && !saving"/)
	})
})

describe('canEditAgendaItemLinks', () => {
	const { canEditAgendaItemLinks } = agendaItemLinks
	const none = { chair: false, secretary: false, admin: false }

	it('lets the chair, the secretary and an administrator edit', () => {
		for (const role of ['chair', 'secretary', 'admin']) {
			expect(canEditAgendaItemLinks({ roles: { ...none, [role]: true }, item: {}, meeting: null, userId: 'x' })).toBe(true)
		}
	})

	it('lets the submitter edit in a draft or scheduled meeting only', () => {
		const item = { submitter: 'marleen' }
		const may = (lifecycle) => canEditAgendaItemLinks({ roles: none, item, meeting: { lifecycle }, userId: 'marleen' })
		expect(may('draft')).toBe(true)
		expect(may('scheduled')).toBe(true)
		expect(may('opened')).toBe(false)
		expect(may('closed')).toBe(false)
	})

	it('refuses another member, an unknown viewer and unknown roles', () => {
		expect(canEditAgendaItemLinks({ roles: none, item: { submitter: 'remco' }, meeting: { lifecycle: 'draft' }, userId: 'marleen' })).toBe(false)
		expect(canEditAgendaItemLinks({ roles: null, item: { submitter: '' }, meeting: { lifecycle: 'draft' }, userId: '' })).toBe(false)
		expect(canEditAgendaItemLinks({ roles: null, item: { submitter: 'marleen' }, meeting: null, userId: 'marleen' })).toBe(false)
	})
})
