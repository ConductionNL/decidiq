/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The first row of the dashboard: four KPI cards, each three columns wide and
 * two high. Three are stats blocks over the report engine's meeting-kpis
 * template; the pending votes card is a custom widget drawn through the
 * page's slots.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const dashboard = manifest.pages.find((candidate) => candidate.id === 'Dashboard')
const registry = fs.readFileSync(path.join(ROOT, 'src', 'registry.js'), 'utf8')

const KPI_ROW = [
	['active-decisions', 'stats-block', 0],
	['upcoming-meetings-kpi', 'stats-block', 3],
	['pending-votes-kpi', 'custom', 6],
	['overdue-actions-kpi', 'stats-block', 9],
]

describe("the dashboard's first row is four KPI cards", () => {
	it.each(KPI_ROW)(
		'%s is a %s widget at column %i, three wide and two high',
		(id, type, x) => {
			const widget = dashboard.config.widgets.find(
				(candidate) => candidate.id === id,
			)
			const cell = dashboard.config.layout.find(
				(candidate) => candidate.widgetId === id,
			)

			expect(widget.type).toBe(type)
			expect(cell).toMatchObject({
				gridX: x,
				gridY: 0,
				gridWidth: 3,
				gridHeight: 2,
			})
		},
	)

	it.each(KPI_ROW.filter(([, type]) => type === 'stats-block'))(
		'%s reads the meeting-kpis report template',
		(id) => {
			const widget = dashboard.config.widgets.find(
				(candidate) => candidate.id === id,
			)
			const [entry] = widget.content.entries

			expect(entry.endpointSource.params.templateId).toBe('meeting-kpis')
		},
	)

	it('draws the pending votes card with PendingVotesKpiWidget', () => {
		expect(dashboard.slots['widget-pending-votes-kpi']).toBe(
			'PendingVotesKpiWidget',
		)
		expect(registry).toMatch(/const PendingVotesKpiWidget = lazyComponent/)
	})

	it('puts the four cards side by side and fills the twelve columns', () => {
		const cells = KPI_ROW.map(([id]) =>
			dashboard.config.layout.find((candidate) => candidate.widgetId === id),
		)

		expect(cells.reduce((sum, cell) => sum + cell.gridWidth, 0)).toBe(12)
		expect(new Set(cells.map((cell) => cell.gridY))).toEqual(new Set([0]))
	})
})
