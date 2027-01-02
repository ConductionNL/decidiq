/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the secretary makes a weekly series with a standing agenda
 * from the New meeting dialog, in one step (REQ-RMS-001, REQ-MSR-006-S1).
 *
 * @spec openspec/specs/digital-meetings-and-recurrence/spec.md
 * @spec openspec/specs/meeting-series/spec.md
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	listObjects,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => o.id ?? o['@self']?.id

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e digital-meetings-and-recurrence::the-create-form-offers-recurrence
test('the New meeting dialog makes a weekly series with its standing agenda', async ({
	page,
}) => {
	const titles = ['Opening', 'Action list', 'Any other business']
	await createObject(page, ledger, 'agenda-template', {
		name: `${tag}-Weekly`,
		items: titles.map((title) => ({ title, itemType: 'informational' })),
	})
	const title = `${tag}-Board`

	await page.goto(`${BASE}/index.php/apps/decidiq/meetings?action=create`)
	await page.getByTestId('meeting-create-title').fill(title)
	await page.getByTestId('meeting-create-start').fill('2031-03-03T11:00')
	await page.getByTestId('meeting-create-frequency').click()
	await page.getByRole('option', { name: 'Weekly' }).click()
	await page.getByTestId('meeting-create-standing-agenda').click()
	await page.getByRole('option', { name: `${tag}-Weekly` }).click()
	await page.getByTestId('meeting-create-confirm').click()

	// The meeting page opens: no second visit to make the series.
	await expect(page).toHaveURL(/\/meetings\/[0-9a-f-]{36}/)

	const mine = (await listObjects(page, 'meeting')).filter((m) =>
		String(m.title ?? '').startsWith(tag),
	)
	for (const meeting of mine) {
		ledger.created.meeting = [...(ledger.created.meeting ?? []), idOf(meeting)]
	}
	expect(mine.length).toBeGreaterThan(1)
	const series = new Set(mine.map((m) => m.series).filter(Boolean))
	expect(series.size).toBe(1)

	// Every generated meeting starts with the standing items, in order.
	const items = await listObjects(page, 'agenda-item', 500)
	const meetingId = (i: Record<string, any>) => i.meeting?.id ?? i.meeting
	for (const meeting of mine) {
		const own = items
			.filter((i) => meetingId(i) === idOf(meeting))
			.sort((a, b) => (a.orderNumber ?? 0) - (b.orderNumber ?? 0))
		expect(own.map((i) => i.title)).toEqual(titles)
	}
})
