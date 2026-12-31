/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The first row of the dashboard: four KPI cards, each three columns wide and
 * two high, each drawn by its own widget component through the page's slots.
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
	['active-decisions', 'ActiveDecisionsKpiWidget', 0],
	['upcoming-meetings-kpi', 'UpcomingMeetingsKpiWidget', 3],
	['pending-votes-kpi', 'PendingVotesKpiWidget', 6],
	['overdue-actions-kpi', 'OverdueActionsKpiWidget', 9],
]

describe('the dashboard\'s first row is four KPI cards', () => {
	it.each(KPI_ROW)('%s is a custom widget drawn by %s at column %i', (id, component, x) => {
		const widget = dashboard.config.widgets.find((candidate) => candidate.id === id)
		const cell = dashboard.config.layout.find((candidate) => candidate.widgetId === id)

		expect(widget.type).toBe('custom')
		expect(dashboard.slots[`widget-${id}`]).toBe(component)
		expect(registry).toMatch(new RegExp(`const ${component} = lazyComponent`))
		expect(cell).toMatchObject({ gridX: x, gridY: 0, gridWidth: 3, gridHeight: 2 })
	})

	it('puts the four cards side by side and fills the twelve columns', () => {
		const cells = KPI_ROW.map(([id]) =>
			dashboard.config.layout.find((candidate) => candidate.widgetId === id),
		)

		expect(cells.reduce((sum, cell) => sum + cell.gridWidth, 0)).toBe(12)
		expect(new Set(cells.map((cell) => cell.gridY))).toEqual(new Set([0]))
	})
})
