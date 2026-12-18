/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * A superseded decision in a browser (decision-management REQ-DM effective
 * status): the Route block of a decision that a later enacted decision
 * supersedes shows a banner naming that decision and its date, keeps the
 * decision's own lifecycle badge, and the banner's button opens the decision
 * that replaced it.
 *
 * Both decisions carry this run's tag in their titles; everything seeded is
 * deleted in afterAll.
 *
 * @spec openspec/specs/decision-management/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupAll,
	createObject,
	newLedger,
	OR,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

const oldTitle = `${tag} Programmabegroting 2026`
const newTitle = `${tag} Programmabegroting 2027`
let oldId = ''
let newId = ''

/**
 * Scroll the detail page down until a lazily mounted block is there: the
 * grid mounts a widget only once it comes into view.
 *
 * @param page The page.
 * @param block The block.
 */
async function scrollUntil(page: Page, block: Locator): Promise<void> {
	await page.mouse.move(700, 400)
	for (let i = 0; i < 60 && (await block.count()) === 0; i++) {
		await page.mouse.wheel(0, 400)
		await page.waitForTimeout(250)
	}
	await block.scrollIntoViewIfNeeded()
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(240_000)

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const old = await createObject(page, ledger, 'decision', {
		title: oldTitle,
		text: 'De begroting voor 2026.',
		decisionDate: '2025-11-06',
		lifecycle: 'decided',
	})
	oldId = idOf(old)
	const replacement = await createObject(page, ledger, 'decision', {
		title: newTitle,
		text: 'De begroting voor 2027, in plaats van die voor 2026.',
		decisionDate: '2026-11-05',
		supersedes: [oldId],
		lifecycle: 'decided',
	})
	newId = idOf(replacement)
	// decided -> enacted is the next declared edge; the fixture walks to decided.
	const enacted = await page.request.patch(`${OR}/decision/${newId}`, {
		headers: await writeHeaders(page),
		data: { lifecycle: 'enacted', enactedAt: '2026-11-12T10:00:00Z' },
	})
	expect(enacted.status(), await enacted.text()).toBeLessThan(300)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e decision-management::superseded-banner-with-chain-navigation
test('a superseded decision names its successor with the date and opens it', async ({
	page,
}) => {
	await page.goto(`/index.php/apps/decidiq/decisions/${oldId}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByText(oldTitle).first()).toBeVisible({ timeout: 60_000 })
	const route = page.getByTestId('decision-route-tab')
	await scrollUntil(page, route)
	await expect(route).toBeVisible({ timeout: 60_000 })

	const banner = route.getByTestId('effective-status-banner')
	await expect(banner).toBeVisible({ timeout: 60_000 })
	await expect(banner).toHaveAttribute('title', 'Superseded')
	await expect(banner).toContainText('This decision was superseded on')
	const date = new Date('2026-11-12T10:00:00Z')
	const shown = await page.evaluate(
		(iso) => new Date(iso).toLocaleDateString(),
		date.toISOString(),
	)
	await expect(banner).toContainText(shown)
	// The decision's own stage stays on the badge next to the banner.
	await expect(route.getByTestId('route-lifecycle-badge')).toBeVisible()

	const go = banner.getByTestId('effective-status-navigate')
	await expect(go).toHaveText(newTitle)
	await go.click()
	await expect(page).toHaveURL(new RegExp(`/decisions/${newId}`), {
		timeout: 30_000,
	})
	await expect(page.getByText(newTitle).first()).toBeVisible({ timeout: 60_000 })
	// The successor itself is not superseded.
	const nextRoute = page.getByTestId('decision-route-tab')
	await scrollUntil(page, nextRoute)
	await expect(nextRoute.getByTestId('route-lifecycle-badge')).toBeVisible({
		timeout: 60_000,
	})
	await expect(nextRoute.getByTestId('effective-status-banner')).toHaveCount(0)
})
