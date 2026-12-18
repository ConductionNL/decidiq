/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The meetings list and a meeting's life in a browser: search, sort, the
 * create dialog (and what it refuses), opening a row, editing
 * and deleting from the detail page.
 *
 * Every meeting here is seeded with this run's tag in its title, and the list
 * is narrowed by that tag, so the ci-seed meetings and other specs' leftovers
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

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Seed a meeting with this run's tag.
 *
 * @param page The page (its request context carries the admin session).
 * @param name The title after the tag.
 * @param date The start date.
 */
async function seedMeeting(page: Page, name: string, date: string) {
	return createObject(page, ledger, 'meeting', {
		lifecycle: 'scheduled',
		meetingMode: 'in-person',
		meetingType: 'regular',
		scheduledDate: date,
		title: `${tag} ${name}`,
	})
}

/**
 * Open the meetings list on its All view, narrowed to this run's meetings.
 *
 * @param page The page.
 */
async function openMeetings(page: Page): Promise<void> {
	await page.goto(`${APP_BASE}/meetings`, { waitUntil: 'domcontentloaded' })
	await expect(
		page
			.getByRole('heading', { name: 'Meetings', level: 1 })
			.or(page.getByRole('heading', { name: 'Meetings' }))
			.first(),
	).toBeVisible({ timeout: 60_000 })
	await page
		.getByRole('button', { name: /^All\b/ })
		.first()
		.click()
	await page.getByPlaceholder('Search in this list').fill(tag)
}

/**
 * The table rows, as the texts they show.
 *
 * @param page The page.
 */
function rows(page: Page): Locator {
	return page.locator('tbody tr')
}

// @e2e meeting-crud::user-searches-meetings
// @e2e meeting-list-view::req-mlv-005-s1-title-search
test('search narrows the list to the matching meeting', async ({ page }) => {
	await seedMeeting(page, 'Gemeenteraad zoek', '2098-04-10T19:00:00Z')
	await seedMeeting(page, 'ALV De Meeuwen', '2098-04-11T19:00:00Z')

	await openMeetings(page)
	await expect(rows(page)).toHaveCount(2, { timeout: 60_000 })

	await page.getByPlaceholder('Search in this list').fill(`${tag} Gemeenteraad`)
	await expect(rows(page)).toHaveCount(1, { timeout: 60_000 })
	await expect(rows(page).first()).toContainText('Gemeenteraad zoek')
	await expect(page.getByText(`${tag} ALV De Meeuwen`)).toHaveCount(0)
})

// @e2e meeting-crud::user-sorts-meetings-by-scheduled-date
test('the date column sorts both ways', async ({ page }) => {
	await openMeetings(page)
	await expect(rows(page)).toHaveCount(2, { timeout: 60_000 })

	const order = async (): Promise<string[]> =>
		(await rows(page).allTextContents()).map((text) =>
			text.includes('Gemeenteraad zoek') ? 'raad' : 'alv',
		)
	const header = page.getByRole('columnheader', { name: /Date and time/ })
	// Click until the header reports ascending, then read the order the
	// dates give: the council meeting (10 April) before the ALV (11 April).
	for (
		let i = 0;
		i < 3 && (await header.getAttribute('aria-sort')) !== 'ascending';
		i++
	) {
		await header.click()
	}
	await expect(header).toHaveAttribute('aria-sort', 'ascending')
	await expect.poll(order, { timeout: 30_000 }).toEqual(['raad', 'alv'])
	await header.click()
	await expect(header).toHaveAttribute('aria-sort', 'descending')
	await expect.poll(order, { timeout: 30_000 }).toEqual(['alv', 'raad'])
})

