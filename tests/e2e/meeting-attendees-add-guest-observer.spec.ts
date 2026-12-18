/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * A meeting's participants in a browser: the chair adds a guest and an
 * observer from outside the body through "Add participant". Each shows on the
 * roster as present with its role, and is still there after a fresh load.
 *
 * The CalDAV ATTENDEE entry the spec also names is not read here: that needs
 * a calendar client on the instance.
 *
 * Everything is seeded with this run's tag and deleted in afterAll.
 */

import type { Page } from '@playwright/test'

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
	await createObject(page, ledger, 'participant', {
		displayName: `${tag} M. Jansen`,
		governanceBody: idOf(body),
		role: 'member',
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		governanceBody: idOf(body),
		lifecycle: 'scheduled',
		meetingMode: 'in-person',
		meetingType: 'regular',
		scheduledDate: '2098-04-10T19:00:00Z',
		title: `${tag} Raadsvergadering`,
	})
	meetingId = idOf(meeting)
	await createObject(page, ledger, 'participant', {
		displayName: `${tag} Ir. P. de Vries`,
		role: 'guest',
	})
	await createObject(page, ledger, 'participant', {
		displayName: `${tag} S. Visser`,
		role: 'observer',
	})
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Open the meeting and wait for its roster.
 *
 * @param page The page.
 */
async function roster(page: Page) {
	await page.goto(`/apps/decidiq/meetings/${meetingId}`)
	const widget = page.getByTestId('meeting-participants-tab')
	await expect(
		widget.getByRole('row', { name: new RegExp(`${tag} M. Jansen`) }),
	).toBeVisible({ timeout: 60_000 })
	return widget
}

/**
 * Add one outside person through the Add participant dialog.
 *
 * @param page The page.
 * @param widget The participants widget.
 * @param name The person's name after the tag.
 */
async function addPerson(
	page: Page,
	widget: ReturnType<Page['locator']>,
	name: string,
) {
	await widget.getByTestId('meeting-participants-add').click()
	const dialog = page.getByTestId('meeting-participant-add-dialog')
	await dialog.getByRole('button', { name: new RegExp(`${tag} ${name}`) }).click()
	await expect(dialog).toHaveCount(0, { timeout: 30_000 })
}

// @e2e meeting-attendees::req-mat-002-s1-add-a-guest-attendee
test('the chair adds a guest to the meeting and the guest shows as present', async ({
	page,
}) => {
	let widget = await roster(page)
	const row = () =>
		widget.getByRole('row', { name: new RegExp(`${tag} Ir. P. de Vries`) })
	await expect(row()).toHaveCount(0)

	await addPerson(page, widget, 'Ir. P. de Vries')
	await expect(row()).toContainText('Guest', { timeout: 30_000 })
	await expect(row()).toContainText('Present')

	widget = await roster(page)
	await expect(row()).toContainText('Present')
})

// @e2e meeting-attendees::req-mat-002-s2-add-an-observer
test('the chair adds an observer to the meeting and the observer shows with that role', async ({
	page,
}) => {
	let widget = await roster(page)
	const row = () =>
		widget.getByRole('row', { name: new RegExp(`${tag} S. Visser`) })
	await expect(row()).toHaveCount(0)

	await addPerson(page, widget, 'S. Visser')
	await expect(row()).toContainText(/observer/i, { timeout: 30_000 })

	widget = await roster(page)
	await expect(row()).toContainText(/observer/i)
})
