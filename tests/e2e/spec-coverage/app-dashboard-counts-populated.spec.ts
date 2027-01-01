/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Upcoming meetings card counts what OpenRegister holds: scheduled
 * meetings at or after now. The test adds one such meeting, reads the same
 * collection back through the API and compares the card with that number, so
 * it holds on any instance whatever else is stored.
 *
 * @e2e openspec/specs/app-dashboard/spec.md#counts-are-populated
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from '../workflows/governance-fixture.ts'

const ledger = newLedger()

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e app-dashboard::counts-are-populated
test('the Upcoming meetings card shows the count of scheduled meetings still ahead', async ({
	page,
}) => {
	const nextYear = new Date().getUTCFullYear() + 1
	await createObject(page, ledger, 'meeting', {
		title: `kpi-count-${ledger.runId}`,
		scheduledDate: `${nextYear}-03-10T19:30:00Z`,
		lifecycle: 'scheduled',
	})

	const resp = await page.request.get(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/meeting?lifecycle=scheduled&_limit=1000`,
		{ headers: { Accept: 'application/json' } },
	)
	expect(resp.ok()).toBe(true)
	const now = Date.now()
	const ahead = ((await resp.json()).results ?? []).filter(
		(m: { scheduledDate?: string }) =>
			m.scheduledDate && Date.parse(m.scheduledDate) >= now,
	).length
	expect(ahead).toBeGreaterThan(0)

	await page.goto(`${BASE}/apps/decidiq/`)
	await page.waitForSelector('[data-testid="app-root"]', { timeout: 30_000 })
	await expect(page.locator('h1')).toHaveText('Dashboard', { timeout: 30_000 })

	const card = page.locator('[gs-id="2"] .cn-stats-block').first()
	await expect(card).toContainText(new RegExp(`(^|\\D)${ahead}(\\D|$)`))
})