// @e2e meeting-crud::user-opens-create-dialog
// @e2e meeting-crud::validation-prevents-save-without-required-fields
// @e2e meeting-crud::meeting-is-saved-successfully
test('the create dialog names what is missing and creates nothing until it is filled', async ({
	page,
}) => {
	await openMeetings(page)
	await page.getByRole('button', { name: 'Add Meeting' }).click()
	const dialog = page.getByRole('dialog', { name: /Create Meeting/ })
	await expect(dialog).toBeVisible({ timeout: 30_000 })

	const create = dialog.getByRole('button', { name: 'Create' })
	await expect(create).toBeDisabled()
	await expect(dialog.getByText(/Fill in: .*Start date.*Title/)).toBeVisible()

	await dialog.getByLabel('Start date', { exact: true }).fill('2098-05-20T19:30')
	await pickFirstOptionByKeyboard(
		page,
		dialog.getByLabel('Meeting type', { exact: true }),
	)
	await pickFirstOptionByKeyboard(
		page,
		dialog.getByLabel('Attendance mode', { exact: true }),
	)
	// Title still empty: still refused, and the hint now names only the title.
	await expect(create).toBeDisabled()
	await expect(dialog.getByText(/Fill in: Title$/)).toBeVisible()

	const title = `${tag} Nieuw via dialoog`
	await dialog.getByLabel('Title', { exact: true }).fill(title)
	await expect(create).toBeEnabled()
	await create.click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
	await openMeetings(page)
	await expect(rows(page).filter({ hasText: 'Nieuw via dialoog' })).toHaveCount(
		1,
		{
			timeout: 60_000,
		},
	)

	// Persisted: the register has it. Its id goes into the ledger for teardown.
	const found = await page.request.get(
		`${OR}/meeting?_search=${encodeURIComponent(title)}&_limit=5`,
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	expect(found.status()).toBe(200)
	const match = (
		(await found.json()).results as Array<Record<string, any>>
	).filter((row) => row.title === title)
	expect(match).toHaveLength(1)
	ledger.created.meeting = [...(ledger.created.meeting ?? []), idOf(match[0])]
})

// @e2e meeting-crud::user-opens-a-meeting-detail-page
// @e2e meeting-list-view::req-mlv-008-s1-navigate-to-meeting-detail
test('clicking a row opens that meeting', async ({ page }) => {
	const meeting = await seedMeeting(page, 'Openen', '2098-06-01T19:00:00Z')
	await openMeetings(page)
	await page.getByPlaceholder('Search in this list').fill(`${tag} Openen`)
	await expect(rows(page)).toHaveCount(1, { timeout: 60_000 })
	await rows(page).first().getByTestId('cn-row-link').first().click()
	await expect(page).toHaveURL(new RegExp(`/meetings/${idOf(meeting)}(\\?|$)`), {
		timeout: 30_000,
	})
	await expect(page.getByRole('heading', { name: `${tag} Openen` })).toBeVisible({
		timeout: 60_000,
	})
})

// @e2e meeting-crud::user-edits-a-meeting
// @e2e meeting-crud::changes-are-persisted
test('editing a meeting saves the new title and the page shows it', async ({
	page,
}) => {
	const meeting = await seedMeeting(page, 'Te bewerken', '2098-06-02T19:00:00Z')
	await page.goto(`${APP_BASE}/meetings/${idOf(meeting)}`)
	await expect(
		page.getByRole('heading', { name: `${tag} Te bewerken` }),
	).toBeVisible({
		timeout: 60_000,
	})
	await page.getByRole('button', { name: 'Edit' }).first().click()
	const dialog = page.getByRole('dialog').last()
	const title = dialog.getByLabel('Title', { exact: true })
	await expect(title).toHaveValue(`${tag} Te bewerken`, { timeout: 30_000 })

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

// @e2e meeting-crud::delete-is-cancelled
// @e2e meeting-crud::user-deletes-a-meeting
test('a cancelled delete keeps the meeting, a confirmed one removes it', async ({
	page,
}) => {
	const meeting = await seedMeeting(page, 'Te verwijderen', '2098-06-03T19:00:00Z')
	const name = `${tag} Te verwijderen`
	await openMeetings(page)
	await page.getByPlaceholder('Search in this list').fill(name)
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
	// Still there after a fresh load: the cancel deleted nothing.
	await page.reload()
	await page.getByPlaceholder('Search in this list').fill(name)
	await expect(row).toHaveCount(1, { timeout: 60_000 })
	const kept = await page.request.get(`${OR}/meeting/${idOf(meeting)}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(kept.status()).toBe(200)

	dialog = await openDelete()
	await dialog.getByRole('button', { name: /^Delete/ }).click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
	await expect(row).toHaveCount(0, { timeout: 60_000 })
	const gone = await page.request.get(`${OR}/meeting/${idOf(meeting)}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(gone.status()).toBe(404)
})
