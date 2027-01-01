/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the dashboard's Active decisions counter (dashboard spec,
 * Active Decisions KPI Widget). It counts the decisions that have no outcome
 * yet, so a decision that is adopted drops out of it, and a click on the card
 * opens the Decisions view.
 *
 * The instance may already hold decisions, so the counter is read before and
 * after the decisions made here are created, and the difference is asserted.
 * Every object is created here and removed afterwards.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	listObjects,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const APP = `${BASE}/index.php/apps/decidiq`

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * The Active decisions counter on the dashboard.
 *
 * @param page The page.
 * @return The counter.
 */
async function activeKpi(page: Page): Promise<Locator> {
	await page.goto(`${APP}/`)
	const kpi = page.locator('[gs-id="1"] .cn-stats-block').first()
	await expect(kpi).toBeVisible({ timeout: 30_000 })
	return kpi
}

/**
 * Assert the number the counter shows. The counter reads 0 until its decisions
 * have loaded, so the assertion waits for the value instead of reading it once.
 *
 * @param kpi The counter.
 * @param count The expected count.
 * @param timeout How long to wait for the value, in milliseconds.
 * @return Nothing.
 */
async function expectShown(
	kpi: Locator,
	count: number,
	timeout = 30_000,
): Promise<void> {
	await expect(kpi.locator('.cn-stats-block__count-value')).toHaveText(
		String(count),
		{
			timeout,
		},
	)
}

// @e2e dashboard::count-undecided-decisions
test('the active decisions counter counts the decisions without an outcome and leaves out an adopted one', async ({
	page,
}) => {
	const open = (await listObjects(page, 'decision', 500)).filter(
		(d: Record<string, any>) =>
			d.outcome === null || d.outcome === undefined || d.outcome === '',
	).length
	await expectShown(await activeKpi(page), open)

	await createObject(page, ledger, 'decision', {
		title: `${tag}-open-1`,
		decisionType: 'motion',
	})
	await createObject(page, ledger, 'decision', {
		title: `${tag}-open-2`,
		decisionType: 'motion',
	})
	await createObject(page, ledger, 'decision', {
		title: `${tag}-adopted`,
		decisionType: 'motion',
		outcome: 'adopted',
	})

	// The report engine caches a json render for 60 seconds per reader, so the
	// dashboard is reloaded until the new decisions are counted.
	test.setTimeout(150_000)
	await expect(async () => {
		const kpi = await activeKpi(page)
		await expectShown(kpi, open + 2, 5_000)
	}).toPass({ timeout: 100_000, intervals: [10_000] })
})

// @e2e dashboard::navigate-to-decisions-view-on-click
test('a click on the active decisions counter opens the Decisions view', async ({
	page,
}) => {
	const kpi = await activeKpi(page)
	await kpi.click()
	await expect(page).toHaveURL(/\/apps\/decidiq\/decisions\/?$/, {
		timeout: 30_000,
	})
	await expect(
		page.getByRole('heading', { name: 'Decisions', exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })
})
