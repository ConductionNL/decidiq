/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The meetings list's columns, order, filters and pages in a browser: the
 * board's columns newest first, the governance body filter, paging through
 * 45 meetings, and the add button.
 *
 * Every meeting here carries this run's tag in its title and the list is
 * narrowed by that tag, so the ci-seed meetings and other specs' leftovers
 * cannot make an assertion pass. Everything seeded is deleted in afterAll.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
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
test.setTimeout(240_000)

let raad: Record<string, any>
let waterschap: Record<string, any>

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	raad = await createObject(page, ledger, 'governance-body', {
		bodyType: 'legislative',
		name: `${tag} Gemeenteraad Delft`,
	})
	waterschap = await createObject(page, ledger, 'governance-body', {
		bodyType: 'legislative',
		name: `${tag} Waterschap Delfland`,
	})
	// Three for the council in April, May and June; two for the water board.
	await seedMeeting(page, 'Raad april', '2098-04-14T19:00:00Z', 'scheduled', raad)
	await seedMeeting(page, 'Raad mei', '2098-05-12T19:00:00Z', 'draft', raad)
	await seedMeeting(page, 'Raad juni', '2098-06-09T19:00:00Z', 'closed', raad)
	await seedMeeting(
		page,
		'Waterschap april',
		'2098-04-21T19:00:00Z',
		'draft',
		waterschap,
	)
	await seedMeeting(
		page,
		'Waterschap juni',
		'2098-06-16T19:00:00Z',
		'scheduled',
		waterschap,
	)
	await page.close()
})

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
 * @param lifecycle The meeting's state.
 * @param body The governance body, if any.
 */
async function seedMeeting(
	page: Page,
	name: string,
	date: string,
	lifecycle = 'scheduled',
	body?: Record<string, any>,
) {
	return createObject(page, ledger, 'meeting', {
		lifecycle,
		meetingMode: 'in-person',
		meetingType: 'regular',
		scheduledDate: date,
		title: `${tag} ${name}`,
		...(body ? { governanceBody: idOf(body) } : {}),
	})
}

/**
 * Open the meetings list on its All lens, narrowed to this run's meetings.
 *
 * @param page The page.
 * @param search What to search for.
 */
