/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e — a mandate matrix is imported as delegations, checked first
 * (delegatie-mandaatregister REQ-DMR-010).
 *
 * The delegations index offers OpenRegister's import with three extras the
 * page manifest switches on: the empty template for `authority-delegation`,
 * a mapping of the file's own column names onto the schema's fields, and a
 * check that validates every row and saves nothing. These tests drive the
 * dialog the way staff do: open Import, pick a matrix whose columns carry the
 * organisation's names, map them, check first, and read which row would be
 * refused. Nothing is imported, so nothing needs removing afterwards; the last
 * test proves that by searching the register for the run's marker.
 *
 * @spec openspec/specs/delegatie-mandaatregister/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	adminActor,
	BASE,
	disposeActors,
	listObjects,
	newRunId,
} from './support/api-actors.ts'

const APP = `${BASE}/index.php/apps/decidiq`
const SCHEMA = 'authority-delegation'
const tag = `e2e-dmr-import-${newRunId()}`

/**
 * A mandate matrix as an organisation keeps it: its own column names, one row
 * per delegation, the second row without its granting decision.
 */
const MATRIX = [
	'Soort,Onderwerp,Mandaatbesluit,Ingangsdatum,Stand,Opmerking',
	`mandate,${tag} parking permits,00000000-0000-4000-8000-000000000001,2026-01-01,draft,kept internally`,
	`mandate,${tag} event permits,,2026-02-01,draft,no decision yet`,
].join('\n')

/** The field each column of MATRIX is mapped to; the remark is left out. */
const MAPPING: Record<string, string> = {
	Soort: 'type',
	Onderwerp: 'subject',
	Mandaatbesluit: 'decision',
	Ingangsdatum: 'validFrom',
	Stand: 'status',
}

test.describe.configure({ mode: 'serial' })

/**
 * Open the delegations index and its import dialog.
 *
 * @param page The signed-in page.
 * @return The dialog's form.
 */
async function openImport(page: Page) {
	await page.goto(`${APP}/authority-delegations`)
	const menu = page.getByRole('button', { name: /^Actions$/ }).first()
	const direct = page.getByRole('button', { name: /^Import$/ }).first()
	await expect(menu.or(direct)).toBeVisible({ timeout: 30_000 })
	if (await direct.isVisible()) {
		await direct.click()
	} else {
		await menu.click()
		await page.getByRole('menuitem', { name: /^Import$/ }).click()
	}
	const form = page.locator(
		'[data-testid-modal="cn-mass-import-dialog"][data-testid-phase="form"]',
	)
	await expect(form).toBeVisible({ timeout: 15_000 })
	return form
}

/**
 * Choose MATRIX in the dialog's file picker.
 *
 * @param page The page with the import dialog open.
 * @return Resolves once the file is chosen.
 */
async function chooseMatrix(page: Page): Promise<void> {
	await page.locator('.cn-mass-import__form input[type="file"]').setInputFiles({
		name: 'mandaatmatrix.csv',
		mimeType: 'text/csv',
		buffer: Buffer.from(MATRIX, 'utf8'),
	})
}

// @e2e delegatie-mandaatregister::the-template-carries-the-schemas-columns
test("the import dialog offers the empty template with the schema's columns", async ({
	page,
}) => {
	const form = await openImport(page)

	const template = form.getByTestId('cn-mass-import-template')
	await expect(template).toBeVisible()
	const href = await template.getAttribute('href')
	expect(href).toContain(`/schemas/${SCHEMA}/import-template`)

	// The template the button downloads is the schema's own header row.
	const resp = await page.request.get(new URL(href ?? '', BASE).toString())
	expect(resp.status()).toBe(200)
	const header = (await resp.text()).replace(/^\uFEFF/, '').split(/\r?\n/)[0]
	const columns = header.split(',').map((c) => c.replace(/^"|"$/g, ''))
	for (const column of [
		'type',
		'subject',
		'decision',
		'validFrom',
		'validTo',
		'status',
		'delegateRole',
		'financialCeiling',
	]) {
		expect(columns, `template column ${column}`).toContain(column)
	}
})

