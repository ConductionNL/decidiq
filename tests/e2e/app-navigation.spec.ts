/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The full navigation, in a browser: the six top-level groups, the leaves
 * relocated under them, the settings gear, the retired Motions entry and the
 * routes that stay reachable by address, the per-mode labels and the settings
 * page's version card and re-import button.
 *
 * The suite runs on the full structure (tests/e2e/ci-seed.sh sets it). The
 * mode tests change `organisatie_modus` through the same endpoint the admin
 * page uses and put back what they found; the suite runs one worker, so no
 * other spec sees the change.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON, and what stops it. A menu
 * that failed to build renders nothing, and "no Motions entry" holds on an
 * empty navigation. So every test that reads an absence first asserts the
 * entries that must be there.
 */

import type {
	APIRequestContext,
	Locator,
	Page,
	PlaywrightWorkerArgs,
} from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminActor, OR } from './support/api-actors.ts'

const APP_BASE = '/apps/decidiq'
const SETTINGS_API = '/index.php/apps/decidiq/api/settings'
const STORAGE_STATE = 'tests/e2e/.auth/admin.json'

/** The primary top-level groups of the full structure, in order. */
const PRIMARY = [
	'Dashboard',
	'Meetings',
	'Decisions',
	'ActionItems',
	'GovernanceBodies',
	'Registers',
]

/**
 * Open a page of the app and wait for the navigation.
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

/**
 * The ids of the entries that sit in the same list as Dashboard: the
 * primary top level, without footer, settings or nested children.
 *
 * @param nav The navigation.
 */
async function primaryIds(nav: Locator): Promise<string[]> {
	return nav.evaluate((root) => {
		const dashboard = root.querySelector(
			'[data-testid="cn-nav-entry-Dashboard"]',
		)
		const list = dashboard?.parentElement
		if (!list) {
			return []
		}
		return Array.from(list.children)
			.map((node) => node.getAttribute('data-testid') ?? '')
			.filter((id) => id.startsWith('cn-nav-entry-'))
			.map((id) => id.slice('cn-nav-entry-'.length))
	})
}

/**
 * The CSRF token for a cookie-session call.
 *
 * @param api The request context.
 */
async function requestToken(api: APIRequestContext): Promise<string> {
	const answer = await api.get('/index.php/csrftoken')
	return (await answer.json()).token
}

/**
 * Read one app setting.
 *
 * @param api The request context.
 * @param key The setting.
 */
async function readSetting(api: APIRequestContext, key: string): Promise<string> {
	const answer = await api.get(SETTINGS_API, {
		headers: { requesttoken: await requestToken(api) },
	})
	expect(answer.status(), 'GET /api/settings').toBe(200)
	return String((await answer.json())[key] ?? '')
}

/**
 * Store one app setting and return what the server kept.
 *
 * @param api The request context.
 * @param key The setting.
 * @param value Its value.
 */
async function storeSetting(
	api: APIRequestContext,
	key: string,
	value: string,
): Promise<string> {
	const saved = await api.post(SETTINGS_API, {
		data: { [key]: value },
		headers: {
			'Content-Type': 'application/json',
			requesttoken: await requestToken(api),
		},
	})
	expect(saved.status(), `POST ${key}=${value}`).toBe(200)
	return String((await saved.json()).config[key] ?? '')
}

/**
 * The id of the first seeded object of a schema whose title starts with the
 * ci-seed prefix.
 *
 * @param playwright The Playwright fixture.
 * @param schema The schema slug.
 * @param filter Extra query filter.
 */
async function seededObject(
	playwright: PlaywrightWorkerArgs['playwright'],
	schema: string,
	filter = '',
): Promise<{ id: string; title: string }> {
	const admin = await adminActor(playwright)
	const answer = await admin.ctx.get(`${OR}/${schema}?_limit=50${filter}`)
	expect(answer.status(), `GET ${schema}`).toBe(200)
	const rows = (await answer.json()).results as Array<Record<string, unknown>>
	await admin.ctx.dispose()
	const row = rows.find((item) => String(item.title ?? '').startsWith('e2e-seed'))
	expect(row, `ci-seed.sh seeds a ${schema}`).toBeTruthy()
	const self = (row?.['@self'] ?? {}) as Record<string, unknown>
	return { id: String(row?.id ?? self.id), title: String(row?.title) }
}

