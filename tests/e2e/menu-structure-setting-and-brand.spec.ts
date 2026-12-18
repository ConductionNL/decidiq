/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The menu structure as an app setting, and the brand block of the simple
 * navigation, in a browser (app-navigation REQ-SSP-001, -003, -004, -007).
 *
 * The CI instance runs on the full structure (tests/e2e/ci-seed.sh sets it), so
 * every test here stores the structure it needs through the endpoint the admin
 * tab uses, and afterAll puts back what beforeAll found. The suite runs one
 * worker, serially, so no other spec sees the menu change under it.
 *
 * The brand block reads the instance's theming capabilities at boot, from the
 * `core/capabilities` initial state Nextcloud writes into the page. Two tests
 * change that answer for one page load by rewriting the page's HTML on its way
 * in (no theming block; a thematiq set with an emblem): that is the input the
 * scenario names, and the app reads it exactly as it reads a real one.
 *
 * WHAT WOULD MAKE THESE PASS FOR THE WRONG REASON, and what stops it. A menu
 * that failed to build draws nothing, so "the simple menu" is asserted by its
 * captions being PRESENT, and "the full menu" by an entry only the full
 * structure has being present, never by absence alone. A brand block that is
 * not drawn at all has no caption either, so the no-theming test first sees
 * the block and its app name.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP_BASE = '/apps/decidiq'
const SETTINGS_API = '/index.php/apps/decidiq/api/settings'
const ADMIN_SETTINGS = '/index.php/settings/admin/decidiq'
/** The admin session global-setup.ts signs in and saves. */
const STORAGE_STATE = 'tests/e2e/.auth/admin.json'

/** Captions only the simple structure draws. */
const SIMPLE_CAPTIONS = [
	'cn-nav-caption-DecisionMakingCaption',
	'cn-nav-caption-OrganisationCaption',
]

/**
 * The CSRF token for a write.
 *
 * @param api The request context.
 */
async function requestToken(api: APIRequestContext): Promise<string> {
	const answer = await api.get('/index.php/csrftoken')
	return (await answer.json()).token
}

/**
 * Store a value under `menu_structure` and return what the server kept.
 *
 * @param api The request context.
 * @param structure The word to store.
 */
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

/**
 * Read the stored `menu_structure`.
 *
 * @param api The request context.
 */
async function stored(api: APIRequestContext): Promise<string> {
	const current = await api.get(SETTINGS_API, {
		headers: { requesttoken: await requestToken(api) },
	})
	expect(current.status(), 'GET /api/settings').toBe(200)
	return String((await current.json()).menu_structure ?? '')
}

/**
 * Close the first-run wizard when it is open: its modal takes every click.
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

/**
 * Open the app and wait for its navigation.
 *
 * @param page The page.
 * @param path The app path.
 */
async function openApp(
	page: Page,
	path = '/',
): Promise<ReturnType<Page['locator']>> {
	await page.goto(`${APP_BASE}${path}`, { waitUntil: 'domcontentloaded' })
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	await dismissSetupWizard(page)
	return nav
}

/**
 * Assert the simple menu is drawn: both of its captions are there.
 *
 * @param nav The navigation.
 */
async function expectSimpleMenu(nav: ReturnType<Page['locator']>): Promise<void> {
	for (const id of SIMPLE_CAPTIONS) {
		await expect(nav.getByTestId(id), `${id} (simple menu)`).toBeVisible({
			timeout: 30_000,
		})
	}
}

/**
 * Assert the full menu is drawn: an entry only the full structure has is there,
 * and the simple captions are not.
 *
 * @param nav The navigation.
 */
async function expectFullMenu(nav: ReturnType<Page['locator']>): Promise<void> {
	await expect(
		nav.getByTestId('cn-nav-entry-Documentation'),
		'Documentation is an entry of the full menu only (the simple one has Help)',
	).toBeAttached({ timeout: 30_000 })
	for (const id of SIMPLE_CAPTIONS) {
		await expect(nav.getByTestId(id)).toHaveCount(0)
	}
}

