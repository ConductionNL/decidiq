/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The agenda template's Links widget loads the template, saves a new list of
 * links on one of its items only, and keeps the template when the server
 * refuses the save.
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
 */

import * as path from 'path'
import { describe, expect, it } from 'vitest'
import * as saveOrThrow from '../../src/utils/saveOrThrow.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

const FILE = path.resolve(
	__dirname,
	'../../src/components/tabs/AgendaTemplateLinksTab.vue',
)

const TEMPLATE = {
	id: 't1',
	name: 'Monday management team',
	items: [
		{
			title: 'Incidents',
			links: [
				{
					label: 'Incidents dashboard',
					path: '/apps/launchpad/board/1',
					newTab: false,
				},
			],
		},
		{ title: 'Project hours' },
	],
}

function widget(store) {
	const component = loadSfcScript(FILE, {
		'@conduction/nextcloud-vue': { CnPlaceLinks: {} },
		'@nextcloud/vue': { NcLoadingIcon: {}, NcNoteCard: {} },
		'../../utils/saveOrThrow.js': saveOrThrow,
		'./useRelationStore.js': { ensureRelationType: () => store },
	})
	return instanceOf(component, { objectId: 't1' })
}

describe('AgendaTemplateLinksTab', () => {
	it('loads the agenda template it is shown on', async () => {
		const calls = []
		const vm = widget({
			async fetchObject(type, id) {
				calls.push([type, id])
				return TEMPLATE
			},
		})
		await vm.load()

		expect(calls).toEqual([['agenda-template', 't1']])
		expect(vm.templateItems()).toHaveLength(2)
	})

	it('treats an item without links as having none', () => {
		const vm = widget({})
		expect(vm.linksOf(TEMPLATE.items[1])).toEqual([])
		expect(vm.linksOf(TEMPLATE.items[0])).toHaveLength(1)
	})

	it('saves the new links on the one item and leaves the others as they were', async () => {
		const saved = []
		const vm = widget({
			async saveObject(type, object) {
				saved.push([type, object])
				return object
			},
		})
		vm.template = TEMPLATE
		const hours = [
			{ label: 'Hours board', path: '/apps/deck/board/7', newTab: true },
		]
		await vm.save(1, hours)

		expect(saved).toHaveLength(1)
		expect(saved[0][0]).toBe('agenda-template')
		expect(saved[0][1].items[0]).toBe(TEMPLATE.items[0])
		expect(saved[0][1].items[1]).toEqual({
			title: 'Project hours',
			links: hours,
		})
		expect(vm.template.items[1].links).toEqual(hours)
		expect(vm.saving).toBe(false)
	})

	it('shows the server refusal and keeps the template', async () => {
		const refusal =
			'Only links to places in this Nextcloud can be added. Put other links in the description.'
		const vm = widget({
			async saveObject() {
				const error = new Error('Request failed with status code 422')
				error.response = { data: { message: refusal } }
				throw error
			},
		})
		vm.template = TEMPLATE
		await vm.save(0, [
			{ label: 'Site', path: 'https://example.org', newTab: false },
		])

		expect(vm.error).toBe(refusal)
		expect(vm.template).toBe(TEMPLATE)
		expect(vm.saving).toBe(false)
	})

	it('ignores a save for an item the template does not have', async () => {
		const vm = widget({
			async saveObject() {
				throw new Error('must not save')
			},
		})
		vm.template = TEMPLATE
		await vm.save(5, [])

		expect(vm.error).toBe('')
	})
})
