/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * My actions in the simple structure opens on the reader's own action items
 * (REQ-SAP-006).
 *
 * Two items are assigned to the signed-in reader and one to somebody else. The
 * Action items card must list the reader's two and not the third, and its
 * "All action items" link must open the action item list.
 *
 * @spec openspec/specs/app-navigation/spec.md
 */

import type { Page } from '@playwright/test'
import type { Actor } from '../support/api-actors.ts'

import { expect, test } from '@playwright/test'
import { adminActor, disposeActors, newRunId } from '../support/api-actors.ts'
import { writeHeaders } from '../workflows/governance-fixture.ts'

const APP_BASE = '/apps/decidiq'
const SETTINGS_API = '/index.php/apps/decidiq/api/settings'

const run = newRunId()
const uids: string[] = []
const ACTION_API = `${APP_BASE.replace('/apps/decidiq', '')}/index.php/apps/decidiq/api/action-items`
const mine = [`e2e-act-${run} mijn eerste`, `e2e-act-${run} mijn tweede`]
const theirs = `e2e-act-${run} van een ander`
let admin: Actor
let before = ''

/**
 * Close the first-run wizard when it is open.
 *
 * @param page The page.
 */
async function dismissSetupWizard(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) === 0) {
		return
	}
	await modal.first().getByRole('button', { name: 'Close' }).click()
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async ({ playwright }) => {
	admin = await adminActor(playwright)
	const token = (await (await admin.ctx.get('/index.php/csrftoken')).json()).token
	const current = await admin.ctx.get(SETTINGS_API, {
		headers: { requesttoken: token },
	})
	before = String((await current.json()).menu_structure ?? '')
	const saved = await admin.ctx.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: 'simple' },
	})
	expect(saved.status()).toBe(200)
})

/**
 * Create an action item through the app's write path: the schema is a
 * read-only projection of CalDAV tasks, so the object API refuses writes.
 *
 * @param page The page (its session acts).
 * @param title The item's title.
 * @param assignee The user the item is assigned to.
 */
async function seed(page: Page, title: string, assignee: string): Promise<void> {
	const resp = await page.request.post(ACTION_API, {
		headers: await writeHeaders(page),
		data: { title, assignee, taskStatus: 'open' },
	})
	expect(resp.status(), await resp.text()).toBeLessThan(300)
	const body = await resp.json()
	uids.push(String(body?.actionItem?.uid ?? body?.actionItem?.id))
}

test.afterAll(async ({ browser }) => {
	const cleaner = await browser.newPage()
	for (const uid of uids) {
		await cleaner.request
			.delete(`${ACTION_API}/${encodeURIComponent(uid)}`, {
				headers: await writeHeaders(cleaner),
			})
			.catch(() => undefined)
	}
	await cleaner.close()
	if (admin) {
		if (before !== '') {
			const token = (
				await (await admin.ctx.get('/index.php/csrftoken')).json()
			).token
			await admin.ctx.post(SETTINGS_API, {
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { menu_structure: before === 'full' ? 'full' : 'simple' },
			})
		}
	}
	await disposeActors(admin)
})

// @e2e app-navigation::a-member-opens-my-actions
test("the Action items card of My actions lists the reader's own items and links to the list", async ({
	page,
}) => {
	test.setTimeout(240_000)
	await page.goto(`${APP_BASE}/`, { waitUntil: 'domcontentloaded' })
	for (const title of mine) {
		await seed(page, title, 'admin')
	}
	await seed(page, theirs, `somebody-else-${run}`)
	await page.goto(`${APP_BASE}/my-actions`, { waitUntil: 'domcontentloaded' })
	await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
		timeout: 60_000,
	})
	await dismissSetupWizard(page)

	for (const title of mine) {
		await expect(page.getByText(title, { exact: false }).first()).toBeVisible({
			timeout: 60_000,
		})
	}
	await expect(page.getByText(theirs, { exact: false })).toHaveCount(0)

	await page
		.getByRole('link', { name: /All action items/i })
		.first()
		.click()
	await expect(page).toHaveURL(/\/action-items$/, { timeout: 30_000 })
})
