/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The files of a meeting, listed on its page (p4-integration REQ-FILES-001,
 * "Linked files displayed on detail page").
 *
 * Two files are added through the Documents block. Each is listed with its
 * name and its size, and its name opens the file: the tab it opens serves
 * the very bytes that were added.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON. A list that draws only the
 * first file, a size read from the wrong file, or a name that opens a page
 * that is not the file. So two files of different sizes are added, each row's
 * size is read from that row, the list is read again after a fresh load, and
 * the opened link's body is compared byte for byte with what was uploaded.
 *
 * The meeting has watermarking off, so the paper is served as it is stored
 * (agenda-paper-watermark covers the stamped case).
 *
 * @spec openspec/specs/p4-integration/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from '../workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

test.setTimeout(180_000)

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/** A one-page PDF, under 1 KB. */
const PDF = Buffer.from(
	'%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n'
		+ '2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n'
		+ '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n'
		+ 'trailer<</Root 1 0 R>>\n%%EOF\n',
)

/** A plain text note of exactly 3 KB. */
const NOTE = Buffer.from('Notitie bij de vergadering. '.repeat(200).slice(0, 3072))

/**
 * Open the meeting page and bring its Documents block into view.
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

/**
 * The list row of one file.
 *
 * @param block The Documents block
 * @param name The file name
 * @return The row
 */
function row(block: Locator, name: string): Locator {
	return block
		.locator('li')
		.filter({ has: block.page().getByRole('button', { name, exact: true }) })
}

// @e2e p4-integration::linked-files-displayed-on-detail-page
test('every file of a meeting is listed with its name and size, and its name opens the file', async ({
	page,
}) => {
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-stukken`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2098-05-14T19:00:00Z',
		lifecycle: 'scheduled',
		watermarkPapers: 'off',
	})
	const id = idOf(meeting)
	const pdfName = `${tag}-raadsvoorstel.pdf`
	const noteName = `${tag}-notitie.txt`

	let block = await documents(page, id)
	await block.getByTestId('cn-files-card-input').setInputFiles([
		{ name: pdfName, mimeType: 'application/pdf', buffer: PDF },
		{ name: noteName, mimeType: 'text/plain', buffer: NOTE },
	])
	await expect(
		block.getByRole('button', { name: pdfName, exact: true }),
	).toBeVisible({ timeout: 60_000 })
	await expect(
		block.getByRole('button', { name: noteName, exact: true }),
	).toBeVisible({ timeout: 60_000 })

	// Read from storage, not from the upload's own echo.
	block = await documents(page, id)
	await expect(row(block, pdfName)).toBeVisible({ timeout: 60_000 })
	await expect(row(block, pdfName)).toContainText(`${PDF.length} B`)
	await expect(row(block, noteName)).toBeVisible()
	await expect(row(block, noteName)).toContainText('3.0 KB')

	// The name is the link to the file: the tab it opens serves the stored bytes.
	// Headless Chromium downloads a PDF instead of drawing a tab, so the
	// target the name opens is recorded and then fetched.
	await page.evaluate(() => {
		;(window as any).__opened = []
		window.open = ((url: string) => {
			;(window as any).__opened.push(String(url))
			return null
		}) as typeof window.open
	})
	await block.getByRole('button', { name: pdfName, exact: true }).click()
	await expect
		.poll(() => page.evaluate(() => (window as any).__opened.length))
		.toBe(1)
	const href = new URL(
		await page.evaluate(() => (window as any).__opened[0]),
		BASE,
	).toString()
	expect(href).toMatch(
		new RegExp(`/apps/decidiq/api/papers/meeting/${id}/\\d+/view$`),
	)
	const served = await page.request.get(href)
	expect(served.status()).toBe(200)
	expect(Buffer.compare(await served.body(), PDF)).toBe(0)
})
