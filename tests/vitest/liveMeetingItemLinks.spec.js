/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The live meeting shows the links of the item under discussion, and the chair
 * can change them there (agenda-item-links REQ-AIL-004-S1, REQ-AIL-008-S3).
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
 */

import { readFileSync } from 'node:fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import * as saveOrThrow from '../../src/utils/saveOrThrow.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

const FILE = path.resolve(__dirname, '../../src/views/LiveMeeting.vue')

// Every import of the view gets an inert double: these tests read only the
// links computed property and the save method.
function inert() {
	const fn = function () {
		return proxy
	}
	const proxy = new Proxy(fn, {
		get: (_t, key) =>
			key === 'default'
				? proxy
				: key === Symbol.toPrimitive
					? () => ''
					: proxy,
	})
	return proxy
}
const MODULES = Object.fromEntries(
	[
		...readFileSync(FILE, 'utf8').matchAll(
			/^import\s+[\s\S]*?\s+from\s+'([^']+)'/gm,
		),
	].map((m) => [m[1], inert()]),
)
MODULES['../utils/saveOrThrow.js'] = saveOrThrow

function liveMeeting(overrides) {
	const component = loadSfcScript(FILE, MODULES)
	const vm = instanceOf(component, { id: 'm1' })
	Object.assign(vm, overrides)
	return { component, vm }
}

const SALES = {
	id: 's1',
	title: 'Sales',
	links: [
		{ label: 'Sales dashboard', path: '/apps/launchpad/board/4', newTab: false },
	],
}

describe('LiveMeeting item links', () => {
	it('shows the links of the item under discussion, and none for an item without links', () => {
		const { component } = liveMeeting()
		const links = component.computed.activeItemLinks
		expect(links.call({ activeItem: SALES })).toEqual(SALES.links)
		expect(links.call({ activeItem: { id: 'x' } })).toEqual([])
		expect(links.call({ activeItem: null })).toEqual([])
	})

	it("saves the chair's new links on the item and reloads the agenda", async () => {
		const saved = []
		let refreshed = 0
		const { vm } = liveMeeting({
			activeItem: SALES,
			isChair: true,
			objectStore: {
				saveObject: async (type, object) => {
					saved.push([type, object])
					return object
				},
			},
			refreshItems: async () => {
				refreshed++
			},
		})
		const next = [
			...SALES.links,
			{ label: 'Hours board', path: '/apps/deck/board/7', newTab: true },
		]
		await vm.saveActiveItemLinks(next)

		expect(saved).toEqual([['agenda-item', { ...SALES, links: next }]])
		expect(refreshed).toBe(1)
		expect(vm.linksError).toBe('')
		expect(vm.savingLinks).toBe(false)
	})

	it('shows the refusal and saves nothing more when the server refuses a link', async () => {
		const refusal =
			'Only links to places in this Nextcloud can be added. Put other links in the description.'
		let refreshed = 0
		const { vm } = liveMeeting({
			activeItem: SALES,
			isChair: true,
			objectStore: {
				saveObject: async () => {
					const e = new Error('400')
					e.response = { data: { message: refusal } }
					throw e
				},
			},
			refreshItems: async () => {
				refreshed++
			},
		})
		await vm.saveActiveItemLinks([
			{ label: 'Site', path: 'https://example.org', newTab: false },
		])

		expect(vm.linksError).toBe(refusal)
		expect(refreshed).toBe(0)
	})

	it('names the store error when the store answers nothing', async () => {
		const { vm } = liveMeeting({
			activeItem: SALES,
			isChair: true,
			objectStore: {
				saveObject: async () => null,
				getError: () => ({
					message: 'An agenda item can have at most 20 links',
				}),
			},
			refreshItems: async () => {},
		})
		await vm.saveActiveItemLinks([])

		expect(vm.linksError).toBe('An agenda item can have at most 20 links')
	})

	it('lets only the chair change the links', async () => {
		const saved = []
		const { vm } = liveMeeting({
			activeItem: SALES,
			isChair: false,
			objectStore: {
				saveObject: async (type, object) => {
					saved.push(object)
					return object
				},
			},
			refreshItems: async () => {},
		})
		await vm.saveActiveItemLinks([])

		expect(saved).toEqual([])
	})
})
