/*!
 * SPDX-FileCopyrightText: 2026 Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * p3-citizen-participation: staff set up a citizen panel with a term and a
 * fixed list of members, all through the SPA.
 *
 * The panel is created with the Governance bodies "Add" form (type citizen
 * panel, term start and end), and its twelve members come in through the
 * body page's "Import from CSV" action, which is how staff add a roster of
 * that size. What the UI did is read back from OpenRegister (the body's term,
 * the memberships that name it), and the body page must show the term and
 * every member.
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'
import {
	deleteObject,
	getObject,
	listObjects,
} from '../workflows/governance-fixture.ts'

const RUN = `${Date.now()}-${Math.floor(Math.random() * 10_000)}`
const TAG = `e2e-panel-${RUN}`
const PANEL = `${TAG} Climate panel 2027`
const MEMBERS = Array.from({ length: 12 }, (_, i) => ({
	name: `${TAG} Inwoner ${String(i + 1).padStart(2, '0')}`,
	email: `${TAG}-inwoner-${i + 1}@example.test`.toLowerCase(),
}))

let panelId = ''

test.afterAll(async ({ browser }) => {
	test.setTimeout(120_000)
	const page = await browser.newPage()
	for (const m of await listObjects(page, 'membership', 1000)) {
		if (panelId && m.governanceBody === panelId) {
			await deleteObject(page, 'membership', m.id ?? m['@self']?.id)
		}
	}
	for (const p of await listObjects(page, 'person', 1000)) {
		if (String(p.name ?? '').startsWith(TAG)) {
			await deleteObject(page, 'person', p.id ?? p['@self']?.id)
		}
	}
	if (panelId) {
		await deleteObject(page, 'governance-body', panelId)
	}
	await page.close()
})

/**
 * Pick an option of a form combobox by typing part of its label.
 *
 * @param page The page.
 * @param box  The combobox.
 * @param text Text the option contains.
 * @return Resolves once the option is picked.
 */
async function choose(
	page: Page,
	box: ReturnType<Page['getByRole']>,
	text: string,
): Promise<void> {
	await box.click()
	await page.keyboard.type(text)
	await page
		.getByRole('option', { name: new RegExp(text, 'i') })
		.first()
		.click()
}

// @e2e p3-citizen-participation::staff-create-a-panel-for-one-year
test('staff create a citizen panel for 2027 with twelve members, and its page shows the term and the members', async ({
	page,
}) => {
	test.setTimeout(180_000)

	// 1. The body, through the Governance bodies form.
	await page.goto(`${BASE}/index.php/apps/decidiq/governance-bodies`, {
		timeout: 30_000,
	})
	await page.getByRole('button', { name: /^Add/ }).first().click()
	const dialog = page.getByRole('dialog', { name: 'Create Governance body' })
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	await dialog.getByRole('textbox', { name: 'Name' }).fill(PANEL)
	await dialog.getByRole('textbox', { name: 'Domain' }).fill('municipality')
	await choose(
		page,
		dialog.getByRole('combobox', { name: 'Body type' }),
		'citizen',
	)
	await dialog.getByLabel(/^Term start/).fill('2027-01-01T00:00')
	await dialog.getByLabel(/^Term end/).fill('2027-12-31T00:00')
	const create = dialog.getByRole('button', { name: 'Create' })
	await expect(create).toBeEnabled()
	await create.click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })

	const body = (await listObjects(page, 'governance-body', 1000)).find(
		(b) => b.name === PANEL,
	)
	expect(body, 'the created panel is stored').toBeTruthy()
	panelId = body.id ?? body['@self']?.id
	expect(body.bodyType).toBe('citizen-panel')
	expect(String(body.termStart)).toMatch(/^2027-01-01/)
	expect(String(body.termEnd)).toMatch(/^2027-12-31/)

	// 2. The twelve members, through the body page's CSV import.
	await page.goto(`${BASE}/index.php/apps/decidiq/governance-bodies/${panelId}`, {
		timeout: 30_000,
	})
	const members = page.getByTestId('body-members-tab')
	await expect(members).toBeVisible({ timeout: 30_000 })
	await members.getByRole('button', { name: 'Import members' }).click()
	await page.getByTestId('body-members-import-csv').click()
	const importDialog = page.getByTestId('member-csv-import-dialog')
	await expect(importDialog).toBeVisible({ timeout: 10_000 })
	const csv =
		'name,email,role\n'
		+ MEMBERS.map((m) => `${m.name},${m.email},member`).join('\n')
		+ '\n'
	await importDialog.getByTestId('csv-import-file').setInputFiles({
		name: 'climate-panel.csv',
		mimeType: 'text/csv',
		buffer: Buffer.from(csv, 'utf-8'),
	})
	const preview = importDialog.getByTestId('csv-import-preview')
	await expect(preview.getByText('Will be imported')).toHaveCount(12, {
		timeout: 15_000,
	})
	await importDialog.getByTestId('csv-import-submit').click()
	await expect(importDialog.getByTestId('csv-import-done')).toBeVisible({
		timeout: 90_000,
	})
	await importDialog.getByTestId('csv-import-cancel').click()

	// Stored: twelve memberships naming the panel.
	const seats = (await listObjects(page, 'membership', 1000)).filter(
		(m) => m.governanceBody === panelId,
	)
	expect(seats).toHaveLength(12)
	const names = await Promise.all(
		seats.map(async (s) => (await getObject(page, 'person', s.person))?.name),
	)
	expect(names.sort()).toEqual(MEMBERS.map((m) => m.name).sort())

	// 3. The panel's page shows the term and the member list.
	await page.reload()
	await expect(members).toBeVisible({ timeout: 30_000 })
	for (const m of MEMBERS) {
		await expect(members).toContainText(m.name, { timeout: 15_000 })
	}
	// The body details card: the Term start and Term end cells carry the dates.
	const cell = (label: string) =>
		page
			.locator('.cn-object-data-widget__cell', {
				has: page.locator('.cn-object-data-widget__label', {
					hasText: new RegExp(`^\\s*${label}\\s*$`),
				}),
			})
			.locator('.cn-object-data-widget__value')
	await expect(cell('Term start')).toContainText('2027', { timeout: 15_000 })
	await expect(cell('Term end')).toContainText('2027')
	await expect(cell('Term end')).toContainText('31')
})