test.describe('The full navigation', () => {
	test.setTimeout(180_000)

	// @e2e app-navigation::settings-load-successfully-with-openregister
	// @e2e app-navigation::exactly-six-primary-top-level-items-are-rendered
	test('the ready app shows exactly six primary groups, in order', async ({
		page,
	}) => {
		const nav = await openApp(page, '/')
		for (const id of PRIMARY) {
			await expect(nav.getByTestId(`cn-nav-entry-${id}`)).toBeVisible()
		}
		expect(await primaryIds(nav)).toEqual(PRIMARY)
		// The router view renders next to the menu: the dashboard's own content.
		await expect(
			page.locator('#app-content-vue, .app-content').first(),
		).toBeVisible()
	})

	// @e2e app-navigation::organisation-item-is-present-and-routes-to-governancebodies
	test('the bodies group keeps its id and opens the governance bodies list', async ({
		page,
	}) => {
		const nav = await openApp(page, '/')
		const bodies = nav.getByTestId('cn-nav-entry-GovernanceBodies')
		await expect(bodies).toBeVisible()
		await expect(
			bodies.locator('.app-navigation-entry-link').first(),
		).toHaveAttribute('href', /\/governance-bodies$/)
		await bodies.locator('.app-navigation-entry-link').first().click()
		await expect(page).toHaveURL(/\/governance-bodies$/, { timeout: 30_000 })
		await expect(bodies.locator('.app-navigation-entry').first()).toHaveClass(
			/active/,
		)
	})

	// @e2e app-navigation::registers-is-a-route-less-expandable-group
	test('Registers has no page of its own and its title opens and closes its children', async ({
		page,
	}) => {
		const nav = await openApp(page, '/meetings')
		const registers = nav.getByTestId('cn-nav-entry-Registers')
		const link = registers.locator('.app-navigation-entry-link').first()
		await expect(link).toHaveAttribute('href', '#')
		const child = nav.getByTestId('cn-nav-entry-GoverningDocuments')

		const before = page.url()
		const wasOpen = await link.getAttribute('aria-expanded')
		await link.click()
		await expect(link).not.toHaveAttribute('aria-expanded', wasOpen ?? 'false')
		expect(page.url(), 'clicking Registers does not navigate').toBe(before)
		const nowOpen = await link.getAttribute('aria-expanded')
		if (nowOpen === 'true') {
			await expect(child).toBeVisible()
		} else {
			await expect(child).toBeHidden()
		}
		await link.click()
		await expect(link).toHaveAttribute('aria-expanded', wasOpen ?? 'false')
		expect(page.url()).toBe(before)
	})

	// @e2e app-navigation::active-route-is-highlighted
	test('the Meetings entry is the active one on /meetings', async ({ page }) => {
		const nav = await openApp(page, '/meetings')
		const meetings = nav.getByTestId('cn-nav-entry-Meetings')
		await expect(meetings.locator('.app-navigation-entry').first()).toHaveClass(
			/active/,
		)
		await expect(
			meetings.locator('.app-navigation-entry-link').first(),
		).toHaveAttribute('aria-current', 'page')
		await expect(
			nav
				.getByTestId('cn-nav-entry-Decisions')
				.locator('.app-navigation-entry')
				.first(),
		).not.toHaveClass(/active/)
	})

	// @e2e app-navigation::unknown-route-redirects-to-dashboard
	test('an unknown address lands on the dashboard', async ({ page }) => {
		const nav = await openApp(page, '/no-such-page-anywhere')
		await expect(page).toHaveURL(/\/apps\/decidiq\/$/, { timeout: 30_000 })
		await expect(
			nav
				.getByTestId('cn-nav-entry-Dashboard')
				.locator('.app-navigation-entry')
				.first(),
		).toHaveClass(/active/)
	})

	// @e2e app-navigation::detail-route-receives-entity-id-as-prop
	test('a meeting address opens that meeting', async ({ page, playwright }) => {
		const meeting = await seededObject(playwright, 'meeting')
		await openApp(page, `/meetings/${meeting.id}`)
		await expect(page).toHaveURL(new RegExp(`/meetings/${meeting.id}$`))
		await expect(
			page.getByText(meeting.title, { exact: true }).first(),
		).toBeVisible({ timeout: 60_000 })
	})

	// @e2e app-navigation::top-navigation-no-longer-shows-a-standalone-motions-item
	test('the menu has no Motions entry and keeps the other groups', async ({
		page,
	}) => {
		const nav = await openApp(page, '/')
		for (const id of PRIMARY) {
			await expect(nav.getByTestId(`cn-nav-entry-${id}`)).toBeVisible()
		}
		await expect(nav.getByTestId('cn-nav-entry-Motions')).toHaveCount(0)
		await expect(nav.locator('[data-cn-route="Motions"]')).toHaveCount(0)
	})

	// @e2e app-navigation::the-motions-deep-link-still-renders-after-the-menu-item-is-retired
	// @e2e app-navigation::motions-index-actions-still-navigate
	test('/motions lists motions only, and a row View opens the motion', async ({
		page,
		playwright,
	}) => {
		const motion = await seededObject(
			playwright,
			'decision',
			'&decisionType=motion',
		)
		await openApp(page, '/motions')
		const rows = page.locator('tbody tr')
		await expect(rows.filter({ hasText: motion.title }).first()).toBeVisible({
			timeout: 60_000,
		})
		// ci-seed.sh also seeds an amendment and a meeting outcome; neither is a motion.
		await expect(page.getByText('e2e-seed Amendement op de motie')).toHaveCount(
			0,
		)
		await expect(
			page.getByText('e2e-seed Vaststelling begroting 2026'),
		).toHaveCount(0)

		await page
			.getByRole('button', { name: `Actions for ${motion.title}` })
			.click()
		await page.getByRole('menuitem', { name: 'View' }).click()
		await expect(page).toHaveURL(new RegExp(`/motions/${motion.id}$`), {
			timeout: 30_000,
		})
		await expect(
			page.getByText(motion.title, { exact: true }).first(),
		).toBeVisible({
			timeout: 60_000,
		})
	})

	// @e2e app-navigation::motion-detail-deep-link-still-resolves
	test('a motion address opens that motion', async ({ page, playwright }) => {
		const motion = await seededObject(
			playwright,
			'decision',
			'&decisionType=motion',
		)
		await openApp(page, `/motions/${motion.id}`)
		await expect(page).toHaveURL(new RegExp(`/motions/${motion.id}$`))
		await expect(
			page.getByText(motion.title, { exact: true }).first(),
		).toBeVisible({
			timeout: 60_000,
		})
	})

	// @e2e app-navigation::a-motions-filtered-view-is-reachable-from-decisions
	test('the Motions view on Decisions narrows the list to motions', async ({
		page,
		playwright,
	}) => {
		const motion = await seededObject(
			playwright,
			'decision',
			'&decisionType=motion',
		)
		await openApp(page, '/decisions')
		await expect(
			page.getByText('e2e-seed Vaststelling begroting 2026').first(),
		).toBeVisible({ timeout: 60_000 })
		// The chip filters the Decisions list in place (the library reads the
		// chip's filter; its page and route keys only name the Motions page).
		await page
			.getByRole('button', { name: /^Motions\b/ })
			.first()
			.click()
		await expect(page.getByText(motion.title).first()).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			page.getByText('e2e-seed Vaststelling begroting 2026'),
		).toHaveCount(0)
	})

	// @e2e app-navigation::a-fragment-leaf-renders-as-a-child-of-its-target-group
	// @e2e app-navigation::a-relocated-leafs-page-stays-routable
	test('Urgent decisions sits under Decisions and its page opens from there', async ({
		page,
	}) => {
		const nav = await openApp(page, '/decisions')
		const decisions = nav.getByTestId('cn-nav-entry-Decisions')
		const urgent = decisions.getByTestId('cn-nav-entry-UrgentDecisions')
		await expect(urgent).toBeAttached()
		expect(await primaryIds(nav)).not.toContain('UrgentDecisions')
		if (!(await urgent.isVisible())) {
			await decisions.locator('.app-navigation-entry-link').first().click()
		}
		await expect(urgent).toBeVisible()
		await urgent.getByRole('link').first().click()
		await expect(page).toHaveURL(/\/urgent-decisions$/, { timeout: 30_000 })
		await expect(urgent.locator('.app-navigation-entry').first()).toHaveClass(
			/active/,
		)
	})

	// @e2e app-navigation::a-listed-entry-renders-inside-the-settings-gear-not-the-primary-nav
	// @e2e app-navigation::a-lifted-entrys-page-stays-routable
	// @e2e app-navigation::no-two-gear-entries-share-a-label
	test('Meeting types sits in the settings gear, opens from there, and no two gear entries share a label', async ({
		page,
	}) => {
		const nav = await openApp(page, '/')
		const gear = nav.getByTestId('cn-nav-settings')
		const entry = gear.getByTestId('cn-nav-entry-MeetingTypes')
		await expect(entry).toBeAttached()
		expect(await primaryIds(nav)).not.toContain('MeetingTypes')
		// Not anywhere outside the gear either.
		await expect(nav.getByTestId('cn-nav-entry-MeetingTypes')).toHaveCount(1)

		const labels = await gear
			.locator('[data-testid^="cn-nav-entry-"] .app-navigation-entry__name')
			.allTextContents()
		const trimmed = labels.map((label) => label.trim()).filter(Boolean)
		expect(trimmed.length, 'the gear lists its entries').toBeGreaterThan(5)
		expect(new Set(trimmed).size, `gear labels: ${trimmed.join(', ')}`).toBe(
			trimmed.length,
		)

		if (!(await entry.isVisible())) {
			await gear.getByRole('button').first().click()
		}
		await expect(entry).toBeVisible()
		await entry.getByRole('link').first().click()
		await expect(page).toHaveURL(/\/meeting-types$/, { timeout: 30_000 })
	})
})

