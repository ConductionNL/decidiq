/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a goal that nothing points at shows an empty state on its
 * page, not an empty table.
 *
 * @spec openspec/specs/organisation-goals/spec.md
 */

import { expect, test } from '@playwright/test'
import {
	BASE,
	cleanupAll,
	createObject,
	newLedger,
	objId,
} from '../workflows/governance-fixture.ts'

const ledger = newLedger()
const APP = `${BASE}/index.php/apps/decidiq`

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

test.describe('the page of a goal nothing points at', () => {
	// @e2e organisation-goals::a-goal-nothing-points-at
	test('says that nothing is linked yet and lists no rows', async ({ page }) => {
		const body = await createObject(page, ledger, 'governance-body', {
			name: `e2e-${ledger.runId}-body`,
			bodyType: 'legislative',
			domain: `e2e-${ledger.runId} council`,
		})
		const goal = await createObject(page, ledger, 'goal', {
			title: `e2e-${ledger.runId}-Goal nothing points at`,
			description: 'A new goal with no linked objects.',
			horizon: 'annual',
			body: objId(body),
			deadline: '2027-01-01',
			status: 'draft',
		})

		await page.goto(`${APP}/goals/${objId(goal)}`)
		const empty = page.getByTestId('goal-contributions-empty')
		// Widgets below the first screen mount as they scroll near, so scroll
		// every scrollable element until the empty state is there.
		await expect(async () => {
			await page.evaluate(() => {
				for (const el of Array.from(document.querySelectorAll('*'))) {
					if (el.scrollHeight > el.clientHeight) {
						el.scrollTop = el.scrollHeight
					}
				}
			})
			await expect(empty).toBeVisible({ timeout: 1_000 })
		}).toPass({ timeout: 45_000 })
		await expect(empty).toContainText('Nothing is linked to this goal yet.')
		await expect(page.getByTestId('goal-contributions-total')).toHaveText('0')
	})
})
