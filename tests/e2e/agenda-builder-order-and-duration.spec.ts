/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the agenda builder lists items in order and shows their
 * estimated durations plus the total (REQ-BLD-001 and REQ-BLD-004), driven on
 * the live meeting screen where the standalone builder is mounted.
 *
 * @spec openspec/specs/agenda-builder/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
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

async function meetingWith(
	page: Page,
	name: string,
	items: Array<{ title: string; orderNumber: number; estimatedDuration?: number }>,
	suffix = '',
) {
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-${name}`,
		scheduledDate: '2026-10-14T19:30:00Z',
	})
	for (const item of items) {
		await createObject(page, ledger, 'agenda-item', {
			meeting: idOf(meeting),
			itemType: 'informational',
			...item,
			title: `${tag}-${item.title}`,
		})
	}
	await page.goto(
		`${BASE}/index.php/apps/decidiq/meetings/${idOf(meeting)}${suffix}`,
	)
	return suffix ? page.locator('.agenda-builder') : page.getByTestId('agenda-tab')
}

// @e2e agenda-builder::user-views-meeting-agenda
test('items created out of order are listed by order number', async ({ page }) => {
	const tab = await meetingWith(
		page,
		'order',
		[
			{ title: 'Eerste', orderNumber: 1 },
			{ title: 'Derde', orderNumber: 3 },
			{ title: 'Tweede', orderNumber: 2 },
		],
		'/live',
	)
	await expect(tab.locator('.agenda-builder__item-title')).toHaveText([
		`${tag}-Eerste`,
		`${tag}-Tweede`,
		`${tag}-Derde`,
	])
	await expect(tab.locator('.agenda-builder__item-order')).toHaveText([
		'1',
		'2',
		'3',
	])
})

// @e2e agenda-builder::duration-displayed-on-item
test('an item with an estimated duration shows it in minutes on its row', async ({
	page,
}) => {
	const tab = await meetingWith(
		page,
		'duration',
		[{ title: 'Begroting', orderNumber: 1, estimatedDuration: 45 }],
		'/live',
	)
	await expect(tab.locator('.agenda-builder__item-duration')).toHaveText(
		/^\s*45 min\s*$/,
	)
})

// @e2e agenda-builder::total-meeting-duration-shown
test('the builder header sums the durations of all items', async ({ page }) => {
	const tab = await meetingWith(
		page,
		'total',
		[5, 10, 45, 60, 10].map((estimatedDuration, i) => ({
			title: `Punt-${i + 1}`,
			orderNumber: i + 1,
			estimatedDuration,
		})),
		'/live',
	)
	await expect(tab.locator('.agenda-builder__duration')).toContainText(
		'Total duration: 130 min',
	)
})

// @e2e agenda-builder::item-without-duration
test('an item without a duration shows none and adds nothing to the total', async ({
	page,
}) => {
	const tab = await meetingWith(
		page,
		'no-duration',
		[
			{ title: 'Met', orderNumber: 1, estimatedDuration: 20 },
			{ title: 'Zonder', orderNumber: 2 },
		],
		'/live',
	)
	await expect(tab.locator('.agenda-builder__item-duration')).toHaveCount(1)
	await expect(tab.locator('.agenda-builder__duration')).toContainText(
		'Total duration: 20 min',
	)
})
