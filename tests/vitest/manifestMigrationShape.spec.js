/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What still holds of the decidesk-manifest-v1 migration, read from the
 * manifest decidiq ships: the eight list pages and the nine detail pages are
 * declarative, each names its register and schema, and the dashboard carries
 * widgets and a layout.
 *
 * @spec openspec/specs/decidesk-manifest-v1/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const page = (id) => manifest.pages.find((candidate) => candidate.id === id)

const INDEX_PAGES = {
	GovernanceBodies: 'governance-body',
	Meetings: 'meeting',
	Participants: 'participant',
	AgendaItems: 'agenda-item',
	Motions: 'decision',
	Minutes: 'minutes',
	Decisions: 'decision',
	ActionItems: 'action-item',
}

const DETAIL_PAGES = [
	'GovernanceBodyDetail',
	'MeetingDetail',
	'ParticipantDetail',
	'AgendaItemDetail',
	'MotionDetail',
	'AmendmentDetail',
	'MinutesDetail',
	'DecisionDetail',
	'ActionItemDetail',
]

describe('the list pages are declarative index pages', () => {
	it.each(Object.entries(INDEX_PAGES))(
		'%s is an index page over %s with its columns',
		(id, schema) => {
			const found = page(id)

			expect(found?.type).toBe('index')
			expect(found.config.register).toBe('decidiq')
			expect(found.config.schema).toBe(schema)
			expect(found.config.columns.length).toBeGreaterThan(0)
		},
	)

	it('the governance body list shows its name, type, domain and term end', () => {
		const keys = page('GovernanceBodies').config.columns.map(
			(column) => column.key,
		)

		expect(keys).toEqual(['name', 'bodyType', 'domain', 'termEnd'])
	})
})

describe('the detail pages are declarative detail pages', () => {
	it.each(DETAIL_PAGES)('%s is a detail page with a register and schema', (id) => {
		const found = page(id)

		expect(found?.type).toBe('detail')
		expect(found.config.register).toBe('decidiq')
		expect(found.config.schema).toBeTruthy()
		expect(found.route).toMatch(/\/:id$/)
	})

	it('an amendment is a decision of its own type, so its page reads the decision schema', () => {
		expect(page('AmendmentDetail').config.schema).toBe('decision')
		expect(page('DecisionDetail').config.schema).toBe('decision')
	})
})

describe('the dashboard is a declarative dashboard page', () => {
	it('carries widgets and a layout that places only declared widgets', () => {
		const dashboard = page('Dashboard')
		const ids = new Set(dashboard.config.widgets.map((widget) => widget.id))

		expect(dashboard.type).toBe('dashboard')
		expect(ids.size).toBeGreaterThan(3)
		expect(dashboard.config.layout.length).toBeGreaterThan(0)
		for (const cell of dashboard.config.layout) {
			expect(ids.has(cell.widgetId)).toBe(true)
		}
	})
})