async function openMeetings(page: Page, search: string = tag): Promise<void> {
	await page.goto(`${APP_BASE}/meetings`, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByRole('heading', { name: 'Meetings' }).first(),
	).toBeVisible({
		timeout: 60_000,
	})
	await page
		.getByRole('button', { name: /^All\b/ })
		.first()
		.click()
	await page.getByPlaceholder('Search in this list').fill(search)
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
 * The seeded meetings shown, by the name after the tag, in the order shown.
 *
 * @param page The page.
 */
async function shown(page: Page): Promise<string[]> {
	const names = [
		'Raad april',
		'Raad mei',
		'Raad juni',
		'Waterschap april',
		'Waterschap juni',
	]
	return (await rows(page).allTextContents()).map(
		(text) => names.find((name) => text.includes(`${tag} ${name}`)) ?? text,
	)
}

/**
 * Open the filter panel.
 *
 * @param page The page.
 */
async function openFilters(page: Page): Promise<void> {
	await page.getByRole('button', { name: 'Filter' }).click()
	await expect(page.getByTestId('cn-index-sidebar-filters-head')).toBeVisible({
		timeout: 30_000,
	})
}

// @e2e meeting-list-view::req-mlv-001-s1-table-view-displays-meeting-columns
test('the table shows the board columns, newest meeting first', async ({ page }) => {
	await openMeetings(page)
	await expect(rows(page)).toHaveCount(5, { timeout: 60_000 })

	const headers = (await page.locator('thead th').allTextContents()).map((h) =>
		h.replace(/\s+/g, ' ').trim(),
	)
	for (const name of [
		'Date and time',
		'Body',
		'Location',
		'Agenda items',
		'Status',
		'Chair',
	]) {
		expect(
			headers.some((h) => h.startsWith(name)),
			`column ${name}`,
		).toBe(true)
	}
	await expect(
		page.getByRole('columnheader', { name: /Date and time/ }),
	).toHaveAttribute('aria-sort', 'descending')
	await expect
		.poll(() => shown(page), { timeout: 30_000 })
		.toEqual([
			'Waterschap juni',
			'Raad juni',
			'Raad mei',
			'Waterschap april',
			'Raad april',
		])
	// The body column names the body, with the meeting's title under it, and
	// the status reads as a badge.
	const row = rows(page).filter({ hasText: `${tag} Raad mei` })
	await expect(row).toContainText(`${tag} Gemeenteraad Delft`)
	await expect(row.getByText('draft', { exact: true })).toBeVisible()
})

// @e2e meeting-list-view::req-mlv-002-s1-filter-by-body
test("choosing a body keeps only that body's meetings", async ({ page }) => {
	await openMeetings(page)
	await expect(rows(page)).toHaveCount(5, { timeout: 60_000 })
	await openFilters(page)

	// The body facet names each body (not its uuid) with its meeting count.
	const body = page.getByTestId('cn-index-sidebar-checklist-governanceBody')
	const council = body.getByTestId('cn-index-sidebar-checklist-row').filter({
		hasText: `${tag} Gemeenteraad Delft`,
	})
	await expect(council).toContainText('3', { timeout: 30_000 })
	await council.getByRole('checkbox').check({ force: true })

	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Raad juni', 'Raad mei', 'Raad april'])
})

// @e2e meeting-list-view::req-mlv-006-s1-paginated-results
// @e2e meeting-crud::meeting-list-is-paginated
test('45 meetings come in pages of 20, 20 and 5', async ({ page }) => {
	const pageTag = `${tag} P`
	for (let i = 1; i <= 45; i++) {
		const day = String(1 + (i % 28)).padStart(2, '0')
		const month = String(1 + Math.floor(i / 28)).padStart(2, '0')
		await createObject(page, ledger, 'meeting', {
			lifecycle: 'scheduled',
			meetingMode: 'in-person',
			meetingType: 'regular',
			scheduledDate: `2097-${month}-${day}T19:00:00Z`,
			title: `${pageTag}${String(i).padStart(2, '0')}`,
		})
	}

	await openMeetings(page, pageTag)
	await expect(rows(page)).toHaveCount(20, { timeout: 60_000 })
	const pager = page
		.locator('.cn-pagination, nav')
		.filter({ hasText: 'Next' })
		.last()
	await expect(pager.getByRole('button', { name: '3', exact: true })).toBeVisible()
	await expect(pager.getByRole('button', { name: '4', exact: true })).toHaveCount(
		0,
	)

	const seen = new Set(await rows(page).allTextContents())
	await pager.getByRole('button', { name: '2', exact: true }).click()
	await expect
		.poll(
			async () =>
				(await rows(page).allTextContents()).some((t) => seen.has(t)),
			{
				timeout: 60_000,
			},
		)
		.toBe(false)
	await expect(rows(page)).toHaveCount(20)
	await pager.getByRole('button', { name: '3', exact: true }).click()
	await expect(rows(page)).toHaveCount(5, { timeout: 60_000 })
})

// @e2e meeting-list-view::req-mlv-007-s1-navigate-to-new-meeting-form
test('the add button opens the new meeting form', async ({ page }) => {
	await openMeetings(page)
	await page.getByRole('button', { name: 'Add Meeting' }).click()
	const dialog = page.getByRole('dialog', { name: /Create Meeting/ })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await expect(dialog.getByLabel('Title', { exact: true })).toHaveValue('')
	await expect(dialog.getByLabel('Start date', { exact: true })).toBeVisible()
})

// @e2e meeting-list-view::req-mlv-004-s1-multi-status-filter
test('choosing draft and scheduled keeps only those meetings, not the closed one', async ({
	page,
}) => {
	await openMeetings(page)
	await expect(rows(page)).toHaveCount(5, { timeout: 60_000 })
	await openFilters(page)

	// Seeded: draft (Raad mei, Waterschap april), scheduled (Raad april,
	// Waterschap juni), closed (Raad juni).
	const status = page.getByTestId('cn-index-sidebar-checklist-lifecycle')
	for (const value of ['draft', 'scheduled']) {
		await status
			.getByTestId('cn-index-sidebar-checklist-row')
			.filter({ hasText: new RegExp(`^\\s*${value}\\b`, 'i') })
			.getByRole('checkbox')
			.check({ force: true })
	}

	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Waterschap juni', 'Raad mei', 'Waterschap april', 'Raad april'])
})

// @e2e meeting-list-view::req-mlv-005-s1-title-search
test('typing part of a title keeps only the meetings whose title has it', async ({
	page,
}) => {
	await openMeetings(page, `${tag} Waterschap`)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Waterschap juni', 'Waterschap april'])

	// A different word narrows to the other three, so the search is what
	// decides the rows, not the seed.
	await page.getByPlaceholder('Search in this list').fill(`${tag} Raad`)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Raad juni', 'Raad mei', 'Raad april'])
})

// @e2e meeting-list-view::req-mlv-008-s1-navigate-to-meeting-detail
test('clicking a meeting row opens that meeting', async ({ page }) => {
	await openMeetings(page, `${tag} Raad mei`)
	await expect(rows(page)).toHaveCount(1, { timeout: 60_000 })
	await rows(page).first().click()

	await expect(page).toHaveURL(/\/apps\/decidiq\/meetings\/[^/?#]+/, {
		timeout: 30_000,
	})
	await expect(
		page.getByRole('heading', { name: `${tag} Raad mei` }).first(),
	).toBeVisible({ timeout: 60_000 })
})
