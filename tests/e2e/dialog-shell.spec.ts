/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shared dialog shell in decidiq (nextcloud-vue openspec change
 * dialog-shell, task 4.3: one confirm and one form dialog per app).
 *
 * Both dialogs live on the Governance bodies index (a plain CnIndexPage
 * over governance-body, no form-dialog slot): the Create form is the
 * generic CnFormDialog and a row's Delete is CnDeleteDialog. The spec seeds
 * one body, opens Delete on it and cancels, and removes the body after.
 *
 * Checks, as the shell's own e2e (nextcloud-vue e2e/dialog-shell.e2e.js):
 * title in the shell header with the close button on its line, the dialog
 * named by its title alone, Cancel then the primary at the footer end, and
 * a destructive confirm that opens on Cancel with the error fill.
 *
 * The config supplies `use.storageState`, so specs start signed in.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const BODIES = '/index.php/apps/decidiq/governance-bodies'
const ledger = newLedger()
const bodyName = `e2e-${ledger.runId} dialog shell raad`

/**
 * Vertical middle of a box.
 *
 * @param box A bounding box.
 * @return The y of its middle.
 */
function middle(box: { y: number; height: number }): number {
	return box.y + box.height / 2
}

/**
 * Close whatever opens over the app on a fresh instance: the first-run setup
 * wizard and the support dialog (CnSupportDialog) stack on each other and
 * intercept every click, so close the top one until none is left.
 *
 * @param page The page.
 */
async function dismissStartupDialogs(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	// Both open after the app mounts; give them a moment to appear.
	await page.waitForTimeout(1_500)
	for (let i = 0; i < 4 && (await modal.count()) > 0; i++) {
		await modal.last().getByTestId('cn-dialog-close').first().click()
		await page.waitForTimeout(500)
	}
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

/**
 * Assert the shell header: the title in the header, the close button on
 * the title's line and to its right, and the dialog named by the title.
 *
 * @param page The page.
 * @param dialog The open dialog.
 * @param name The expected title.
 */
async function expectShellHeader(
	page: Page,
	dialog: Locator,
	name: string,
): Promise<void> {
	const title = dialog.getByTestId('cn-dialog-title')
	await expect(title).toHaveText(name)
	const close = dialog.locator('.cn-dialog-header__close')
	const titleBox = await title.boundingBox()
	const closeBox = await close.boundingBox()
	expect(titleBox).not.toBeNull()
	expect(closeBox).not.toBeNull()
	expect(closeBox!.y).toBeLessThan(middle(titleBox!))
	expect(closeBox!.y + closeBox!.height).toBeGreaterThan(middle(titleBox!))
	expect(closeBox!.x).toBeGreaterThan(titleBox!.x + titleBox!.width)
	await expect(page.getByRole('dialog', { name, exact: true })).toBeVisible()
}

/**
 * Assert the footer: Cancel then the primary, on one line, at the end.
 *
 * @param page The page.
 * @param cancel The Cancel button.
 * @param primary The primary button.
 */
async function expectFooterOrder(
	page: Page,
	cancel: Locator,
	primary: Locator,
): Promise<void> {
	const cancelBox = await cancel.boundingBox()
	const primaryBox = await primary.boundingBox()
	const dialogBox = await page.locator('.modal-container').last().boundingBox()
	expect(cancelBox).not.toBeNull()
	expect(primaryBox).not.toBeNull()
	expect(dialogBox).not.toBeNull()
	expect(cancelBox!.x + cancelBox!.width).toBeLessThanOrEqual(primaryBox!.x + 1)
	expect(Math.abs(middle(cancelBox!) - middle(primaryBox!))).toBeLessThan(2)
	expect(
		dialogBox!.x + dialogBox!.width - (primaryBox!.x + primaryBox!.width),
	).toBeLessThan(48)
}

test.describe('dialog shell (nextcloud-vue dialog-shell 4.3)', () => {
	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		await createObject(page, ledger, 'governance-body', {
			name: bodyName,
			bodyType: 'legislative',
		})
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await cleanupAll(page, ledger)
		await page.close()
	})

	test.beforeEach(async ({ page }) => {
		await page.goto(BODIES, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
			timeout: 30_000,
		})
		await dismissStartupDialogs(page)
		await expect(page.locator('tbody tr').first()).toBeVisible({
			timeout: 30_000,
		})
	})

	test('the Create form is the shell: header, title name, Cancel then Create', async ({
		page,
	}) => {
		await page
			.getByRole('button', { name: /^(Add|Create|New)\b/ })
			.first()
			.click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible()
		const title =
			(await dialog.getByTestId('cn-dialog-title').textContent())?.trim() ?? ''
		expect(title).toMatch(/governance ?body/i)
		await expectShellHeader(page, dialog, title)

		const cancel = dialog
			.locator('.dialog__actions')
			.getByRole('button', { name: 'Cancel', exact: true })
		const primary = dialog.locator('.dialog__actions button').last()
		await expect(cancel).toBeVisible()
		await expect(primary).toHaveText('Create')
		await expectFooterOrder(page, cancel, primary)

		await cancel.click()
		await expect(dialog).toHaveCount(0)
	})

	test('Delete opens on Cancel with the error fill and cancels without deleting', async ({
		page,
	}) => {
		const rows = page.locator('tbody tr')
		const row = rows.filter({ hasText: bodyName })
		await expect(row).toHaveCount(1)
		await row.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()

		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible()
		const title =
			(await dialog.getByTestId('cn-dialog-title').textContent())?.trim() ?? ''
		expect(title).not.toBe('')
		await expectShellHeader(page, dialog, title)

		const cancel = dialog.locator('[data-cn-dialog-cancel]')
		const primary = dialog.locator('.dialog__actions button').last()
		await expect(primary).toHaveText('Delete')
		await expect(cancel).toBeFocused()
		await expect(primary).toHaveClass(/error/)
		await expectFooterOrder(page, cancel, primary)

		await cancel.click()
		await expect(dialog).toHaveCount(0)
		await expect(row).toHaveCount(1)
	})
})
