/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The decisions archive in a browser (p2-minutes-and-decisions REQ-DA-001 and
 * REQ-DA-002): the list's search box finds a decision by a word from its
 * title and by a word only its legal basis carries, and the Filter panel's
 * Outcome and Publication facets keep only the matching decisions.
 *
 * Every decision here carries this run's tag in its title and the list is
 * narrowed by that tag, so the ci-seed decisions and other specs' leftovers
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
// A word only one decision's legal basis carries, never a title.
const basisWord = `Wegenwet${ledger.runId.replace(/[^a-z0-9]/gi, '')}`

const APP_BASE = '/apps/decidiq'
const NAMES = [
	'Kade adopted public',
	'Brug adopted internal',
	'Plein rejected internal',
]

test.describe.configure({ mode: 'serial' })
test.setTimeout(240_000)

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	await createObject(page, ledger, 'decision', {
		title: `${tag} Kade adopted public`,
		text: 'Herstel van de kademuur langs de Oude Delft.',
		outcome: 'adopted',
		isPublished: 'public',
		decisionDate: '2098-03-12',
	})
	await createObject(page, ledger, 'decision', {
		title: `${tag} Brug adopted internal`,
		text: 'Vervanging van de ophaalbrug.',
		legalBasis: `${basisWord} artikel 4`,
		outcome: 'adopted',
		isPublished: 'internal',
		decisionDate: '2098-03-13',
	})
	await createObject(page, ledger, 'decision', {
		title: `${tag} Plein rejected internal`,
		text: 'Herinrichting van het marktplein.',
		outcome: 'rejected',
		isPublished: 'internal',
		decisionDate: '2098-03-14',
	})
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Open the decisions list and search it.
 *
 * @param page The page.
 * @param search What to type in the list's search box.
 */
async function openDecisions(page: Page, search: string = tag): Promise<void> {
	await page.goto(`${APP_BASE}/decisions`, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByRole('heading', { name: 'Decisions' }).first(),
	).toBeVisible({
		timeout: 60_000,
	})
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
 * The seeded decisions shown, by the name after the tag, sorted.
 *
 * @param page The page.
 */
async function shown(page: Page): Promise<string[]> {
	return (await rows(page).allTextContents())
		.map(
			(text) =>
				NAMES.find((name) => text.includes(`${tag} ${name}`)) ?? text.trim(),
		)
		.sort()
}

/**
 * Open the filter panel and tick one value of one facet.
 *
 * @param page The page.
 * @param facet The property the facet filters on.
 * @param value The facet row's text.
 */
async function tick(page: Page, facet: string, value: string): Promise<void> {
	await page.getByRole('button', { name: 'Filter' }).click()
	await expect(page.getByTestId('cn-index-sidebar-filters-head')).toBeVisible({
		timeout: 30_000,
	})
	const row = page
		.getByTestId(`cn-index-sidebar-checklist-${facet}`)
		.getByTestId('cn-index-sidebar-checklist-row')
		.filter({ hasText: new RegExp(`^\\s*${value}(?![a-z-])`, 'i') })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByRole('checkbox').check({ force: true })
}

// @e2e p2-minutes-and-decisions::full-text-search
test('the search box finds decisions by title and by legal basis', async ({
	page,
}) => {
	await openDecisions(page)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual([...NAMES].sort())

	// A title word keeps only that decision.
	await page.getByPlaceholder('Search in this list').fill(`${tag} Plein`)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Plein rejected internal'])

	// A word only the legal basis carries still finds its decision.
	await page.getByPlaceholder('Search in this list').fill(basisWord)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Brug adopted internal'])
})

// @e2e p2-minutes-and-decisions::filter-by-outcome
test('the outcome filter keeps only adopted decisions', async ({ page }) => {
	await openDecisions(page)
	await expect(rows(page)).toHaveCount(3, { timeout: 60_000 })
	await tick(page, 'outcome', 'adopted')
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Brug adopted internal', 'Kade adopted public'])
})

// @e2e p2-minutes-and-decisions::filter-by-publication-status
test('the publication filter keeps only published decisions', async ({ page }) => {
	await openDecisions(page)
	await expect(rows(page)).toHaveCount(3, { timeout: 60_000 })
	await tick(page, 'isPublished', 'public')
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Kade adopted public'])
})
