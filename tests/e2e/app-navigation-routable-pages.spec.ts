/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Pages that left the top-level menu stay reachable by their address: every
 * entry that moved under another group (menu-layout.json#relocations) and
 * every entry lifted into the settings gear (#settingsSection).
 *
 * The expected routes are read from src/manifest.json, src/manifest.d/*.json
 * and src/menu-layout.json, so a page added to either list is covered without
 * editing this file.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON, and what stops it. An unknown
 * address redirects to the dashboard, which renders a menu too. So each test
 * asserts that the address stays where it was put and that the page's own
 * title is on screen, not only that a menu exists.
 */

import type { Page as BrowserPage } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'

const APP_BASE = '/apps/decidiq'
const ROOT = join(__dirname, '..', '..', 'src')

type Page = { id: string; route: string; title?: string; type?: string }
type MenuEntry = { id: string; route?: string }

const manifest = JSON.parse(readFileSync(join(ROOT, 'manifest.json'), 'utf8'))
const pages = new Map<string, Page>()
const menu = new Map<string, MenuEntry>()
for (const p of manifest.pages ?? []) pages.set(p.id, p)
for (const m of manifest.menu ?? []) menu.set(m.id, m)
for (const file of readdirSync(join(ROOT, 'manifest.d'))) {
	if (!file.endsWith('.json')) continue
	const fragment = JSON.parse(readFileSync(join(ROOT, 'manifest.d', file), 'utf8'))
	for (const p of fragment.pages ?? []) pages.set(p.id, p)
	for (const m of fragment.menu ?? []) menu.set(m.id, m)
}
const layout = JSON.parse(readFileSync(join(ROOT, 'menu-layout.json'), 'utf8'))

/**
 * The page behind a menu entry id.
 *
 * @param id The menu entry id.
 * @return The page.
 */
function pageOf(id: string): Page {
	const entry = menu.get(id)
	expect(entry, `menu entry ${id}`).toBeTruthy()
	const page = pages.get(String(entry?.route))
	expect(page, `page of menu entry ${id}`).toBeTruthy()
	return page as Page
}

/**
 * Open a page by address and check it renders where it was put.
 *
 * @param page The browser page.
 * @param target The manifest page.
 */
async function expectRoutable(page: BrowserPage, target: Page): Promise<void> {
	await page.goto(`${APP_BASE}${target.route}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
		timeout: 60_000,
	})
	// Not bounced to the dashboard, which is what an unknown address does.
	await expect(page).toHaveURL(
		new RegExp(`${target.route.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')}$`),
		{ timeout: 30_000 },
	)
	if (target.type === 'index') {
		// An index page's own title: the dashboard's differs, so a bounce fails here too.
		await expect(page.getByTestId('cn-page-title').first()).toHaveText(
			target.title ?? target.id,
			{ timeout: 60_000 },
		)
	} else {
		// Dashboard and custom pages draw their own heading inside the main region.
		await expect(
			page.getByRole('main').getByRole('heading').first(),
		).toBeVisible({ timeout: 60_000 })
	}
}

test.describe('Pages that left the top menu stay routable', () => {
	test.setTimeout(180_000)

	for (const id of Object.keys(layout.relocations)) {
		test(`relocated entry ${id} opens by its address`, async ({ page }) => {
			await expectRoutable(page, pageOf(id))
		})
	}

	// @e2e app-navigation::a-lifted-entry-s-page-stays-routable
	for (const id of layout.settingsSection as string[]) {
		test(`settings-gear entry ${id} opens by its address`, async ({ page }) => {
			await expectRoutable(page, pageOf(id))
		})
	}
})
