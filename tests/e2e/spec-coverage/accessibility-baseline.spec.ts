/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Accessibility baseline in a browser: the page headings, the skip links and
 * the landmarks a screen reader navigates by. The admin session from
 * globalSetup is reused.
 *
 * @e2e openspec/specs/accessibility-baseline/spec.md#dashboard-page-h1
 * @e2e openspec/specs/accessibility-baseline/spec.md#list-page-h1
 * @e2e openspec/specs/accessibility-baseline/spec.md#skip-link-receives-focus
 * @e2e openspec/specs/accessibility-baseline/spec.md#skip-link-activates
 * @e2e openspec/specs/accessibility-baseline/spec.md#landmark-roles-present
 * @e2e openspec/specs/accessibility-baseline/spec.md#navigation-items-keyboard-accessible
 * @e2e openspec/specs/accessibility-baseline/spec.md#dashboard-tiles-keyboard-accessible
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'

/**
 * Open a Decidiq route and wait until the page heading has rendered.
 *
 * @param page The page.
 * @param route The route under /apps/decidiq.
 */
async function openRoute(page: Page, route: string): Promise<void> {
	await page.goto(`${BASE}/apps/decidiq${route}`)
	await page.waitForSelector('[data-testid="app-root"]', { timeout: 30_000 })
	await expect(page.locator('h1').first()).toBeVisible({ timeout: 30_000 })
}

// @e2e accessibility-baseline::dashboard-page-h1
test('the dashboard has exactly one h1 that names the page', async ({ page }) => {
	await openRoute(page, '/')
	const headings = page.locator('h1')
	await expect(headings).toHaveCount(1)
	await expect(headings).toHaveText('Dashboard')
})

// @e2e accessibility-baseline::list-page-h1
test('a list page has exactly one h1 with the entity type name', async ({
	page,
}) => {
	await openRoute(page, '/meetings')
	const headings = page.locator('h1')
	await expect(headings).toHaveCount(1)
	await expect(headings).toHaveText('Meetings')
})

// @e2e accessibility-baseline::skip-link-receives-focus
test('the first Tab press lands on a skip link that is visible', async ({
	page,
}) => {
	await openRoute(page, '/meetings')
	await page.keyboard.press('Tab')
	const focused = page.locator(':focus')
	await expect(focused).toHaveAttribute('href', /^#/)
	await expect(focused).toBeVisible()
	await expect(focused).toHaveText(/skip/i)
})

// @e2e accessibility-baseline::skip-link-activates
test('activating the skip link moves focus past the navigation to the content', async ({
	page,
}) => {
	await openRoute(page, '/meetings')
	await page.keyboard.press('Tab')
	const skip = page.locator(':focus')
	await expect(skip).toHaveAttribute('href', /^#/)
	const target = (await skip.getAttribute('href')) as string
	await page.keyboard.press('Enter')
	await expect(page).toHaveURL(new RegExp(`${target}$`))
	const inNavigation = await page.evaluate(
		() => !!document.activeElement?.closest('nav, [role="navigation"]'),
	)
	expect(inNavigation).toBe(false)
})

// @e2e accessibility-baseline::landmark-roles-present
test('navigation, main and banner landmarks are present', async ({ page }) => {
	await openRoute(page, '/')
	await expect(page.getByRole('navigation').first()).toBeAttached()
	await expect(page.getByRole('main')).toHaveCount(1)
	await expect(page.getByRole('banner').first()).toBeAttached()
})

// @e2e accessibility-baseline::navigation-items-keyboard-accessible
test('a keyboard user reaches a menu item with a visible focus ring and opens it with Enter', async ({
	page,
}) => {
	await openRoute(page, '/')
	const link = page.getByTestId('cn-nav-entry-Meetings').getByRole('link')
	await link.focus()
	await page.keyboard.press('Shift+Tab')
	await page.keyboard.press('Tab')
	await expect(link).toBeFocused()
	const ring = await link.evaluate((el) => {
		const style = getComputedStyle(el)
		const outline =
			style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0
		return outline || style.boxShadow !== 'none'
	})
	expect(ring).toBe(true)
	await page.keyboard.press('Enter')
	await expect(page).toHaveURL(/\/apps\/decidiq\/meetings/)
	await expect(page.locator('h1')).toHaveText('Meetings')
})

// @e2e accessibility-baseline::dashboard-tiles-keyboard-accessible
test('Enter on a focused dashboard tile opens the list it links to', async ({
	page,
}) => {
	await openRoute(page, '/')
	const tile = page.locator('[gs-id="2"] .cn-stats-block').first()
	await tile.focus()
	await expect(tile).toBeFocused()
	await page.keyboard.press('Enter')
	await expect(page).toHaveURL(/\/apps\/decidiq\/meetings/)
	await expect(page.locator('h1')).toHaveText('Meetings')
})
