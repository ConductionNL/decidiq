/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The agenda item's Links widget loads the item, saves a new list of links on
 * it, and keeps the links it had when the server refuses the save.
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
 */

import * as path from 'path'
import { describe, expect, it } from 'vitest'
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

function widget(store) {
	const component = loadSfcScript(FILE, {
		'@conduction/nextcloud-vue': { CnNoteCard: {}, CnPlaceLinks: {} },
		'@nextcloud/vue': { NcLoadingIcon: {} },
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
})
