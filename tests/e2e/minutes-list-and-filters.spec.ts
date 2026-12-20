/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The minutes list in a browser (p2-minutes-and-decisions REQ-ML-001): it
 * shows the title, status, version and approval date columns, pages 21
 * minutes into 20 and 1, offers a search box and a Status filter, and the
 * Status filter set to review keeps only the minutes under review.
 *
 * Every minutes record here carries this run's tag in its title and the list
 * is narrowed by that tag, so the ci-seed minutes and other specs' leftovers
 * cannot make an assertion pass. Everything seeded is deleted in afterAll.
 *
 * @spec openspec/specs/p2-minutes-and-decisions/spec.md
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
const APP_BASE = '/apps/decidiq'

test.describe.configure({ mode: 'serial' })
test.setTimeout(300_000)

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	await createObject(page, ledger, 'minutes', {
		title: `${tag} Notulen raad april`,
		lifecycle: 'draft',
		version: 1,
		content: '# Notulen april',
	})
	await createObject(page, ledger, 'minutes', {
		title: `${tag} Notulen raad mei`,
		lifecycle: 'review',
		version: 2,
		content: '# Notulen mei',
	})
	await createObject(page, ledger, 'minutes', {
		title: `${tag} Notulen raad juni`,
		lifecycle: 'review',
		version: 1,
		content: '# Notulen juni',
	})
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Open the minutes list, narrowed by a search.
 *
 * @param page The page.
 * @param search What to type in the list's search box.
 */
async function openMinutes(page: Page, search: string = tag): Promise<void> {
	await page.goto(`${APP_BASE}/minutes`, { waitUntil: 'domcontentloaded' })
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

// @e2e p2-minutes-and-decisions::list-loads-with-default-pagination
test('the list shows its columns, pages, a search box and a status filter', async ({
	page,
}) => {
	const pageTag = `${tag} P`
	for (let i = 1; i <= 21; i++) {
		await createObject(page, ledger, 'minutes', {
			title: `${pageTag}${String(i).padStart(2, '0')}`,
			lifecycle: 'draft',
			version: 1,
			content: '# Notulen',
		})
	}

	await openMinutes(page, pageTag)
	await expect(rows(page)).toHaveCount(20, { timeout: 60_000 })
	const headers = (await page.locator('thead th').allTextContents()).map((h) =>
		h.replace(/\s+/g, ' ').trim(),
	)
	for (const name of ['Title', 'Status', 'Version', 'Approved']) {
		expect(
			headers.some((h) => h.startsWith(name)),
			`column ${name} in ${headers.join(' | ')}`,
		).toBe(true)
	}
	// The status reads as a badge.
	await expect(
		rows(page).first().getByText('draft', { exact: true }),
	).toBeVisible()

	// Pagination: a second page holds the 21st.
	const pager = page
		.locator('.cn-pagination, nav')
		.filter({ hasText: 'Next' })
		.last()
	await expect(pager.getByRole('button', { name: '2', exact: true })).toBeVisible()
	await pager.getByRole('button', { name: '2', exact: true }).click()
	await expect(rows(page)).toHaveCount(1, { timeout: 60_000 })

	// And the filter panel offers the status filter, counting what it holds.
	await page.getByRole('button', { name: 'Filter' }).click()
	const status = page.getByTestId('cn-index-sidebar-checklist-lifecycle')
	await expect(status).toBeVisible({ timeout: 30_000 })
	const draft = status.getByTestId('cn-index-sidebar-checklist-row').filter({
		hasText: /^\s*draft(?![a-z-])/i,
	})
	await expect(draft).toContainText('21', { timeout: 30_000 })
})

// @e2e p2-minutes-and-decisions::filter-by-lifecycle
test('the status filter set to review keeps only the minutes under review', async ({
	page,
}) => {
	await openMinutes(page, `${tag} Notulen`)
	await expect(rows(page)).toHaveCount(3, { timeout: 60_000 })
	await page.getByRole('button', { name: 'Filter' }).click()
	const review = page
		.getByTestId('cn-index-sidebar-checklist-lifecycle')
		.getByTestId('cn-index-sidebar-checklist-row')
		.filter({ hasText: /^\s*review(?![a-z-])/i })
	await expect(review).toHaveCount(1, { timeout: 30_000 })
	await review.getByRole('checkbox').check({ force: true })

	await expect
		.poll(
			async () =>
				(await rows(page).allTextContents())
					.map(
						(text) =>
							['april', 'mei', 'juni'].find((m) =>
								text.includes(`${tag} Notulen raad ${m}`),
							) ?? text.trim(),
					)
					.sort(),
			{ timeout: 60_000 },
		)
		.toEqual(['juni', 'mei'])
})
