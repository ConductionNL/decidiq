/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the chair of a meeting in session adds an item from the live
 * agenda and removes one after confirming (REQ-LIV-001, live-agenda-chair-rights).
 * The signed-in user is made the chair of the meeting's body.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md
 */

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

// @e2e agenda-live-management::req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
test('the chair adds an item to the opened meeting and removes another after confirming', async ({
	page,
}) => {
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-board`,
		bodyType: 'operational',
		domain: tag,
	})
	const person = await createObject(page, ledger, 'person', {
		name: `${tag}-admin`,
		nextcloudUserId: 'admin',
	})
	await createObject(page, ledger, 'membership', {
		role: 'chair',
		person: idOf(person),
		governanceBody: idOf(body),
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-Monday 11:00`,
		meetingType: 'regular',
		scheduledDate: '2027-06-07T09:00:00Z',
		meetingMode: 'in-person',
		lifecycle: 'opened',
		governanceBody: idOf(body),
	})
	for (const [order, title] of [
		[1, 'Opening'],
		[2, 'Any other business'],
	] as const) {
		await createObject(page, ledger, 'agenda-item', {
			title: `${tag}-${title}`,
			itemType: 'informational',
			orderNumber: order,
			meeting: idOf(meeting),
		})
	}

	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${idOf(meeting)}/live`)

	await page.getByTestId('add-agenda-item').click()
	const dialog = page.getByTestId('propose-item-dialog')
	await dialog.getByLabel('Title').fill(`${tag}-Parking`)
	await dialog.getByRole('button', { name: 'Add agenda item' }).click()
	await expect(page.getByText(`${tag}-Parking`).first()).toBeVisible()

	await page
		.getByRole('button', { name: `Remove ${tag}-Any other business` })
		.click()
	await page.getByRole('button', { name: 'Delete', exact: true }).click()
	await expect(page.getByText(`${tag}-Any other business`)).toHaveCount(0)
})
