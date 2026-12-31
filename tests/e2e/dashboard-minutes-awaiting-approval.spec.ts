/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard's Minutes awaiting approval tile (p2-minutes-and-decisions,
 * REQ-DASH-001): it counts the minutes in review, so minutes put in review
 * raise it and minutes still in draft do not.
 *
 * The instance may already hold minutes, so the minutes in review are counted
 * through the API before and after the minutes made here are created, and the
 * tile must show that count, two higher afterwards. The tile reads 0 until its
 * count has loaded, so it is waited on, not read once. Every object is created
 * here and removed afterwards.
 *
 * @spec openspec/specs/p2-minutes-and-decisions/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	listObjects,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-minutes-kpi-${ledger.runId}`
const APP = `${BASE}/index.php/apps/decidiq`

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Count the minutes in review through the API.
 *
 * @param page The page.
 * @return The number of minutes with lifecycle review.
 */
async function inReview(page: Page): Promise<number> {
	return (await listObjects(page, 'minutes', 500)).filter(
		(m: Record<string, unknown>) => m.lifecycle === 'review',
	).length
}

/**
 * Open the dashboard and wait for the Minutes awaiting approval tile to show a count.
 *
 * @param page  The page.
 * @param count The count it must show.
 * @return Nothing.
 */
async function expectAwaiting(page: Page, count: number): Promise<void> {
	await page.goto(`${APP}/`)
	const value = page
		.locator('.cn-widget-wrapper')
		.filter({
			has: page
				.getByText('Minutes awaiting approval', { exact: true })
				.first(),
		})
		.first()
		.locator('.cn-stats-block__count-value')
		.first()
	await expect(value).toHaveText(String(count), { timeout: 60_000 })
}

// @e2e p2-minutes-and-decisions::kpi-shows-the-minutes-awaiting-approval
test('two minutes in review raise the Minutes awaiting approval tile by two, a draft does not', async ({
	page,
}) => {
	test.setTimeout(180_000)
	const before = await inReview(page)
	await expectAwaiting(page, before)

	await createObject(page, ledger, 'minutes', {
		title: `${tag}-review-1`,
		lifecycle: 'review',
	})
	await createObject(page, ledger, 'minutes', {
		title: `${tag}-review-2`,
		lifecycle: 'review',
	})
	await createObject(page, ledger, 'minutes', {
		title: `${tag}-draft`,
		lifecycle: 'draft',
	})

	expect(await inReview(page)).toBe(before + 2)
	await expectAwaiting(page, before + 2)
})
