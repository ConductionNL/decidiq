/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The agenda items list and an agenda item's life in a browser: the columns,
 * the default order, the item type filter, the create dialog (and what it
 * refuses), opening a row, the detail page with its meeting and sidebar,
 * editing, and deleting from the row actions.
 *
 * Every item here is seeded with this run's tag in its title, and the list
 * is narrowed by that tag, so the ci-seed items and other specs' leftovers
 * cannot make an assertion pass. Everything seeded is deleted in afterAll.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { OR } from './support/api-actors.ts'
import { pickFirstOptionByKeyboard } from './support/quick-filter.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

const APP_BASE = '/apps/decidiq'

test.describe.configure({ mode: 'serial' })
test.setTimeout(180_000)

let meeting: Record<string, any>

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	meeting = await createObject(page, ledger, 'meeting', {
		lifecycle: 'scheduled',
		meetingMode: 'in-person',
		meetingType: 'regular',
		scheduledDate: '2098-04-10T19:00:00Z',
		title: `${tag} Raadsvergadering`,
	})
	// Created out of order, so the list's order cannot come from creation.
	await seedItem(page, 'Besluit begroting', 'decision', 2, {
		estimatedDuration: 30,
	})
	await seedItem(page, 'Rondvraag', 'discussion', 3)
	await seedItem(page, 'Opening', 'informational', 1)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Seed an agenda item of this run's meeting, its title carrying the run tag.
 *
 * @param page The page (its request context carries the admin session).
 * @param name The title after the tag.
 * @param itemType informational, discussion or decision.
 * @param orderNumber The item's place on the agenda.
 * @param extra Other fields.
 */
async function seedItem(
	page: Page,
	name: string,
	itemType: string,
	orderNumber: number,
	extra: Record<string, unknown> = {},
) {
	return createObject(page, ledger, 'agenda-item', {
		itemType,
		meeting: idOf(meeting),
		orderNumber,
		title: `${tag} ${name}`,
		...extra,
	})
}

/**
 * Open the agenda items list, narrowed to this run's items.
 *
 * @param page The page.
 * @param search What to search for; this run's tag by default.
 */
async function openList(page: Page, search: string = tag): Promise<void> {
	await page.goto(`${APP_BASE}/agenda-items`, { waitUntil: 'domcontentloaded' })
	const box = page.getByPlaceholder('Search in this list')
	await expect(box).toBeVisible({ timeout: 60_000 })
	await box.fill(search)
}

/**
 * The table rows.
 *
 * @param page The page.
 */
function rows(page: Page): Locator {
	return page.locator('tbody tr')
}

/**
 * The titles in the list, in the order shown, without the run tag.
 *
 * @param page The page.
 */
async function titles(page: Page): Promise<string[]> {
	return (await rows(page).allTextContents()).map((text) => {
		const m = text.match(
			new RegExp(`${tag} ([A-Za-z ]+?)(informational|discussion|decision)`),
		)
		return m ? m[1].trim() : text
	})
}

// @e2e agenda-item-crud::user-views-agenda-item-list
// @e2e agenda-item-crud::agenda-items-sorted-by-order-number-by-default
test('the list shows the agenda columns, in agenda order', async ({ page }) => {
	await openList(page)
	await expect(rows(page)).toHaveCount(3, { timeout: 60_000 })

	const headers = (await page.locator('thead th').allTextContents()).map((h) =>
		h.trim(),
	)
	for (const name of [
		'Order',
		'Title',
		'Item type',
		'Estimated duration',
		'Recurring',
	]) {
		expect(headers.some((h) => h.replace(/\s+/g, ' ').startsWith(name))).toBe(
			true,
		)
	}
	// Seeded 2, 3, 1; shown 1, 2, 3 without touching a header.
	await expect
		.poll(() => titles(page), { timeout: 30_000 })
		.toEqual(['Opening', 'Besluit begroting', 'Rondvraag'])
	await expect(page.getByRole('columnheader', { name: /^Order/ })).toHaveAttribute(
		'aria-sort',
		'ascending',
	)
	// The values land in their columns.
	const decision = rows(page).filter({ hasText: 'Besluit begroting' })
	await expect(decision).toContainText('decision')
	await expect(decision).toContainText('30')
})

