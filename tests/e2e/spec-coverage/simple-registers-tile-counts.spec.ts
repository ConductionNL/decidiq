/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The Registers page of the simple structure counts what it opens
 * (REQ-SSP-006).
 *
 * Each tile must show the number of records in the schema of the list the tile
 * opens, with no filter. The count is compared with OpenRegister's own total
 * for that schema, after the spec added records to two registers so the numbers
 * are not all zero. A tile that counted another schema, or a filtered subset,
 * would show a different number for at least one register.
 *
 * @spec openspec/specs/app-navigation/spec.md
 */

import type { Page } from '@playwright/test'
import type { Actor } from '../support/api-actors.ts'

import { expect, test } from '@playwright/test'
import {
	adminActor,
	createObject,
	disposeActors,
	newRunId,
	ObjectLedger,
	OR,
} from '../support/api-actors.ts'

const APP_BASE = '/apps/decidiq'
const SETTINGS_API = '/index.php/apps/decidiq/api/settings'

/** The eleven tiles: label, schema it counts, and the address of the list it opens. */
const TILES: Array<{ label: string; schema: string; path: RegExp }> = [
	{
		label: 'Governing documents',
		schema: 'governing-document',
		path: /\/governing-documents$/,
	},
	{
		label: 'Delegations & mandates',
		schema: 'authority-delegation',
		path: /\/authority-delegations$/,
	},
	{
		label: 'Confidentiality register',
		schema: 'confidentiality-restriction',
		path: /\/confidentiality-restrictions$/,
	},
	{ label: 'Gifts', schema: 'declared-gift', path: /\/declared-gifts$/ },
	{
		label: 'Other positions',
		schema: 'ancillary-position',
		path: /\/ancillary-positions$/,
	},
	{
		label: 'Proxy authorizations',
		schema: 'proxy-authorization',
		path: /\/proxy-authorizations$/,
	},
	{
		label: 'Onboarding',
		schema: 'member-onboarding',
		path: /\/member-onboarding$/,
	},
	{
		label: 'Offboarding',
		schema: 'member-offboarding',
		path: /\/member-offboarding$/,
	},
	{
		label: 'Audit statements',
		schema: 'audit-statement',
		path: /\/audit-statements$/,
	},
	{ label: 'Goals', schema: 'goal', path: /\/goals$/ },
	{ label: 'Archive', schema: 'archival-dossier', path: /\/archive$/ },
]

const run = newRunId()
const ledger = new ObjectLedger(['governing-document', 'governance-body'])
let admin: Actor
let before = ''

/**
 * The total OpenRegister reports for a schema.
 *
 * @param schema The schema slug.
 */
async function totalOf(schema: string): Promise<number> {
	const resp = await admin.ctx.get(`${OR}/${schema}`, { params: { _limit: 1 } })
	expect(resp.status(), `GET ${schema}`).toBe(200)
	return Number((await resp.json()).total)
}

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

	const body = await createObject(admin, ledger, 'governance-body', {
		name: `e2e-reg-${run} raad`,
		bodyType: 'association',
		domain: 'association',
	})
	for (const n of [1, 2]) {
		await createObject(admin, ledger, 'governing-document', {
			type: 'articles-of-association',
			citationTitle: `e2e-reg-${run} document ${n}`,
			governingBody: body.id ?? body['@self']?.id,
			status: 'in-force',
			isPublic: false,
		})
	}
})

test.afterAll(async () => {
	if (admin) {
		await ledger.cleanup(admin)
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

// @e2e app-navigation::a-tile-counts-the-list-it-opens
test('every tile of the Registers page shows the unfiltered total of the schema it opens', async ({
	page,
}) => {
	test.setTimeout(240_000)
	await page.goto(`${APP_BASE}/registers`, { waitUntil: 'domcontentloaded' })
	await expect(page.locator('[data-testid="cn-dashboard-page"]')).toBeVisible({
		timeout: 60_000,
	})
	await dismissSetupWizard(page)

	// The spec's own two documents are in the count, so this is not all zeros.
	expect(await totalOf('governing-document')).toBeGreaterThanOrEqual(2)

	const tileOf = (label: string) =>
		page
			.locator('[data-testid="cn-dashboard-page"] a.cn-stat-widget')
			.filter({
				has: page.locator('.cn-stat-widget__label', { hasText: label }),
			})
			.first()
	const read = async (label: string): Promise<number> => {
		const text = (
			await tileOf(label).locator('.cn-stat-widget__value').innerText()
		).replace(/[^\d]/g, '')
		return Number(text)
	}

	for (const tile of TILES) {
		const expected = await totalOf(tile.schema)
		await expect
			.poll(() => read(tile.label), {
				message: `tile ${tile.label} counts ${tile.schema}`,
				timeout: 30_000,
			})
			.toBe(expected)
	}
})

// @e2e app-navigation::a-tile-counts-the-list-it-opens
test('a tile opens the list of the register it counts', async ({ page }) => {
	test.setTimeout(420_000)
	for (const tile of TILES) {
		await page.goto(`${APP_BASE}/registers`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="cn-dashboard-page"]')).toBeVisible({
			timeout: 60_000,
		})
		await dismissSetupWizard(page)
		await page
			.locator('[data-testid="cn-dashboard-page"] a.cn-stat-widget')
			.filter({
				has: page.locator('.cn-stat-widget__label', { hasText: tile.label }),
			})
			.first()
			.click()
		await expect(page).toHaveURL(tile.path, { timeout: 30_000 })
		expect(page.url()).not.toMatch(/\/registers$/)
	}
})
