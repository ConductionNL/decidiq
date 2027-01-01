/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a chair who is not a Nextcloud admin adds an item from the
 * live agenda of a meeting in session and removes one that another user
 * created, after confirming (REQ-LIV-001, live-agenda-chair-rights). The new
 * item takes the next order number; after the removal the rest are numbered
 * again from 1.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md
 */

import type { Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomBytes } from 'node:crypto'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	objId,
} from './workflows/governance-fixture.ts'

const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const chair = `${tag}-chair`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
const titles = ['Opening', 'Any other business', 'Closing']
let meetingId = ''
const itemIds: string[] = []

/**
 * Basic-auth headers for an account.
 *
 * @param user The account.
 * @param pass Its password.
 */
function basic(user: string, pass: string): Record<string, string> {
	return {
		Authorization: 'Basic ' + Buffer.from(`${user}:${pass}`).toString('base64'),
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
	}
}

/**
 * A page signed in as the chair, in a context without the suite's admin state.
 *
 * @param browser The browser.
 */
async function signInAsChair(browser: Browser): Promise<Page> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	// A fresh user would meet the walkthrough, the first-time-setup wizard
	// and the support dialog, whose masks intercept every click; mark them
	// as seen, as global-setup.ts does for the administrator.
	await context.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-walkthrough-seen:decidiq', '9999.0.0')
			window.localStorage.setItem('cn-support-dialog-shown:decidiq', '1')
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(
					`cn-setup-wizard-dismissed:decidiq:${v}`,
					'1',
				)
			}
		} catch {
			// Non-fatal: no storage.
		}
	})
	const page = await context.newPage()
	await page.goto(`${BASE}/index.php/login`)
	await page.locator('input[name="user"]').fill(chair)
	await page.locator('input[name="password"]').fill(password)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'))
	return page
}

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const created = await page.request.post(
		`${BASE}/ocs/v2.php/cloud/users?format=json`,
		{
			headers: basic(ADMIN_USER, ADMIN_PASS),
			data: { userid: chair, password },
		},
	)
	expect(created.ok(), await created.text()).toBe(true)
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-board`,
		bodyType: 'operational',
		domain: tag,
	})
	await createObject(page, ledger, 'participant', {
		displayName: `${tag}-chair`,
		role: 'chair',
		nextcloudUserId: chair,
		governanceBody: objId(body),
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag} Monday 11:00`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2027-06-07T09:00:00Z',
		lifecycle: 'opened',
		governanceBody: objId(body),
	})
	meetingId = objId(meeting)
	for (const [index, title] of titles.entries()) {
		const item = await createObject(page, ledger, 'agenda-item', {
			title: `${tag}-${title}`,
			itemType: 'informational',
			orderNumber: index + 1,
			meeting: meetingId,
		})
		itemIds.push(objId(item))
	}
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.request
		.delete(
			`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(chair)}?format=json`,
			{ headers: basic(ADMIN_USER, ADMIN_PASS) },
		)
		.catch(() => undefined)
	await page.close()
})

/**
 * The stored agenda items of the meeting, by title, as the chair reads them.
 *
 * @param page The chair's page.
 */
async function storedOrder(page: Page): Promise<Record<string, number>> {
	const token = await page.evaluate(
		() =>
			(window as unknown as { OC: { requestToken: string } }).OC.requestToken,
	)
	const stored = await page
		.context()
		.request.get(
			`${BASE}/index.php/apps/openregister/api/objects/decidiq/agenda-item?_limit=50&meeting=${meetingId}`,
			{ headers: { requesttoken: token, Accept: 'application/json' } },
		)
	expect(stored.ok(), await stored.text()).toBe(true)
	const results = ((await stored.json()).results ?? []) as Array<
		Record<string, any>
	>
	return Object.fromEntries(
		results
			.filter((item) => String(item.title ?? '').startsWith(`${tag}-`))
			.map((item) => [item.title.slice(tag.length + 1), item.orderNumber]),
	)
}

// @e2e agenda-live-management::req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
// @e2e agenda-live-management::chair-adds-an-item-during-the-meeting
// @e2e agenda-live-management::chair-removes-an-item-with-confirmation
// @e2e agenda-live-management::the-live-agenda-names-who-submitted-an-item
test('a chair who is not an admin adds an item to the opened meeting and removes another after confirming', async ({
	browser,
}) => {
	const page = await signInAsChair(browser)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}/live`)

	await page.getByTestId('add-agenda-item').click()
	const dialog = page.getByTestId('propose-item-dialog')
	await dialog.getByLabel('Title').fill(`${tag}-Parking`)
	await expect(dialog.getByTestId('add-item-placement')).toContainText(
		'as number 4',
	)
	await dialog.getByRole('button', { name: 'Add', exact: true }).click()
	await expect(page.getByText(`${tag}-Parking`).first()).toBeVisible()
	await expect
		.poll(async () => (await storedOrder(page)).Parking)
		.toBe(titles.length + 1)

	// The chair added Parking, so its row names the chair; the fixture's items
	// are the admin's, who is no participant, so they name nobody.
	const row = (title: string) =>
		page.getByRole('listitem').filter({ hasText: `${tag}-${title}` })
	await expect(
		row('Parking').first().getByTestId('agenda-item-submitter'),
	).toHaveText(`by ${tag}-chair`)
	await expect(
		row('Any other business').first().getByTestId('agenda-item-submitter'),
	).toHaveCount(0)

	await page
		.getByRole('button', { name: `Remove ${tag}-Any other business` })
		.click()
	const confirm = page.getByRole('dialog', { name: 'Remove item?' })
	await expect(confirm.getByText('Agenda item 2')).toBeVisible()
	await expect(confirm.getByText('The other items are renumbered.')).toBeVisible()
	await confirm.getByRole('button', { name: 'Remove', exact: true }).click()
	await expect(page.getByText(`${tag}-Any other business`)).toHaveCount(0)
	await expect
		.poll(() => storedOrder(page))
		.toEqual({ Opening: 1, Closing: 2, Parking: 3 })
	await page.context().close()
})
