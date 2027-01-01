/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The facets of a governance body's page: each is a widget that reads the
 * objects that name this body, placed in the page's layout, so a body with
 * none of them shows the widget's own empty state.
 *
 * @spec openspec/specs/governance-body-crud/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const page = manifest.pages.find(
	(candidate) => candidate.id === 'GovernanceBodyDetail',
)
const widget = (id) => page.config.widgets.find((candidate) => candidate.id === id)
const placed = (id) => page.config.layout.some((cell) => cell.widgetId === id)

const FACETS = [
	['body-meetings', 'meeting', { governanceBody: '@objectId' }],
	[
		'body-ancillary-positions',
		'ancillary-position',
		{ governanceBody: '@objectId' },
	],
	['body-gifts', 'declared-gift', { governanceBody: '@objectId' }],
	[
		'body-shared-participations',
		'body-participation',
		{ participant: '@objectId' },
	],
	[
		'body-factions',
		'governance-body',
		{ parentBody: '@objectId', bodyType: 'faction' },
	],
]

describe("a body's page lists the objects that name it", () => {
	it.each(FACETS)('%s lists %s filtered to this body', (id, schema, filter) => {
		const found = widget(id)

		expect(found.type).toBe('object-list')
		expect(found.content.register).toBe('decidiq')
		expect(found.content.schema).toBe(schema)
		expect(found.content.filter).toEqual(filter)
		expect(placed(id)).toBe(true)
	})

	it('has no widget of the same id twice and places every widget it declares', () => {
		const ids = page.config.widgets.map((candidate) => candidate.id)

		expect(new Set(ids).size).toBe(ids.length)
		for (const id of ids) {
			expect(placed(id)).toBe(true)
		}
	})
})

describe("a body's page has a custom surface for the facets that need one", () => {
	it.each([
		['body-participating-orgs', 'Participating organisations'],
		['body-step-down-schedule', 'Step-down schedule'],
	])('%s is a custom widget titled %s', (id, title) => {
		expect(widget(id).type).toBe('custom')
		expect(widget(id).title).toBe(title)
		expect(placed(id)).toBe(true)
	})

	it('offers the history tab in the sidebar and no other', () => {
		expect(page.config.sidebar.tabs.map((tab) => tab.id)).toEqual(['audit'])
	})
})