// @e2e delegatie-mandaatregister::a-matrix-with-its-own-column-names-is-mapped
test('each column of a matrix with its own names can be mapped to a field or left out', async ({
	page,
}) => {
	const form = await openImport(page)
	await chooseMatrix(page)

	await expect(form.getByTestId('cn-mass-import-file-summary')).toContainText(
		'2 rows',
	)
	const mapping = form.getByTestId('cn-mass-import-mapping')
	await expect(mapping).toBeVisible()

	// One row per column of the file, each with the schema's fields and "Not used".
	const selects = mapping.locator('select.cn-mass-import__mapping-select')
	await expect(selects).toHaveCount(6)
	for (const column of Object.keys(MAPPING).concat('Opmerking')) {
		const select = mapping.getByRole('combobox', {
			name: `Field for column ${column}`,
		})
		await expect(select).toBeVisible()
		await expect(select.locator('option', { hasText: 'Not used' })).toHaveCount(
			1,
		)
		await expect(select.locator('option[value="subject"]')).toHaveCount(1)
	}

	for (const [column, field] of Object.entries(MAPPING)) {
		const select = mapping.getByRole('combobox', {
			name: `Field for column ${column}`,
		})
		await select.selectOption(field)
		await expect(select).toHaveValue(field)
	}
	const remark = mapping.getByRole('combobox', {
		name: 'Field for column Opmerking',
	})
	await remark.selectOption('')
	await expect(remark).toHaveValue('')
})

// @e2e delegatie-mandaatregister::checking-first-saves-nothing
test('checking a mapped matrix first names the refused row and creates nothing', async ({
	page,
	playwright,
}) => {
	const form = await openImport(page)
	await chooseMatrix(page)
	const mapping = form.getByTestId('cn-mass-import-mapping')
	for (const [column, field] of Object.entries(MAPPING)) {
		await mapping
			.getByRole('combobox', { name: `Field for column ${column}` })
			.selectOption(field)
	}
	await mapping
		.getByRole('combobox', { name: 'Field for column Opmerking' })
		.selectOption('')

	const dialog = page.getByRole('dialog', { name: 'Import data' })
	const checkFirst = dialog.getByRole('switch', {
		name: 'Check first, import nothing yet',
	})
	await dialog
		.getByText('Check first, import nothing yet', { exact: true })
		.click()
	await expect(checkFirst).toBeChecked()
	await dialog.getByRole('button', { name: /^Import$/ }).click()

	await expect(page.getByTestId('cn-mass-import-checked')).toBeVisible({
		timeout: 30_000,
	})
	const results = page.locator(
		'[data-testid-modal="cn-mass-import-dialog"][data-testid-phase="result"]',
	)
	await expect(results.locator('.cn-mass-import__stat--found').first()).toHaveText(
		'2',
	)
	await expect(
		results.locator('.cn-mass-import__stat--created').first(),
	).toHaveText('0')
	await expect(
		results.locator('.cn-mass-import__stat--errors span').first(),
	).toHaveText('1')

	// The refused row is named: the third line of the file (the header is line 1), and why.
	await results.locator('.cn-mass-import__expand').first().click()
	const errorRow = results.locator('.cn-mass-import__error-table tbody tr')
	await expect(errorRow).toHaveCount(1)
	await expect(errorRow.locator('td').nth(0)).toHaveText('3')
	await expect(errorRow.locator('td').nth(2)).toContainText('decision')

	// Nothing was created, neither the refused row nor the valid one.
	const admin = await adminActor(playwright)
	try {
		const { status, results: found } = await listObjects(admin, SCHEMA, {
			_search: tag,
		})
		expect(status).toBe(200)
		expect(found).toHaveLength(0)
	} finally {
		await disposeActors(admin)
	}
})