test.describe('Mode labels', () => {
	test.setTimeout(180_000)

	let before = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		before = await readSetting(api, 'organisatie_modus')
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
		await storeSetting(api, 'organisatie_modus', before)
		await api.dispose()
	})

	/**
	 * Switch the mode, open the app and return the label of a menu entry.
	 *
	 * @param page The page.
	 * @param mode The organisation mode.
	 * @param id The menu entry.
	 */
	async function labelIn(page: Page, mode: string, id: string): Promise<string> {
		expect(await storeSetting(page.request, 'organisatie_modus', mode)).toBe(
			mode,
		)
		const nav = await openApp(page, '/')
		const name = nav
			.getByTestId(`cn-nav-entry-${id}`)
			.locator('.app-navigation-entry__name')
			.first()
		await expect(name).toBeVisible()
		return (await name.textContent())?.trim() ?? ''
	}

	// @e2e app-navigation::bodies-item-relabels-by-mode
	test('the bodies entry reads Bodies, Board and Teams in gov, corp and ops mode', async ({
		page,
	}) => {
		expect(await labelIn(page, 'gov', 'GovernanceBodies')).toBe('Bodies')
		expect(await labelIn(page, 'corp', 'GovernanceBodies')).toBe('Board')
		expect(await labelIn(page, 'ops', 'GovernanceBodies')).toBe('Teams')
	})

	// @e2e app-navigation::unmapped-label-falls-back-to-canonical
	test('an entry the mode map does not name keeps its own label', async ({
		page,
	}) => {
		// corp rewords Bodies and Decisions; Meetings is not in its map.
		expect(await labelIn(page, 'corp', 'Decisions')).toBe('Resolutions')
		expect(await labelIn(page, 'corp', 'Meetings')).toBe('Meetings')
	})

	// @e2e app-navigation::default-mode-keeps-governance-labels
	test('without a stored mode the governance labels show', async ({ page }) => {
		// An empty value is what an instance that never chose a mode reads as.
		await storeSetting(page.request, 'organisatie_modus', '')
		const nav = await openApp(page, '/')
		await expect(
			nav
				.getByTestId('cn-nav-entry-GovernanceBodies')
				.locator('.app-navigation-entry__name')
				.first(),
		).toHaveText('Bodies')
		await expect(
			nav
				.getByTestId('cn-nav-entry-Decisions')
				.locator('.app-navigation-entry__name')
				.first(),
		).toHaveText('Decisions')
	})
})

