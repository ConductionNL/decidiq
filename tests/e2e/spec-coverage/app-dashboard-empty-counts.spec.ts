/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A KPI card over a collection that holds nothing reads 0 and draws no error.
 * The voting-round collection is the empty one: the CI seed loads no example
 * set, so no round exists. The test asks OpenRegister first and skips, with
 * the reason, on an instance that does hold rounds.
 *
 * @e2e openspec/specs/app-dashboard/spec.md#no-objects-exist-yet
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'

// @e2e app-dashboard::no-objects-exist-yet
test('a KPI card over an empty collection reads 0 without an error', async ({
	page,
}) => {
	const resp = await page.request.get(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/voting-round?_limit=1`,
		{ headers: { Accept: 'application/json' } },
	)
	expect(resp.ok()).toBe(true)
	const total = (await resp.json()).total
	test.skip(total !== 0, `this instance holds ${total} voting rounds`)

	await page.goto(`${BASE}/apps/decidiq/`)
	await page.waitForSelector('[data-testid="app-root"]', { timeout: 30_000 })
	await expect(page.locator('h1')).toHaveText('Dashboard', { timeout: 30_000 })

	const card = page.getByTestId('pending-votes-kpi')
	await expect(card).toBeVisible()
	await expect(card).toContainText(/(^|\D)0(\D|$)/)
	await expect(card).not.toContainText(/error|could not|failed/i)
	await expect(card.locator('[role="alert"]')).toHaveCount(0)
})
