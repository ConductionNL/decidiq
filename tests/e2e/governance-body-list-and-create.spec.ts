/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the governance bodies list shows the seeded bodies with
 * their columns, narrows by body type, and the create dialog refuses a save
 * until the required fields are filled and then persists the body.
 *
 * Written, not run here: it needs a live instance with OpenRegister.
 *
 * @spec openspec/specs/governance-body-crud/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { OR } from './support/api-actors.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const APP_BASE = '/apps/decidiq'
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

test.describe.configure({ mode: 'serial' })
test.setTimeout(180_000)

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Open the governance bodies list narrowed to this run's bodies.
 *
 * @param page The signed-in page.
 */
async function openBodies(page: Page): Promise<void> {
	await page.goto(`${APP_BASE}/governance-bodies`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(
		page.getByRole('heading', { name: 'Governance bodies' }).first(),
	).toBeVisible({ timeout: 60_000 })
	await page
		.getByRole('button', { name: /^All\b/ })
		.first()
		.click()
	await page.getByPlaceholder('Search in this list').fill(tag)
}

/**
 * The table rows of the list.
 *
 * @param page The page.
 */
function rows(page: Page): Locator {
	return page.locator('tbody tr')
}

// @e2e governance-body-crud::user-views-governance-body-list
test('the list shows the seeded bodies with name, type and domain', async ({
	page,
}) => {
	await createObject(page, ledger, 'governance-body', {
		name: `${tag} Gemeenteraad`,
		bodyType: 'legislative',
		domain: `${tag} gemeente`,
	})
	await createObject(page, ledger, 'governance-body', {
		name: `${tag} Commissie Ruimte`,
		bodyType: 'advisory-body',
		domain: `${tag} ruimte`,
	})

	await openBodies(page)
	await expect(rows(page)).toHaveCount(2, { timeout: 60_000 })
	await expect(rows(page).filter({ hasText: 'Gemeenteraad' })).toContainText(
		`${tag} gemeente`,
	)
})

// @e2e governance-body-crud::user-filters-by-body-type
test('the Committees lens keeps only the advisory bodies', async ({ page }) => {
	await openBodies(page)
	await expect(rows(page)).toHaveCount(2, { timeout: 60_000 })

	await page
		.getByRole('button', { name: /^Committees\b/ })
		.first()
		.click()
	await expect(rows(page)).toHaveCount(1, { timeout: 60_000 })
	await expect(rows(page).first()).toContainText('Commissie Ruimte')
	await expect(page.getByText(`${tag} Gemeenteraad`)).toHaveCount(0)
})

// @e2e governance-body-crud::user-opens-create-dialog
// @e2e governance-body-crud::validation-prevents-save-without-required-fields
// @e2e governance-body-crud::governance-body-is-saved-successfully
test('the create dialog refuses a save until the required fields are filled', async ({
	page,
}) => {
	await openBodies(page)
	await page
		.getByRole('button', { name: /^Add\b/ })
		.first()
		.click()
	const dialog = page.getByRole('dialog', { name: /Create/ })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	for (const field of ['Name', 'Domain', 'Voting default', 'Quorum rule']) {
		await expect(dialog.getByLabel(field, { exact: true })).toBeVisible()
	}

	const create = dialog.getByRole('button', { name: 'Create' })
	await expect(create).toBeDisabled()

	const name = `${tag} Nieuwe raad`
	await dialog.getByLabel('Name', { exact: true }).fill(name)
	// Name alone is not enough: the type and the domain are still empty.
	await expect(create).toBeDisabled()

	await dialog.getByLabel('Domain', { exact: true }).fill(`${tag} nieuw`)
	const type = dialog.getByLabel('Body type', { exact: true })
	await type.click()
	await page.getByRole('option').first().click()
	await expect(create).toBeEnabled()
	await create.click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })

	await openBodies(page)
	await expect(rows(page).filter({ hasText: 'Nieuwe raad' })).toHaveCount(1, {
		timeout: 60_000,
	})

	// Persisted: the register has it. Its id goes into the ledger for teardown.
	const found = await page.request.get(
		`${OR}/governance-body?_search=${encodeURIComponent(name)}&_limit=5`,
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	expect(found.status()).toBe(200)
	const match = (
		(await found.json()).results as Array<Record<string, any>>
	).filter((row) => row.name === name)
	expect(match).toHaveLength(1)
	ledger.created['governance-body'] = [
		...(ledger.created['governance-body'] ?? []),
		idOf(match[0]),
	]
})
