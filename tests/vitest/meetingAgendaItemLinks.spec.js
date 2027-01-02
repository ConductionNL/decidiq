/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The meeting agenda shows each item's links under its title
 * (agenda-item-links REQ-AIL-003-S2, REQ-AIL-004).
 *
 * @spec openspec/specs/agenda-item-links/spec.md
 */

import { readFileSync } from 'node:fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

const FILE = path.resolve(
	__dirname,
	'../../src/components/tabs/MeetingAgendaTab.vue',
)

function inert() {
	const box = {}
	box.value = new Proxy(function () {}, {
		get: (_t, key) => (key === Symbol.toPrimitive ? () => '' : box.value),
		apply: () => box.value,
	})
	return box.value
}
const SOURCE = readFileSync(FILE, 'utf8')
const MODULES = Object.fromEntries(
	[...SOURCE.matchAll(/^import\s+[\s\S]*?\s+from\s+'([^']+)'/gm)].map((m) => [
		m[1],
		inert(),
	]),
)

describe('MeetingAgendaTab item links', () => {
	const vm = instanceOf(loadSfcScript(FILE, MODULES), { objectId: 'm1' })

	it('reads the links of an agenda row', () => {
		const links = [
			{
				label: 'Incidents dashboard',
				path: '/apps/launchpad/board/1',
				newTab: false,
			},
		]
		expect(vm.rowLinks({ id: 'i1', links })).toEqual(links)
	})

	it('reads no links for a row without them', () => {
		expect(vm.rowLinks({ id: 'i2' })).toEqual([])
		expect(vm.rowLinks({ id: 'i3', links: 'not a list' })).toEqual([])
		expect(vm.rowLinks(null)).toEqual([])
	})

	it('shows them as plain links under the title, resolved for the whole agenda, without a preview per row', () => {
		expect(SOURCE).toMatch(
			/<CnPlaceLinks[\s\S]*?:modelValue="rowLinks\(row\)"[\s\S]*?:references="linkReferences"[\s\S]*?:previews="false"[\s\S]*?:resolveReferences="false"/,
		)
	})

	it('resolves the links of every row in one request (REQ-AIL-005)', async () => {
		const calls = []
		const modules = {
			...MODULES,
			'@conduction/nextcloud-vue': new Proxy({}, {
				get: (_t, key) => key === 'resolvePlaceReferences'
					? async (paths) => {
						calls.push(paths)
						return { '/f/7': { accessible: false } }
					}
					: inert(),
			}),
		}
		const tab = instanceOf(loadSfcScript(FILE, modules), { objectId: 'm1' })
		tab.rawRows = [
			{ id: 'a', links: [{ label: 'MT', path: '/f/7', newTab: false }] },
			{ id: 'b' },
			{ id: 'c', links: [{ label: 'Board', path: '/apps/deck/board/1', newTab: false }] },
		]
		await tab.loadLinkReferences()
		expect(calls).toEqual([['/f/7', '/apps/deck/board/1']])
		expect(tab.linkReferences).toEqual({ '/f/7': { accessible: false } })
	})

	it('leaves the links plain when the request fails', async () => {
		const modules = {
			...MODULES,
			'@conduction/nextcloud-vue': new Proxy({}, {
				get: (_t, key) => key === 'resolvePlaceReferences'
					? async () => {
						throw new Error('offline')
					}
					: inert(),
			}),
		}
		const tab = instanceOf(loadSfcScript(FILE, modules), { objectId: 'm1' })
		tab.rawRows = [{ id: 'a', links: [{ label: 'MT', path: '/f/7', newTab: false }] }]
		await expect(tab.loadLinkReferences()).resolves.toBeUndefined()
		expect(tab.linkReferences).toEqual({})
	})

	it('asks nothing when no row has links', async () => {
		const calls = []
		const modules = {
			...MODULES,
			'@conduction/nextcloud-vue': new Proxy({}, {
				get: (_t, key) => key === 'resolvePlaceReferences'
					? async (paths) => calls.push(paths)
					: inert(),
			}),
		}
		const tab = instanceOf(loadSfcScript(FILE, modules), { objectId: 'm1' })
		tab.rawRows = [{ id: 'a' }]
		await tab.loadLinkReferences()
		expect(calls).toEqual([])
		expect(tab.linkReferences).toEqual({})
	})
})

describe('MinutesPanel item links', () => {
	const MINUTES = path.resolve(
		__dirname,
		'../../src/components/minutesEditor/MinutesPanel.vue',
	)
	const source = readFileSync(MINUTES, 'utf8')
	const modules = Object.fromEntries(
		[...source.matchAll(/^import\s+[\s\S]*?\s+from\s+'([^']+)'/gm)].map((m) => [
			m[1],
			inert(),
		]),
	)
	const vm = instanceOf(loadSfcScript(MINUTES, modules), {})

	it('reads the links of a minuted agenda item, and none when it has none', () => {
		const links = [
			{
				label: 'Finance dashboard',
				path: '/apps/launchpad/board/9',
				newTab: false,
			},
		]
		expect(vm.itemLinks({ id: 'f1', title: 'Finance', links })).toEqual(links)
		expect(vm.itemLinks({ id: 'f2' })).toEqual([])
		expect(vm.itemLinks(undefined)).toEqual([])
	})

	it('shows them under the item heading as plain links', () => {
		expect(source).toMatch(
			/<CnPlaceLinks[\s\S]*?:modelValue="itemLinks\(item\)"[\s\S]*?:resolveReferences="false"/,
		)
	})
})
