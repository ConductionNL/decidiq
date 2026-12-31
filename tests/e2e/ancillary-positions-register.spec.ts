/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the ancillary positions register (nevenfuncties) on its own
 * seed, without the municipality example set (change interests-and-integrity,
 * REQ-INT-001 and REQ-INT-002).
 *
 * Seeds a council, a council member and two positions of that member: one
 * held ex officio (qualitateQua) on a joint arrangement's board and one
 * personal, paid position. The register must mark only the first as held ex
 * officio. A member then declares a new paid position through the register's
 * own add form, and it is stored as reported (gemeld) for that member and
 * body.
 *
 * @spec openspec/specs/interests-and-integrity/spec.md#requirement-req-int-001-nevenfunctie-schema-on-openregister
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import { chooseLens } from './support/quick-filter.ts'
import {
	cleanupAll,
	createObject,
	listObjects,
	newLedger,
	objId,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const APP = `${BASE}/index.php/apps/decidiq`
const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const ids: Record<string, string> = {}
const EX_OFFICIO = `${tag} Afvalschap Gemeenschappelijke Regeling`
const PERSONAL = `${tag} Stichting Sportpark`
const DECLARED = `${tag} Stichting Welzijn Noord`
const ENDING = `${tag} Woningcorporatie Oost`

/**
 * The register row of one organisation.
 *
 * @param page         The signed-in page.
 * @param organisation The organisation the row names.
 */
function row(page: Page, organisation: string) {
	return page.locator('tbody tr').filter({ hasText: organisation })
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag} Gemeenteraad`,
		bodyType: 'legislative',
		domain: 'municipality',
	})
	ids.body = objId(body)
	const person = await createObject(page, ledger, 'person', {
		name: `${tag} Wethouder De Vries`,
	})
	ids.person = objId(person)
	for (const [key, organisation, extra] of [
		['exOfficio', EX_OFFICIO, { qualitateQua: true, remunerated: false }],
		['personal', PERSONAL, { qualitateQua: false, remunerated: true }],
		['ending', ENDING, { qualitateQua: false, remunerated: false }],
	] as const) {
		const position = await createObject(page, ledger, 'ancillary-position', {
			person: ids.person,
			governanceBody: ids.body,
			organisation,
			role: 'Board member',
			startDate: '2025-01-01',
			declaredAt: '2025-01-05',
			lifecycle: 'reported',
			...extra,
		})
		ids[key] = objId(position)
	}
	// The position that ends is public first (reported -> public), as staff publish it.
	const published = await page.request.patch(
		`${OR}/ancillary-position/${ids.ending}`,
		{ headers: await writeHeaders(page), data: { lifecycle: 'public' } },
	)
	expect(published.ok(), await published.text()).toBe(true)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	// A position made through the form is not in the ledger: find it by name.
	const made = (await listObjects(page, 'ancillary-position', 500)).filter((p) =>
		String(p.organisation ?? '').startsWith(tag),
	)
	const headers = await writeHeaders(page)
	for (const p of made) {
		await page.request.delete(`${OR}/ancillary-position/${objId(p)}`, {
			headers,
		})
	}
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e interests-and-integrity::qq-functie-flagged-as-held-ex-officio
test('the register marks a position held ex officio and leaves a personal one unmarked', async ({
	page,
}) => {
	await page.goto(`${APP}/ancillary-positions`)
	await page
		.getByPlaceholder(/Search/)
		.first()
		.fill(tag)

	const exOfficio = row(page, EX_OFFICIO)
	const personal = row(page, PERSONAL)
	await expect(exOfficio).toHaveCount(1)
	await expect(personal).toHaveCount(1)

	// The Ex officio column: a marker on the q.q. row, none on the personal one.
	const column = await page
		.locator('thead th')
		.allInnerTexts()
		.then((heads) => heads.findIndex((h) => h.trim() === 'Ex officio'))
	expect(column).toBeGreaterThanOrEqual(0)
	const exCell = exOfficio.locator('td').nth(column)
	const personalCell = personal.locator('td').nth(column)
	// A yes reads as a check mark. The personal row is paid, so a check mark in
	// the wrong column (Remunerated) would show on it, not on the q.q. row.
	await expect(exCell).toContainText('✓')
	await expect(personalCell).not.toContainText('✓')
})

/**
 * Pick an option of a form combobox by typing part of its label.
 *
 * @param page  The page.
 * @param box   The combobox.
 * @param text  Text the option contains.
 */
async function choose(page: Page, box: ReturnType<Page['getByRole']>, text: string) {
	await box.click()
	await page.keyboard.type(text)
	await page
		.getByRole('option', { name: new RegExp(text) })
		.first()
		.click()
}

// @e2e interests-and-integrity::raadslid-declares-a-paid-nevenfunctie
test('a member declares a paid position through the register form and it is stored as reported', async ({
	page,
}) => {
	test.setTimeout(90_000)
	await page.goto(`${APP}/ancillary-positions`)
	// The organisation column is the outside organisation's name: no
	// organisation mode rewords it into Bodies, Board or Teams.
	await expect(
		page.locator('thead th', { hasText: /^Organisation$/ }),
	).toHaveCount(1)

	await page.getByRole('button', { name: 'Add Ancillary position' }).click()
	const dialog = page.getByRole('dialog', { name: 'Create Ancillary position' })
	const create = dialog.getByRole('button', { name: 'Create' })
	// Organisation, function, remunerated and person are required: no create yet.
	await expect(create).toBeDisabled()

	await dialog.getByRole('textbox', { name: 'Organisation' }).fill(DECLARED)
	await dialog.getByRole('textbox', { name: 'Function' }).fill('bestuurslid')
	// The switch's own label span takes the click, as a person's click lands.
	await dialog
		.locator('.checkbox-radio-switch', { hasText: /^\s*Remunerated/ })
		.locator('.checkbox-content')
		.first()
		.click()
	await expect(dialog.getByRole('switch', { name: 'Remunerated' })).toBeChecked()
	await dialog
		.getByRole('textbox', { name: 'Hours indication (optional)' })
		.fill('4 uur/week')
	await dialog.getByRole('textbox', { name: 'Start date' }).fill('2026-11-01')
	await dialog.getByRole('textbox', { name: 'Declared at' }).fill('2026-11-02')
	await choose(
		page,
		dialog.getByRole('combobox', { name: 'Person' }),
		`${tag} Wethouder`,
	)
	await choose(
		page,
		dialog.getByRole('combobox', { name: 'Governance body' }),
		`${tag} Gemeenteraad`,
	)
	await choose(
		page,
		dialog.getByRole('combobox', { name: 'Lifecycle' }),
		'reported',
	)
	await expect(create).toBeEnabled()
	await create.click()
	await expect(dialog).toBeHidden()

	// The register lists it, and it is stored reported, for that member and body.
	await page
		.getByPlaceholder(/Search/)
		.first()
		.fill(tag)
	await expect(row(page, DECLARED)).toHaveCount(1)
	const stored = (await listObjects(page, 'ancillary-position', 500)).find(
		(p) => p.organisation === DECLARED,
	)
	expect(stored?.lifecycle).toBe('reported')
	expect(stored?.person).toBe(ids.person)
	expect(stored?.governanceBody).toBe(ids.body)
	expect(stored?.remunerated).toBe(true)
	expect(stored?.hoursIndication).toBe('4 uur/week')
})

// @e2e interests-and-integrity::nevenfunctie-ends
test('a public position the holder leaves is ended with its end date and the register shows it as ended', async ({
	page,
}) => {
	test.setTimeout(90_000)
	await page.goto(`${APP}/ancillary-positions/${ids.ending}`)
	await page
		.getByRole('button', { name: /^Edit$/ })
		.first()
		.click()
	const dialog = page.getByRole('dialog').last()
	await dialog
		.getByRole('textbox', { name: 'End date (optional)' })
		.fill('2026-11-30')
	await choose(page, dialog.getByRole('combobox', { name: 'Lifecycle' }), 'ended')
	await dialog.getByRole('button', { name: /^Save$/ }).click()
	await expect(dialog).toBeHidden()

	// The register's Ended lens lists it; the Public lens no longer does.
	await page.goto(`${APP}/ancillary-positions`)
	await page
		.getByPlaceholder(/Search/)
		.first()
		.fill(tag)
	await chooseLens(page, 'Ended')
	await expect(row(page, ENDING)).toHaveCount(1)
	await expect(row(page, PERSONAL)).toHaveCount(0)
	await chooseLens(page, 'Public')
	await expect(row(page, ENDING)).toHaveCount(0)

	const stored = (await listObjects(page, 'ancillary-position', 500)).find(
		(p) => p.organisation === ENDING,
	)
	expect(stored?.lifecycle).toBe('ended')
	expect(String(stored?.endDate)).toContain('2026-11-30')
})

/**
 * Open a position's edit dialog, choose a lifecycle and save.
 *
 * @param page      The signed-in page.
 * @param id        The position.
 * @param lifecycle The lifecycle to choose.
 * @return The edit dialog.
 */
async function saveLifecycle(page: Page, id: string, lifecycle: string) {
	await page.goto(`${APP}/ancillary-positions/${id}`)
	await page
		.getByRole('button', { name: /^Edit$/ })
		.first()
		.click()
	const dialog = page.getByRole('dialog').last()
	await choose(
		page,
		dialog.getByRole('combobox', { name: 'Lifecycle' }),
		lifecycle,
	)
	await dialog.getByRole('button', { name: /^Save$/ }).click()
	return dialog
}

// @e2e interests-and-integrity::invalid-transition-rejected-declaratively
test('an ended position cannot be set back to reported: the save is refused and it stays ended', async ({
	page,
}) => {
	test.setTimeout(90_000)
	const dialog = await saveLifecycle(page, ids.ending, 'reported')
	// The dialog stays open and says the move is not allowed.
	await expect(dialog).toBeVisible()
	await expect(
		dialog.locator('.notecard').filter({
			hasText:
				'No transition allows moving "lifecycle" from "ended" to "reported"',
		}),
	).toBeVisible()

	const stored = (await listObjects(page, 'ancillary-position', 500)).find(
		(p) => p.organisation === ENDING,
	)
	expect(stored?.lifecycle).toBe('ended')
})

// @e2e interests-and-integrity::griffie-verifies-and-discloses-a-declaration
test('the clerk discloses a reported position and the public register lens lists it', async ({
	page,
}) => {
	test.setTimeout(90_000)
	const dialog = await saveLifecycle(page, ids.personal, 'public')
	await expect(dialog).toBeHidden()

	await page.goto(`${APP}/ancillary-positions`)
	await page
		.getByPlaceholder(/Search/)
		.first()
		.fill(tag)
	await chooseLens(page, 'Public')
	await expect(row(page, PERSONAL)).toHaveCount(1)
	await chooseLens(page, 'Declared')
	await expect(row(page, PERSONAL)).toHaveCount(0)
})
