/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The default Dashboard page draws the blocks of board DcDashboard, keeps the
 * other declared widgets as hidden cards, and names today in its header.
 *
 * @spec openspec/changes/dashboard-matches-board/specs/dashboard/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const config = manifest.pages.find((page) => page.id === 'Dashboard').config

const NOT_ON_THE_BOARD = [
	'governance-health',
	'incoming-documents',
	'awaiting-ratification-kpi',
	'onboarding-open',
	'offboarding-open',
	'member-pathways-by-status',
	'confidentiality-in-force',
	'confidentiality-awaiting-ratification',
	'confidentiality-ratification-overdue',
	'confidentiality-lifted-awaiting-publication',
]

describe('the dashboard matches its board', () => {
	it('draws no card DcDashboard lacks and hides exactly those', () => {
		const hidden = config.layout
			.filter((item) => item.hidden === true)
			.map((item) => item.widgetId)
		expect([...hidden].sort()).toEqual([...NOT_ON_THE_BOARD].sort())
		const drawn = config.layout.filter((item) => item.hidden !== true)
		expect(drawn.length).toBeGreaterThan(0)
		for (const item of drawn) {
			expect(NOT_ON_THE_BOARD).not.toContain(item.widgetId)
		}
	})

	it('keeps every hidden card declared, so Arrange page can show it again', () => {
		const declared = config.widgets.map((widget) => widget.id)
		for (const id of NOT_ON_THE_BOARD) {
			expect(declared).toContain(id)
		}
		expect(config.layoutPanel).toBe(true)
	})

	it('names today in the header through the library formatter', () => {
		// "{today}" is formatted in the user's locale by the library.
		expect(config.headerMeta).toBe('{today}')
	})
})
