/*!
 * SPDX-FileCopyrightText: 2026 Decidesk Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

import type { Browser, Locator, Page } from '@playwright/test'

import { expect } from '@playwright/test'
import { BASE_URL } from '../base-url.ts'

/**
 * A browser page signed in as a fixture user, through the login form.
 *
 * Nextcloud 34 answers a page route that carries only basic credentials with
 * a redirect to the login page, so a context with `httpCredentials` lands on
 * the login form and every assertion after it reads as an app red. The
 * walkthrough, the first-time-setup wizard and the support dialog are marked
 * as seen, as global-setup.ts does for the administrator: their masks would
 * intercept every click of a fresh user.
 *
 * @param browser  The Playwright browser.
 * @param uid      The user.
 * @param password The user's password.
 * @return The signed-in page.
 */
export async function signInAs(
	browser: Browser,
	uid: string,
	password: string,
): Promise<Page> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	await context.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-walkthrough-seen:decidiq', '9999.0.0')
			window.localStorage.setItem('cn-support-dialog-shown:decidiq', '1')
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(
					`cn-setup-wizard-dismissed:decidiq:${v}`,
					'1',
				)
			}
		} catch {
			// Non-fatal: no storage.
		}
	})
	const page = await context.newPage()
	await page.goto(`${BASE_URL}/index.php/login`)
	await page.locator('input[name="user"]').fill(uid)
	await page.locator('input[name="password"]').fill(password)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'))
	return page
}

/**
 * One widget of a detail page, scrolled into view.
 *
 * A detail page is one grid of widgets (no tabs); a widget low on it mounts
 * its component only once it scrolls into view.
 *
 * @param page     The page.
 * @param widgetId The widget id of the page's manifest layout (its group's name).
 * @return The widget's group.
 */
export async function widgetOn(page: Page, widgetId: string): Promise<Locator> {
	const host = page.getByRole('group', { name: widgetId, exact: true })
	await expect(host).toBeAttached({ timeout: 20_000 })
	await host.scrollIntoViewIfNeeded()
	return host
}
