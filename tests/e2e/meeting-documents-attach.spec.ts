/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a secretary attaches the agenda pack to a scheduled
 * meeting from the meeting page's Documents block (p2-meeting-management
 * REQ-MS-006). The file is uploaded through the block's Add button, listed
 * in the block, still listed after a reload, and stored on the meeting
 * object in OpenRegister.
 *
 * @spec openspec/specs/p2-meeting-management/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

test.setTimeout(180_000)

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/** A one-page PDF, small enough to inline. */
const PDF = Buffer.from(
	'%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n'
		+ '2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n'
		+ '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n'
		+ 'trailer<</Root 1 0 R>>\n%%EOF\n',
)

/**
 * Open the meeting page and bring its Documents block into view (the page
 * draws its blocks as they scroll in).
 *
 * @param page The admin page
 * @param id The meeting's id
 * @return The Documents block
 */
async function documents(page: Page, id: string): Promise<Locator> {
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${id}`)
	const block = page.getByRole('group', { name: 'meeting-files' })
	await expect(block).toBeAttached({ timeout: 60_000 })
	await block.scrollIntoViewIfNeeded()
	await expect(block.getByText('Documents').first()).toBeVisible({
		timeout: 30_000,
	})
	return block
}

// @e2e p2-meeting-management::attach-a-document-to-a-meeting
test('the agenda pack uploaded on a scheduled meeting is listed on it and stays there', async ({
	page,
}) => {
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-agendapakket`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2098-04-16T19:00:00Z',
		lifecycle: 'scheduled',
	})
	const id = idOf(meeting)
	const name = `${tag}-agendapakket.pdf`

	let block = await documents(page, id)
	await expect(block.getByRole('button', { name })).toHaveCount(0)

	await block.getByTestId('cn-files-card-input').setInputFiles({
		name,
		mimeType: 'application/pdf',
		buffer: PDF,
	})
	await expect(block.getByRole('button', { name })).toBeVisible({
		timeout: 60_000,
	})

	// Stored, not only drawn: listed again after a fresh load.
	block = await documents(page, id)
	await expect(block.getByRole('button', { name })).toBeVisible({
		timeout: 60_000,
	})
})
