/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The decisions list in a browser (p2-minutes-and-decisions-core-t3
 * REQ-DDS-001 to REQ-DDS-003): the search box finds a decision by a word in
 * its text and by a phrase only its legal basis carries, the Deciding body
 * filter keeps one body's decisions, and the header Download saves a CSV that
 * follows the list's filters.
 *
 * Every decision here carries this run's tag in its title and the list is
 * narrowed by that tag, so the ci-seed decisions and other specs' leftovers
 * cannot make an assertion pass. Everything seeded is deleted in afterAll.
 *
 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { readFileSync } from 'node:fs'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
// Words only this run's decisions carry, so the search cannot hit another one.
const word = ledger.runId.replace(/[^a-z0-9]/gi, '')
const dyke = `dijkversterking${word}`
const zoning = `ruimtelijke ordening ${word}`

const APP_BASE = '/apps/decidiq'
const NAMES = ['Vecht adopted raad', 'Plan adopted raad', 'Haven rejected college']

const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)
let raadName = ''

test.describe.configure({ mode: 'serial' })
test.setTimeout(240_000)

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	raadName = `${tag} Gemeenteraad`
	const raad = await createObject(page, ledger, 'governance-body', {
		name: raadName,
		bodyType: 'legislative',
		domain: 'municipality',
	})
	const college = await createObject(page, ledger, 'governance-body', {
		name: `${tag} College`,
		bodyType: 'executive-board',
		domain: 'municipality',
	})
	await createObject(page, ledger, 'decision', {
		title: `${tag} Vecht adopted raad`,
		text: `De raad stemt in met de ${dyke} langs de Vecht.`,
		outcome: 'adopted',
		decisionDate: '2098-02-10',
		decidingBody: idOf(raad),
	})
	await createObject(page, ledger, 'decision', {
		title: `${tag} Plan adopted raad`,
		text: 'Vaststelling van het bestemmingsplan Centrum.',
		legalBasis: `Wet ${zoning} artikel 3.1`,
		outcome: 'adopted',
		decisionDate: '2098-02-11',
		decidingBody: idOf(raad),
	})
	await createObject(page, ledger, 'decision', {
		title: `${tag} Haven rejected college`,
		text: 'Uitbreiding van de jachthaven.',
		outcome: 'rejected',
		decisionDate: '2098-02-12',
		decidingBody: idOf(college),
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
async function tick(page: Page, facet: string, value: string): Promise<Locator> {
	await page.getByRole('button', { name: 'Filter' }).click()
	await expect(page.getByTestId('cn-index-sidebar-filters-head')).toBeVisible({
		timeout: 30_000,
	})
	const row = page
		.getByTestId(`cn-index-sidebar-checklist-${facet}`)
		.getByTestId('cn-index-sidebar-checklist-row')
		.filter({ hasText: value })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	// The facet list re-renders while the counts arrive; tick until it holds.
	await expect(async () => {
		const box = row.getByRole('checkbox')
		if (!(await box.isChecked())) await box.click({ force: true })
		await expect(box).toBeChecked({ timeout: 2_000 })
	}).toPass({ timeout: 30_000 })
	return row
}

// @e2e p2-minutes-and-decisions-core-t3::full-text-search-returns-relevant-decisions
test('a word from the decision text finds that decision', async ({ page }) => {
	await openDecisions(page)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual([...NAMES].sort())

	await page.getByPlaceholder('Search in this list').fill(dyke)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Vecht adopted raad'])
})

// @e2e p2-minutes-and-decisions-core-t3::search-across-multiple-decision-fields
test('a phrase only the legal basis carries finds that decision', async ({
	page,
}) => {
	await openDecisions(page, zoning)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Plan adopted raad'])
})

// @e2e p2-minutes-and-decisions-core-t3::filter-by-governance-body
test("the Deciding body filter keeps one body's decisions", async ({ page }) => {
	await openDecisions(page)
	await expect(rows(page)).toHaveCount(3, { timeout: 60_000 })
	await tick(page, 'decidingBody', raadName)
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Plan adopted raad', 'Vecht adopted raad'])
})

// @e2e p2-minutes-and-decisions-core-t3::export-filtered-decisions-to-csv
test('Download saves a CSV of the filtered list only', async ({ page }) => {
	await openDecisions(page)
	await expect(rows(page)).toHaveCount(3, { timeout: 60_000 })
	await tick(page, 'outcome', 'adopted')
	await expect
		.poll(() => shown(page), { timeout: 60_000 })
		.toEqual(['Plan adopted raad', 'Vecht adopted raad'])
	await page.keyboard.press('Escape')

	const download = page.waitForEvent('download', { timeout: 60_000 })
	await page.getByTestId('cn-index-header-button-export').click()
	const file = await download
	expect(file.suggestedFilename()).toMatch(/\.csv$/)
	const csv = readFileSync((await file.path()) as string, 'utf8')
	const lines = csv.split(/\r?\n/).filter((line) => line.includes(tag))
	expect(lines, csv.slice(0, 600)).toHaveLength(2)
	expect(lines.some((line) => line.includes('Vecht adopted raad'))).toBe(true)
	expect(lines.some((line) => line.includes('Plan adopted raad'))).toBe(true)
	expect(csv).not.toContain(`${tag} Haven rejected college`)
	// The header row names the columns.
	expect(csv.split(/\r?\n/)[0].toLowerCase()).toContain('title')
})
