/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Governance health with fewer than two meetings carrying its two fields
 * says so instead of drawing an empty chart. The test asks OpenRegister first
 * and skips, with the reason, on an instance where two meetings are measured
 * (the CI seed loads no example set and measures none).
 *
 * @e2e openspec/specs/dashboard/spec.md#insufficient-data-state
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'
import { showDashboardCard } from '../workflows/show-dashboard-card.ts'

const OBJECTS = `${BASE}/index.php/apps/openregister/api/objects/decidiq`

/**
 * The rows of one collection, as OpenRegister returns them.
 *
 * @param page  The page whose session asks.
 * @param query The schema and query string.
 * @return The rows.
 */
async function rows(
	page: Page,
	query: string,
): Promise<Array<Record<string, unknown>>> {
	const resp = await page.request.get(`${OBJECTS}/${query}`, {
		headers: { Accept: 'application/json' },
	})
	expect(resp.ok()).toBe(true)
	return (await resp.json()).results ?? []
}

/**
 * Open the dashboard and scroll until a widget is on screen.
 *
 * @param page   The page.
 * @param testId The widget's test id.
 * @return The widget.
 */
async function dashboardWidget(page: Page, testId: string): Promise<Locator> {
	await page.goto(`${BASE}/index.php/apps/decidiq/`)
	await expect(
		page.getByRole('heading', { name: 'Dashboard', exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })
	// The default layout keeps this card hidden (board DcDashboard); show it.
	await showDashboardCard(page, testId)
	const widget = page.getByTestId(testId)
	await page.mouse.move(800, 500)
	await expect(async () => {
		if ((await widget.count()) === 0) {
			await page.mouse.wheel(0, 600)
		}
		expect(await widget.count()).toBe(1)
	}).toPass({ timeout: 30_000 })
	await widget.scrollIntoViewIfNeeded()
	return widget
}

// @e2e dashboard::insufficient-data-state
test('governance health shows Not enough data instead of a chart below two measured meetings', async ({
	page,
}) => {
	const measured = (await rows(page, 'meeting?_limit=1000')).filter(
		(m) =>
			m.quorumPercentage !== undefined
			&& m.quorumPercentage !== null
			&& m.actionItemCompletionRate !== undefined
			&& m.actionItemCompletionRate !== null,
	)
	test.skip(measured.length >= 2, `${measured.length} meetings carry the fields`)

	const widget = await dashboardWidget(page, 'governance-health')
	await expect(widget.getByTestId('governance-health-empty')).toContainText(
		'Not enough data',
	)
	await expect(widget.locator('svg.apexcharts-svg')).toHaveCount(0)
})
