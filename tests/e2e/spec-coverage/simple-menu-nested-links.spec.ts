/*!
 * SPDX-FileCopyrightText: 2026 Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage: in the simple structure the entries the full menu
 * nests under Meetings and Bodies and members leave the menu, and each is one
 * link away on the page that used to parent it (app-navigation REQ-SSP-003).
 *
 * The CI instance runs on the full structure (tests/e2e/ci-seed.sh sets it),
 * so this file turns the setting to `simple` through the admin settings
 * endpoint and puts back what it found, as simple-structure-menu.spec.ts
 * does. The suite runs one worker, serially.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON, and what stops it. "The
 * menu has no Long-term agenda entry" holds on a menu that never drew, so the
 * test first sees Meetings in the navigation. A link read from a page that
 * failed to load would be absent too, so each link is clicked and the address
 * it opens is asserted.
 *
 * @e2e openspec/specs/app-navigation/spec.md#meetings-and-bodies-link-to-what-was-nested-under-them
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP_BASE = '/apps/decidiq'
const SETTINGS_API = '/index.php/apps/decidiq/api/settings'
const STORAGE_STATE = 'tests/e2e/.auth/admin.json'

async function requestToken(api: APIRequestContext): Promise<string> {
	return (await (await api.get('/index.php/csrftoken')).json()).token
}

async function store(api: APIRequestContext, structure: string): Promise<string> {
	const saved = await api.post(SETTINGS_API, {
		headers: {
			requesttoken: await requestToken(api),
			'Content-Type': 'application/json',
		},
		data: { menu_structure: structure },
	})
	expect(saved.status(), `POST menu_structure=${structure}`).toBe(200)
	return String((await saved.json()).config.menu_structure)
}

async function dismissSetupWizard(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) === 0) {
		return
	}
	await modal.first().getByRole('button', { name: 'Close' }).click()
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

/** Open a page's Actions menu and return its menu item by name. */
async function actionLink(page: Page, name: RegExp) {
	await page
		.getByRole('button', { name: /^(Actions|Acties)$/i })
		.first()
		.click()
	const item = page.getByRole('menuitem', { name })
	await expect(item).toBeVisible({ timeout: 60_000 })
	return item
}

test.describe('The simple structure links what the full one nests', () => {
	test.setTimeout(300_000)
	test.describe.configure({ mode: 'serial' })

	let before = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		const current = await api.get(SETTINGS_API, {
			headers: { requesttoken: await requestToken(api) },
		})
		expect(current.status(), 'GET /api/settings').toBe(200)
		before = String((await current.json()).menu_structure ?? '')
		expect(await store(api, 'simple')).toBe('simple')
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		if (before === '') {
			return
		}
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		await store(api, before === 'full' ? 'full' : 'simple')
		await api.dispose()
	})

	async function openList(page: Page, route: string): Promise<void> {
		await page.goto(`${APP_BASE}/${route}`, { waitUntil: 'domcontentloaded' })
		const nav = page.locator('[data-testid="cn-nav"]')
		await expect(nav).toBeVisible({ timeout: 60_000 })
		await dismissSetupWizard(page)
		// The menu drew and holds the parent entries, so what is missing below
		// is missing by design.
		await expect(nav.getByTestId('cn-nav-entry-Meetings')).toBeVisible({
			timeout: 30_000,
		})
		await expect(nav.getByTestId('cn-nav-entry-GovernanceBodies')).toBeVisible()
	}

	// @e2e app-navigation::meetings-and-bodies-link-to-what-was-nested-under-them
	test('Meetings links to the long-term agenda and the P&C cycles', async ({
		page,
	}) => {
		await openList(page, 'meetings')
		const nav = page.locator('[data-testid="cn-nav"]')
		await expect(nav.getByTestId('cn-nav-entry-PlannedAgenda')).toHaveCount(0)
		await expect(nav.getByTestId('cn-nav-entry-PlanningCycles')).toHaveCount(0)

		await (
			await actionLink(page, /^(Long-term agenda|Langetermijnagenda)/i)
		).click()
		await expect(page).toHaveURL(/\/planned-agenda/, { timeout: 30_000 })

		await openList(page, 'meetings')
		await (await actionLink(page, /^(P&C cycles|P&C-cycli)/i)).click()
		await expect(page).toHaveURL(/\/planning-cycles/, { timeout: 30_000 })
	})

	// @e2e app-navigation::meetings-and-bodies-link-to-what-was-nested-under-them
	test('Bodies and members links to the position holders', async ({ page }) => {
		await openList(page, 'governance-bodies')
		const nav = page.locator('[data-testid="cn-nav"]')
		await expect(nav.getByTestId('cn-nav-entry-PositionHolds')).toHaveCount(0)

		await (await actionLink(page, /^(Position holders|Functiehouders)/i)).click()
		await expect(page).toHaveURL(/\/position-holds/, { timeout: 30_000 })
	})
})
