/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scenario "Body report over a quarter" of document-accessibility-check: the
 * report's figures for one body's Q1 and the CSV export of the same figures.
 *
 * @spec openspec/specs/document-accessibility-check/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		`/index.php${path.replace(/\{(\w+)\}/g, (_, k) => params[k])}`,
}))

import {
	readFigures,
	reportCsv,
	reportRows,
} from '../../src/utils/accessibilityReport.js'

const Q1 = { pass: 30, warnings: 6, fail: 3, 'not-scanned': 1 }

describe('document-accessibility-check: body report over a quarter', () => {
	it('shows the counts, the percentages and the 2 overrides, and the CSV carries the same figures with the disclaimer', async () => {
		http.get.mockImplementation((url, { params }) =>
			Promise.resolve({
				data: {
					total: url.endsWith('/accessibility-override')
						? 2
						: Q1[params.status],
				},
			}),
		)

		const figures = await readFigures(
			{
				register: 'decidiq',
				schema: 'accessibility-scan-report',
				filter: {
					governanceBody: '@workspace.governanceBody?',
					scannedAt: {
						gte: '@workspace.dateFrom?',
						lte: '@workspace.dateTo?',
					},
				},
				overrides: {
					schema: 'accessibility-override',
					filter: { governanceBody: '@workspace.governanceBody?' },
				},
			},
			{
				governanceBody: 'gemeenteraad',
				dateFrom: '2026-01-01',
				dateTo: '2026-03-31',
			},
		)
		expect(figures).toEqual({ counts: Q1, overrides: 2 })

		const rows = reportRows(figures.counts)
		expect(rows).toEqual([
			{ status: 'pass', count: 30, share: 75 },
			{ status: 'warnings', count: 6, share: 15 },
			{ status: 'fail', count: 3, share: 7.5 },
			{ status: 'not-scanned', count: 1, share: 2.5 },
		])

		const csv = reportCsv({
			title: 'Document accessibility',
			scope: [
				['Governance body', 'Gemeenteraad'],
				['Period', '2026-01-01 – 2026-03-31'],
			],
			headers: { result: 'Result', documents: 'Documents', share: 'Share' },
			rows: rows.map((row) => ({ ...row, label: row.status })),
			overrides: {
				label: 'Published past the check',
				count: figures.overrides,
			},
			disclaimer: 'Heuristic check, not a PDF/UA audit.',
		}).split('\r\n')

		expect(csv).toContain('pass,30,75%')
		expect(csv).toContain('warnings,6,15%')
		expect(csv).toContain('fail,3,7.5%')
		expect(csv).toContain('not-scanned,1,2.5%')
		expect(csv).toContain('Published past the check,2')
		expect(csv).toContain('"Heuristic check, not a PDF/UA audit."')
	})
})