/**
 * Rewrite the `core/capabilities` initial state of the next app page load.
 *
 * @param page The page.
 * @param change Turns the capabilities the server wrote into the ones to serve.
 */
async function withCapabilities(
	page: Page,
	change: (capabilities: Record<string, any>) => Record<string, any>,
): Promise<void> {
	await page.route(
		(url) => url.pathname.replace(/^\/index\.php/, '').startsWith(APP_BASE),
		async (route) => {
			if (route.request().resourceType() !== 'document') {
				await route.fallback()
				return
			}
			const response = await route.fetch()
			const html = await response.text()
			const pattern =
				/(id="initial-state-core-capabilities"\s+value=")([^"]*)(")/
			const match = html.match(pattern)
			expect(match, 'the page carries core/capabilities').not.toBeNull()
			const capabilities = JSON.parse(
				Buffer.from(match![2], 'base64').toString('utf8'),
			)
			const served = Buffer.from(
				JSON.stringify(change(capabilities)),
				'utf8',
			).toString('base64')
			await route.fulfill({
				response,
				body: html.replace(pattern, `$1${served}$3`),
			})
		},
	)
}

test.describe('The menu structure setting and the brand block', () => {
	test.setTimeout(300_000)

	let before = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		before = await stored(api)
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		// An instance that never set the key reads as simple; ci-seed.sh sets
		// full, and that is what goes back.
		await store(api, before === 'full' ? 'full' : 'simple')
		await api.dispose()
	})

	// @e2e app-navigation::an-administrator-brings-the-full-menu-back
	test('an administrator chooses Full on the admin page and the next open shows the full menu', async ({
		page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')

		await page.goto(ADMIN_SETTINGS, { waitUntil: 'domcontentloaded' })
		const section = page.getByTestId('menu-structure')
		await expect(section).toBeVisible({ timeout: 60_000 })
		await expect(section.getByRole('radio', { name: 'Simple' })).toBeChecked()

		await section.getByText('Full', { exact: true }).click()
		await expect(section.getByRole('status')).toContainText(
			/Saved\.|Opgeslagen\./,
			{ timeout: 30_000 },
		)
		expect(await stored(request)).toBe('full')

		const nav = await openApp(page)
		await expectFullMenu(nav)
	})

	// @e2e app-navigation::a-stored-value-that-is-not-a-structure
	test('a stored word that is not a structure opens the simple menu', async ({
		page,
		request,
	}) => {
		// The settings endpoint keeps what it is given: `ful` is stored as is.
		expect(await store(request, 'ful')).toBe('ful')

		const nav = await openApp(page)
		await expectSimpleMenu(nav)
	})

	// @e2e app-navigation::a-save-the-server-did-not-keep-is-not-reported-as-saved
	test('a save the server answers without the stored word is reported as not saved', async ({
		page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')

		// The write answers 200, but its config does not carry the word.
		await page.route(
			(url) => url.pathname.endsWith('/apps/decidiq/api/settings'),
			async (route) => {
				if (route.request().method() !== 'POST') {
					await route.fallback()
					return
				}
				await route.fulfill({
					status: 200,
					contentType: 'application/json',
					body: JSON.stringify({ success: true, config: {} }),
				})
			},
		)

		await page.goto(ADMIN_SETTINGS, { waitUntil: 'domcontentloaded' })
		const section = page.getByTestId('menu-structure')
		await expect(section).toBeVisible({ timeout: 60_000 })
		await section.getByText('Full', { exact: true }).click()

		await expect(
			section.getByText(
				/The menu could not be saved\. Try again\.|Het menu kon niet worden opgeslagen/,
			),
		).toBeVisible({ timeout: 30_000 })
		await expect(section.getByRole('status')).not.toContainText(
			/Saved\.|Opgeslagen\./,
		)
		// The radio goes back to what is stored.
		await expect(section.getByRole('radio', { name: 'Simple' })).toBeChecked()
		expect(await stored(request)).toBe('simple')
	})

	// @e2e app-navigation::the-brand-block-names-the-instance
	test('the simple navigation names the app and the instance, and its button opens Proposals', async ({
		page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		const capabilities = await (
			await request.get('/ocs/v2.php/cloud/capabilities?format=json', {
				headers: { 'OCS-APIRequest': 'true' },
			})
		).json()
		const theming = capabilities.ocs.data.capabilities.theming
		expect(theming?.name, 'the instance answers a theming name').toBeTruthy()

		const nav = await openApp(page)
		await expectSimpleMenu(nav)
		const brand = page.getByTestId('cn-brand-bar-brand')
		await expect(brand).toBeVisible({ timeout: 30_000 })
		await expect(brand.locator('.cn-brand-bar__name')).toHaveText('decidiq')
		await expect(brand.locator('.cn-brand-bar__caption')).toHaveText(
			theming.name,
		)
		await expect(brand.locator('img')).toHaveAttribute('src', theming.logo)

		const primary = page.getByTestId('cn-nav-primary-action')
		await expect(primary).toContainText(/New proposal|Nieuw voorstel/)
		await primary.getByRole('link').first().click()
		await expect(page).toHaveURL(/\/apps\/decidiq\/motions$/, {
			timeout: 30_000,
		})
	})

	// @e2e app-navigation::the-instance-has-no-theming-answer
	test('without theming capabilities the brand block has no caption and no logo', async ({
		page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		await withCapabilities(page, (capabilities) => {
			const { theming: _dropped, ...rest } = capabilities
			return rest
		})

		const nav = await openApp(page)
		await expectSimpleMenu(nav)
		const brand = page.getByTestId('cn-brand-bar-brand')
		await expect(brand).toBeVisible({ timeout: 30_000 })
		await expect(brand.locator('.cn-brand-bar__name')).toHaveText('decidiq')
		await expect(brand.locator('.cn-brand-bar__caption')).toHaveCount(0)
		await expect(brand.locator('img')).toHaveCount(0)
	})

	// @e2e app-navigation::the-brand-block-shows-the-emblem-not-the-wordmark
	test('the brand block shows the set emblem, and the theming logo when the set has none', async ({
		page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		const emblem = '/apps/decidiq/img/app.svg'
		await withCapabilities(page, (capabilities) => ({
			...capabilities,
			nldesign: { logos: { emblem } },
		}))

		const nav = await openApp(page)
		await expectSimpleMenu(nav)
		const brand = page.getByTestId('cn-brand-bar-brand')
		await expect(brand.locator('img')).toHaveAttribute('src', emblem, {
			timeout: 30_000,
		})

		// A set without an emblem: the theming logo.
		await page.unrouteAll({ behavior: 'wait' })
		await withCapabilities(page, (capabilities) => ({
			...capabilities,
			nldesign: { logos: {} },
		}))
		await openApp(page)
		const logo = await page.evaluate(
			() =>
				JSON.parse(
					atob(
						(
							document.getElementById(
								'initial-state-core-capabilities',
							) as HTMLInputElement
						).value,
					),
				).theming.logo,
		)
		expect(logo).toBeTruthy()
		await expect(brand.locator('img')).toHaveAttribute('src', logo, {
			timeout: 30_000,
		})
	})

	// @e2e app-navigation::the-links-exist-in-the-simple-structure-only
	test('in the full structure Proposals carries no header links', async ({
		page,
		request,
	}) => {
		expect(await store(request, 'full')).toBe('full')

		const nav = await openApp(page, '/motions')
		await expectFullMenu(nav)
		await expect(
			page.getByRole('heading', {
				level: 1,
				name: /Motions|Moties|Proposals|Voorstellen/,
			}),
		).toBeVisible({
			timeout: 60_000,
		})
		const actions = page.getByRole('button', { name: /^(Actions|Acties)$/i })
		if ((await actions.count()) > 0) {
			await actions.first().click()
			await expect(page.getByRole('menu').first()).toBeVisible()
			await expect(
				page.getByRole('menuitem', {
					name: /^(Urgent decisions|Spoedbesluiten)$/i,
				}),
			).toHaveCount(0)
		}
		await expect(
			page.locator('#app-content-vue').getByRole('link', {
				name: /^(Urgent decisions|Spoedbesluiten)$/i,
			}),
		).toHaveCount(0)
	})
})