// @e2e agenda-item-crud::user-filters-by-item-type
test('the item type filter keeps only that type', async ({ page }) => {
	await openList(page)
	await expect(rows(page)).toHaveCount(3, { timeout: 60_000 })

	await page.getByRole('button', { name: 'Filter' }).click()
	const facet = page.getByTestId('cn-index-sidebar-checklist-itemType')
	await expect(facet).toBeVisible({ timeout: 30_000 })
	for (const type of ['informational', 'discussion', 'decision']) {
		await expect(facet.getByText(type, { exact: false }).first()).toBeVisible()
	}
	await facet.getByRole('checkbox', { name: /^decision/ }).check({ force: true })

	await expect(rows(page)).toHaveCount(1, { timeout: 60_000 })
	await expect(rows(page).first()).toContainText('Besluit begroting')
	await expect(page.getByText(`${tag} Opening`)).toHaveCount(0)
	await expect(page.getByText(`${tag} Rondvraag`)).toHaveCount(0)
})

// @e2e agenda-item-crud::user-opens-create-dialog
// @e2e agenda-item-crud::validation-prevents-save-without-required-fields
// @e2e agenda-item-crud::agenda-item-is-saved-successfully
test('the create dialog names what is missing and creates nothing until it is filled', async ({
	page,
}) => {
	await openList(page)
	await page.getByRole('button', { name: /^Add Agenda ?Item/i }).click()
	const dialog = page.getByRole('dialog', { name: /Create Agenda ?Item/i })
	await expect(dialog).toBeVisible({ timeout: 30_000 })

	for (const label of [
		'Title',
		'Item type',
		'Order',
		'Estimated duration',
		'Actual duration',
		'Description',
		'Recurring',
	]) {
		// Optional fields carry their own marker after the label.
		await expect(
			dialog.getByText(new RegExp(`^${label}( \\(optional\\))?$`)).first(),
		).toBeVisible()
	}

	const create = dialog.getByRole('button', { name: 'Create' })
	await expect(create).toBeDisabled()
	await expect(
		dialog.getByText(/Fill in: .*Item type.*Order.*Title/),
	).toBeVisible()

	await pickFirstOptionByKeyboard(
		page,
		dialog.getByLabel('Item type', { exact: true }),
	)
	await dialog.getByLabel('Order', { exact: true }).fill('4')
	// Title still empty: still refused, and the hint now names only the title.
	await expect(create).toBeDisabled()
	await expect(dialog.getByText(/Fill in: Title$/)).toBeVisible()

	const title = `${tag} Nieuw via dialoog`
	await dialog.getByLabel('Title', { exact: true }).fill(title)
	await expect(create).toBeEnabled()
	await create.click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })

	await openList(page)
	await expect(rows(page).filter({ hasText: 'Nieuw via dialoog' })).toHaveCount(
		1,
		{
			timeout: 60_000,
		},
	)

	// Persisted: the register has it. Its id goes into the ledger for teardown.
	const found = await page.request.get(
		`${OR}/agenda-item?_search=${encodeURIComponent(title)}&_limit=5`,
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	expect(found.status()).toBe(200)
	const match = (
		(await found.json()).results as Array<Record<string, any>>
	).filter((row) => row.title === title)
	expect(match).toHaveLength(1)
	expect(match[0].orderNumber).toBe(4)
	ledger.created['agenda-item'] = [
		...(ledger.created['agenda-item'] ?? []),
		idOf(match[0]),
	]
})

