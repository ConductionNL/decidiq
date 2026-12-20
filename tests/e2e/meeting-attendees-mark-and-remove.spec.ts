/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * A meeting's participants in a browser: the chair marks one member present
 * and another as represented by proxy, and removes a third from the meeting.
 * Each outcome is read back after a fresh load, so it is stored, not only
 * drawn.
 *
 * Everything is seeded with this run's tag and deleted in afterAll.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

test.describe.configure({ mode: 'serial' })
test.setTimeout(180_000)

let meetingId = ''

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const body = await createObject(page, ledger, 'governance-body', {
		bodyType: 'legislative',
		name: `${tag} Gemeenteraad Delft`,
	})
	for (const name of ['M. Jansen', 'K. Bakker', 'J. van den Berg']) {
		await createObject(page, ledger, 'participant', {
			displayName: `${tag} ${name}`,
			governanceBody: idOf(body),
			role: 'member',
		})
	}
	const meeting = await createObject(page, ledger, 'meeting', {
		governanceBody: idOf(body),
		lifecycle: 'scheduled',
		meetingMode: 'in-person',
		meetingType: 'regular',
		scheduledDate: '2098-04-10T19:00:00Z',
		title: `${tag} Raadsvergadering`,
	})
	meetingId = idOf(meeting)
	// Someone outside the body, linked to this meeting only: the one the
	// participants list lets the chair take off again.
	const guest = await createObject(page, ledger, 'participant', {
		displayName: `${tag} P. de Vries`,
		role: 'guest',
	})
	await createObject(page, ledger, 'meeting-attendance', {
		meeting: meetingId,
		participant: idOf(guest),
		status: 'present',
	})
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Open the meeting and return its participants widget.
 *
 * @param page The page.
 */
async function participants(page: Page): Promise<Locator> {
	await page.goto(`/apps/decidiq/meetings/${meetingId}`)
	const widget = page.getByTestId('meeting-participants-tab')
	await expect(
		widget.getByRole('row', { name: new RegExp(`${tag} M. Jansen`) }),
	).toBeVisible({
		timeout: 60_000,
	})
	return widget
}

/**
 * Choose an action from one participant's row menu.
 *
 * @param page The page.
 * @param widget The participants widget.
 * @param name The participant's name after the tag.
 * @param action The menu item.
 */
async function act(
	page: Page,
	widget: Locator,
	name: string,
	action: string,
): Promise<void> {
	const row = widget.getByRole('row', { name: new RegExp(`${tag} ${name}`) })
	await row.getByRole('button', { name: /actions/i }).click()
	await page.getByRole('menuitem', { name: action }).click()
}

// @e2e meeting-attendees::req-mat-004-s1-mark-attendee-as-present
// @e2e p2-meeting-management::mark-participant-as-present
// @e2e meeting-attendees::req-mat-004-s2-mark-attendee-with-proxy
test('the chair marks one member present and another represented by proxy', async ({
	page,
}) => {
	let widget = await participants(page)
	const jansen = () =>
		widget.getByRole('row', { name: new RegExp(`${tag} M. Jansen`) })
	const bakker = () =>
		widget.getByRole('row', { name: new RegExp(`${tag} K. Bakker`) })
	await expect(jansen()).toContainText('Not recorded')

	await act(page, widget, 'M. Jansen', 'Mark present')
	await expect(jansen()).toContainText('Present', { timeout: 30_000 })
	await act(page, widget, 'K. Bakker', 'Mark as represented by proxy')
	await expect(bakker()).toContainText('Represented by proxy', { timeout: 30_000 })

	// Stored: a fresh load shows both, and the third member is untouched.
	widget = await participants(page)
	await expect(jansen()).toContainText('Present')
	await expect(bakker()).toContainText('Represented by proxy')
	await expect(
		widget.getByRole('row', { name: new RegExp(`${tag} J. van den Berg`) }),
	).toContainText('Not recorded')
})

// @e2e meeting-attendees::req-mat-003-s1-remove-an-attendee
test('removing an attendee takes only that person off the meeting', async ({
	page,
}) => {
	let widget = await participants(page)
	const guest = () =>
		widget.getByRole('row', { name: new RegExp(`${tag} P. de Vries`) })
	await expect(guest()).toBeVisible()
	await expect(guest()).toContainText('Present')

	await act(page, widget, 'P. de Vries', 'Remove from meeting')
	const confirm = page.getByRole('dialog', { name: /Remove from meeting/ })
	await expect(confirm).toBeVisible({ timeout: 30_000 })
	await confirm.getByRole('button', { name: /^(Remove|Delete)/ }).click()
	await expect(guest()).toHaveCount(0, { timeout: 30_000 })

	// Stored: gone after a fresh load, and the body's members are all still there.
	widget = await participants(page)
	await expect(guest()).toHaveCount(0)
	for (const name of ['M. Jansen', 'K. Bakker', 'J. van den Berg']) {
		await expect(
			widget.getByRole('row', { name: new RegExp(`${tag} ${name}`) }),
		).toBeVisible()
	}
})
