/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: recurring agenda items are offered to a meeting and copied
 * onto its agenda, leaving the template untouched (REQ-BLD-005).
 *
 * @spec openspec/specs/agenda-builder/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	getObject,
	newLedger,
	OR,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => o.id ?? o['@self']?.id

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

async function liveMeetingWithRecurring(page: Page, name: string) {
	const template = await createObject(page, ledger, 'agenda-item', {
		title: `${tag}-${name}`,
		itemType: 'discussion',
		estimatedDuration: 15,
		isRecurring: true,
		orderNumber: 1,
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-nieuw`,
		scheduledDate: '2026-11-04T19:30:00Z',
	})
	const moved = await page.request.patch(`${OR}/meeting/${idOf(meeting)}`, {
		headers: await writeHeaders(page),
		data: { lifecycle: 'scheduled' },
	})
	expect(moved.status()).toBeLessThan(300)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${idOf(meeting)}/live`)
	return { template, meeting }
}

// @e2e agenda-builder::user-creates-a-new-meeting-with-recurring-items
test('the builder offers a recurring item as a template for a new meeting', async ({
	page,
}) => {
	await liveMeetingWithRecurring(page, 'Opening')
	await page.getByRole('button', { name: 'Add recurring items' }).click()
	const dialog = page.getByTestId('recurring-items-dialog')
	await expect(dialog).toContainText(`${tag}-Opening`)
	await expect(dialog.getByRole('button', { name: 'Add selected' })).toBeDisabled()
})

// @e2e agenda-builder::recurring-items-are-copied-not-referenced
test('a recurring item is copied onto the agenda and the template stays as it was', async ({
	page,
}) => {
	const { template, meeting } = await liveMeetingWithRecurring(page, 'Rondvraag')
	await page.getByRole('button', { name: 'Add recurring items' }).click()
	const dialog = page.getByTestId('recurring-items-dialog')
	await dialog.getByText(`${tag}-Rondvraag`).click()
	await dialog.getByRole('button', { name: 'Add selected' }).click()

	const row = page
		.locator('.agenda-builder__item')
		.filter({ hasText: `${tag}-Rondvraag` })
	await expect(row).toHaveCount(1)
	await expect(row.locator('.agenda-builder__item-duration')).toContainText(
		'15 min',
	)

	const after = await getObject(page, 'agenda-item', idOf(template))
	expect(after.title).toBe(`${tag}-Rondvraag`)
	expect(after.estimatedDuration).toBe(15)
	expect(idOf(meeting)).toBeTruthy()
})
