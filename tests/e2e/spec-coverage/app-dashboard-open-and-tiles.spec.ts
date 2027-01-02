/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The app opens on the Dashboard and its KPI tiles lead to the lists they
 * count. The admin session from globalSetup is reused.
 *
 * @e2e openspec/specs/app-dashboard/spec.md#user-opens-the-app-with-openregister-configured
 * @e2e openspec/specs/app-dashboard/spec.md#tile-navigation
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'

// @e2e app-dashboard::user-opens-the-app-with-openregister-configured
test('opening the app shows the Dashboard at the root route', async ({ page }) => {
	await page.goto(`${BASE}/apps/decidiq/`)
	await page.waitForSelector('[data-testid="app-root"]', { timeout: 30_000 })
	await expect(page.locator('h1')).toHaveText('Dashboard', { timeout: 30_000 })
	await expect(page).toHaveURL(/\/apps\/decidiq\/?$/)
	await expect(page.locator('[gs-id="2"] .cn-stats-block').first()).toBeVisible()
	await expect(page.getByTestId('cn-nav-entry-Dashboard')).toBeVisible()
})

// @e2e app-dashboard::tile-navigation
test('clicking a dashboard tile opens the list it counts', async ({ page }) => {
	await page.goto(`${BASE}/apps/decidiq/`)
	await page.waitForSelector('[data-testid="app-root"]', { timeout: 30_000 })
	await expect(page.locator('h1')).toHaveText('Dashboard', { timeout: 30_000 })
	await page.locator('[gs-id="2"] .cn-stats-block').first().click()
	await expect(page).toHaveURL(/\/apps\/decidiq\/meetings/)
	await expect(page.locator('h1')).toHaveText('Meetings')

	await page.goto(`${BASE}/apps/decidiq/`)
	await expect(page.locator('h1')).toHaveText('Dashboard', { timeout: 30_000 })
	await page.locator('[gs-id="1"] .cn-stats-block').first().click()
	await expect(page).toHaveURL(/\/apps\/decidiq\/decisions/)
	await expect(page.locator('h1')).toHaveText('Decisions')
})
