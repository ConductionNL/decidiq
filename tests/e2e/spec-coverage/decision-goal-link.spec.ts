/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a decision that serves a goal shows the goal on its page as
 * a link to the goal's own page, and a decision that serves none says so.
 *
 * @spec openspec/specs/organisation-goals/spec.md
 */

import type { Page } from '@playwright/test'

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
const tag = `e2e-${ledger.runId}`

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * A decision with the fields the schema needs, optionally serving a goal.
 *
 * @param page The page whose session writes.
 * @param title The decision title.
 * @param goal The goal id, if any.
 * @return The created decision.
 */
async function decision(page: Page, title: string, goal?: string) {
	return createObject(page, ledger, 'decision', {
		decisionType: 'motion',
		title,
		text: 'Body text.',
		decisionDate: '2026-09-01T10:00:00Z',
		outcome: 'adopted',
		motionType: 'motion',
		proposer: 'e2e',
		lifecycle: 'deliberating',
		submittedAt: '2026-09-01T10:00:00Z',
		...(goal ? { goal } : {}),
	})
}

test.describe('the goal on a decision page', () => {
	// @e2e organisation-goals::a-clerk-links-a-decision-to-a-goal
	test("a decision that names a goal links to the goal's page", async ({
		page,
	}) => {
		const body = await createObject(page, ledger, 'governance-body', {
			name: `${tag}-body`,
			bodyType: 'legislative',
			domain: `${tag} council`,
		})
		const goal = await createObject(page, ledger, 'goal', {
			title: `${tag}-Verlichte en veilige fietsroutes`,
			description: 'Goal served by a decision.',
			horizon: 'annual',
			body: objId(body),
			deadline: '2027-01-01',
			status: 'draft',
		})
		const served = await decision(
			page,
			`${tag}-Raadsvoorstel verlichting`,
			objId(goal),
		)

		await page.goto(`${APP}/decisions/${objId(served)}`)
		const link = page.getByTestId('decision-goal-link')
		await expect(async () => {
			await page.evaluate(() => {
				for (const el of Array.from(document.querySelectorAll('*'))) {
					if (el.scrollHeight > el.clientHeight) {
						el.scrollTop = el.scrollHeight
					}
				}
			})
			await expect(link).toBeVisible({ timeout: 1_000 })
		}).toPass({ timeout: 45_000 })
		await expect(link).toContainText('Verlichte en veilige fietsroutes')
		await link.click()
		await expect(page).toHaveURL(new RegExp(`/goals/${objId(goal)}$`), {
			timeout: 15_000,
		})
	})

	// @e2e organisation-goals::a-clerk-links-a-decision-to-a-goal
	test('a decision that names no goal says it serves none', async ({ page }) => {
		const bare = await decision(page, `${tag}-Raadsvoorstel zonder doel`)
		await page.goto(`${APP}/decisions/${objId(bare)}`)
		const widget = page.getByTestId('decision-goal')
		await expect(async () => {
			await page.evaluate(() => {
				for (const el of Array.from(document.querySelectorAll('*'))) {
					if (el.scrollHeight > el.clientHeight) {
						el.scrollTop = el.scrollHeight
					}
				}
			})
			await expect(widget).toBeVisible({ timeout: 1_000 })
		}).toPass({ timeout: 45_000 })
		await expect(widget).toContainText('This decision serves no goal.')
		await expect(page.getByTestId('decision-goal-link')).toHaveCount(0)
	})
})
