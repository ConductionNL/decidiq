/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a member's voting history page at /members/:id/voting-history
 * (member-voting-behaviour-tracking, REQ-MVB-001, 003 and 004).
 *
 * WHAT THIS ASSERTS THAT PHPUNIT AND VITEST CANNOT
 * ------------------------------------------------
 * VotingBehaviourControllerTest and VotingHistoryRowsTest prove the answers and
 * the CSV text, and tests/vitest/votingHistory.spec.js the percentages and the
 * pages. None proves that the route renders the page, that the donut and the
 * 25-row table appear, that the second page shows the rest, or that the export
 * button asks the CSV endpoint.
 *
 * The two data endpoints are answered by the test (page.route), so the page is
 * judged on what it draws from the answers the spec describes, not on a seeded
 * register. Written, not run: it needs a live instance.
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 * @e2e member-voting-behaviour-tracking/requirement-req-mvb-001-vote-behaviour-statistics-are-aggregated-per-participant-across-closed-votingrounds/raadslid-views-their-own-voting-history
 * @e2e member-voting-behaviour-tracking/requirement-req-mvb-003-voting-behaviour-is-visualised-with-a-chart-and-detail-table/user-sees-donut-chart-of-vote-distribution
 * @e2e member-voting-behaviour-tracking/requirement-req-mvb-003-voting-behaviour-is-visualised-with-a-chart-and-detail-table/user-sees-tabular-voting-history-with-pagination
 * @e2e member-voting-behaviour-tracking/requirement-req-mvb-004-voting-behaviour-stats-are-exportable/user-exports-their-voting-history-as-csv
 */

import { expect, test } from '@playwright/test'

const PAGE_URL = '/index.php/apps/decidiq/#/members/p1/voting-history?body=gb1'

const STATS = {
	participantId: 'p1',
	governanceBodyId: 'gb1',
	totalRounds: 40,
	participated: 38,
	participationRate: 95,
	votesFor: 24,
	votesAgainst: 10,
	votesAbstain: 4,
	proxiesGiven: 2,
	proxiesReceived: 1,
}

const ROWS = Array.from({ length: 40 }, (_, i) => ({
	round_date: `2026-03-${String(28 - (i % 28)).padStart(2, '0')}T10:00:00+00:00`,
	motion_title: `Motion ${i + 1}`,
	motion_type: 'standard',
	vote_value: ['for', 'against', 'abstain'][i % 3],
	is_proxy: i === 0,
	delegator_name: i === 0 ? 'Sanne Mulder' : '',
	motion_id: `m${i + 1}`,
}))

test.beforeEach(async ({ page }) => {
	await page.route('**/api/voting-behaviour/p1?**', (route) => route.fulfill({ json: STATS }))
	await page.route('**/api/voting-behaviour/p1/history?**format=json', (route) => route.fulfill({ json: { results: ROWS, total: ROWS.length } }))
})

test.describe('member voting history page', () => {
	test('shows the participation and the vote counts', async ({ page }) => {
		await page.goto(PAGE_URL)

		const stats = page.getByTestId('voting-history-stats')
		await expect(stats).toContainText('38/40 (95%)')
		await expect(stats).toContainText(/Voor|For/)
		await expect(stats).toContainText('24')
		await expect(stats).toContainText('10')
		await expect(stats).toContainText('4')
	})

	test('draws the donut with three labelled segments and percentages', async ({ page }) => {
		await page.goto(PAGE_URL)

		const donut = page.getByTestId('voting-history-donut')
		await expect(donut.locator('circle')).toHaveCount(3)
		await expect(donut).toContainText('24 (63%)')
		await expect(donut).toContainText('10 (26%)')
		await expect(donut).toContainText('4 (11%)')
	})

	test('pages the table 25 rows at a time and marks a proxy vote', async ({ page }) => {
		await page.goto(PAGE_URL)

		const rows = page.getByTestId('member-voting-history').locator('tbody tr')
		await expect(rows).toHaveCount(25)
		await expect(rows.first()).toContainText(/Volmacht|Proxy/)
		await expect(rows.first().getByRole('link', { name: 'Motion 1' })).toBeVisible()

		await page.getByRole('button', { name: /Next|Volgende|Volgt/ }).click()
		await expect(rows).toHaveCount(15)
	})

	test('asks the CSV endpoint when the user exports', async ({ page }) => {
		await page.goto(PAGE_URL)
		const csvRequest = page.waitForRequest((request) => request.url().includes('/history?') && request.url().includes('format=csv'))

		await page.getByTestId('voting-history-export').click()

		expect((await csvRequest).url()).toContain('governanceBodyId=gb1')
	})
})