test.describe('The settings page', () => {
	test.setTimeout(240_000)

	// @e2e app-navigation::version-card-is-always-first
	test('the version card is the first section', async ({ page }) => {
		await page.goto('/index.php/settings/admin/decidiq', {
			waitUntil: 'domcontentloaded',
		})
		const version = page.getByRole('heading', { name: 'Version information' })
		await expect(version).toBeVisible({ timeout: 60_000 })
		// Every heading of the page in document order: the navigation's own
		// Personal and Administration, the page title Administration, and then
		// the cards. The version card comes before any other card.
		const headings = (await page.getByRole('heading').allTextContents()).map(
			(text) => text.trim(),
		)
		const title = headings.lastIndexOf('Administration')
		expect(title, `headings: ${headings.join(' | ')}`).toBeGreaterThan(-1)
		const cards = headings.slice(title + 1).filter(Boolean)
		expect(cards[0], `headings: ${headings.join(' | ')}`).toBe(
			'Version information',
		)
		expect(cards).toContain('Organisation')
	})

	// @e2e app-navigation::re-import-button-triggers-register-reload
	test('Import configuration again posts to settings/load and says it worked', async ({
		page,
	}) => {
		await page.goto('/index.php/settings/admin/decidiq', {
			waitUntil: 'domcontentloaded',
		})
		const button = page.getByRole('button', {
			name: 'Import configuration again',
		})
		await expect(button).toBeVisible({ timeout: 60_000 })
		const posted = page.waitForResponse(
			(response) =>
				response.request().method() === 'POST'
				&& /\/apps\/decidiq\/api\/settings\/load$/.test(response.url()),
			{ timeout: 180_000 },
		)
		await button.click()
		const response = await posted
		expect(response.status()).toBe(200)
		const body = await response.json()
		expect(body.success, JSON.stringify(body).slice(0, 300)).not.toBe(false)
		const message = String(
			body.message || 'Configuration re-imported successfully',
		)
		await expect(page.getByText(message).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(button).toBeEnabled({ timeout: 30_000 })
	})
})