// @e2e agenda-item-crud::user-opens-an-agenda-item-detail-page
// @e2e agenda-item-crud::linked-meeting-shown-in-detail
// @e2e agenda-item-crud::cnobjectsidebar-is-available
test('a row opens the item, with its meeting and its history', async ({ page }) => {
	await openList(page, `${tag} Besluit`)
	await expect(rows(page)).toHaveCount(1, { timeout: 60_000 })
	await rows(page).first().getByTestId('cn-row-link').first().click()
	await expect(page).toHaveURL(/\/agenda-items\/[0-9a-f-]{36}(\?|$)/, {
		timeout: 30_000,
	})
	await expect(
		page.getByRole('heading', { name: `${tag} Besluit begroting` }),
	).toBeVisible({
		timeout: 60_000,
	})

	// The item's own fields, and the meeting it belongs to by its title.
	const card = page.getByRole('region', { name: 'Agenda item' })
	await expect(
		card.getByRole('button', { name: /^decision Edit Item type/ }),
	).toBeVisible({
		timeout: 30_000,
	})
	await expect(
		card.getByRole('button', { name: `${tag} Raadsvergadering Edit Meeting` }),
	).toBeVisible()

	// The sidebar carries the item's history: its creation is in it.
	await page.getByRole('button', { name: 'More' }).first().click()
	await page.getByRole('menuitem', { name: 'Open sidebar' }).click()
	const sidebar = page.locator('aside').filter({ hasText: 'History' }).last()
	await expect(sidebar).toBeVisible({ timeout: 30_000 })
	await expect(sidebar.getByText('create').first()).toBeVisible({
		timeout: 30_000,
	})
})

// @e2e agenda-item-crud::user-edits-an-agenda-item
// @e2e agenda-item-crud::changes-are-persisted
test('editing an item saves the new title and the page shows it', async ({
	page,
}) => {
	const item = await seedItem(page, 'Te bewerken', 'discussion', 5)
	await page.goto(`${APP_BASE}/agenda-items/${idOf(item)}`)
	await expect(
		page.getByRole('heading', { name: `${tag} Te bewerken` }),
	).toBeVisible({
		timeout: 60_000,
	})
	await page.getByRole('button', { name: 'Edit' }).first().click()
	const dialog = page.getByRole('dialog').last()
	const title = dialog.getByLabel('Title', { exact: true })
	await expect(title).toHaveValue(`${tag} Te bewerken`, { timeout: 30_000 })
	await expect(dialog.getByLabel('Order', { exact: true })).toHaveValue('5')

	await title.fill(`${tag} Bewerkt`)
	await dialog.getByRole('button', { name: /^Save/ }).click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
	await expect(page.getByRole('heading', { name: `${tag} Bewerkt` })).toBeVisible({
		timeout: 60_000,
	})
	// Persisted, not only drawn: a fresh load reads it back.
	await page.reload()
	await expect(page.getByRole('heading', { name: `${tag} Bewerkt` })).toBeVisible({
		timeout: 60_000,
	})
})

// @e2e agenda-item-crud::delete-is-cancelled
// @e2e agenda-item-crud::user-deletes-an-agenda-item
test('a cancelled delete keeps the item, a confirmed one removes it', async ({
	page,
}) => {
	const item = await seedItem(page, 'Te verwijderen', 'informational', 6)
	const name = `${tag} Te verwijderen`
	await openList(page, name)
	const row = rows(page).filter({ hasText: 'Te verwijderen' })
	await expect(row).toHaveCount(1, { timeout: 60_000 })

	const openDelete = async () => {
		await page.getByRole('button', { name: `Actions for ${name}` }).click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		return dialog
	}

	let dialog = await openDelete()
	await dialog.getByRole('button', { name: 'Cancel' }).click()
	await expect(dialog).toBeHidden()
	await page.reload()
	await page.getByPlaceholder('Search in this list').fill(name)
	await expect(row).toHaveCount(1, { timeout: 60_000 })
	const kept = await page.request.get(`${OR}/agenda-item/${idOf(item)}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(kept.status()).toBe(200)

	dialog = await openDelete()
	await dialog.getByRole('button', { name: /^Delete/ }).click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
	await expect(row).toHaveCount(0, { timeout: 60_000 })
	const gone = await page.request.get(`${OR}/agenda-item/${idOf(item)}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(gone.status()).toBe(404)
})
