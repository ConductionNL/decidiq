/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Pages that are not primary menu entries still render when opened by
 * address: the demoted Minutes and Engagement surfaces, and a leaf that the
 * menu layout relocated under another group.
 *
 * A menu that failed to build renders nothing, so every test first asserts
 * the entries that must be there before it reads an absence.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP_BASE = '/apps/decidiq'

/**
 * Open an app page and wait for the navigation.
 *
 * @param page The page.
 * @param path The app path, starting with a slash.
 * @return The navigation.
 */
async function openApp(page: Page, path: string): Promise<Locator> {
	await page.goto(`${APP_BASE}${path}`, { waitUntil: 'domcontentloaded' })
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	await expect(nav.getByTestId('cn-nav-entry-Dashboard')).toBeVisible({
		timeout: 60_000,
	})
	return nav
}

test.describe('Deep links to pages outside the primary menu', () => {
	test.setTimeout(180_000)

	// @e2e app-navigation::demoted-surface-remains-reachable-by-deep-link
	test('/minutes and /engagement render although neither is a menu entry', async ({
		page,
	}) => {
		for (const [path, heading] of [
			['/minutes', 'Minutes'],
			['/engagement', 'Engagement'],
		] as const) {
			const nav = await openApp(page, path)
			await expect(nav.getByTestId('cn-nav-entry-Meetings')).toBeVisible()
			await expect(nav.getByTestId(`cn-nav-entry-${heading}`)).toHaveCount(0)
			await expect(page, `${path} is not redirected`).toHaveURL(
				new RegExp(`${path}$`),
			)
			await expect(page.getByTestId('cn-page-title')).toHaveText(heading, {
				timeout: 60_000,
			})
		}
	})

	// @e2e app-navigation::a-relocated-leaf-s-page-stays-routable
	test('a relocated leaf sits under its group and its own route still renders', async ({
		page,
	}) => {
		const nav = await openApp(page, '/governing-documents')
		const leaf = nav.getByTestId('cn-nav-entry-GoverningDocuments')
		await expect(leaf).toHaveCount(1)
		const registers = nav.getByTestId('cn-nav-entry-Registers')
		await expect(
			registers.getByTestId('cn-nav-entry-GoverningDocuments'),
		).toHaveCount(1)
		await expect(page).toHaveURL(/\/governing-documents$/)
		await expect(page.getByTestId('cn-page-title')).toHaveText(
			'Governing documents',
			{ timeout: 60_000 },
		)
	})
})
