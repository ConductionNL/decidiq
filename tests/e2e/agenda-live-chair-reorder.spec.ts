/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a chair who is not an admin reorders the agenda of a meeting
 * in session. PUT /api/agendas/{id}/reorder answers 200, not 500, for items
 * that other users created, and the new order is stored (REQ-LIV-001,
 * live-agenda-chair-rights).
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
const titles = ['Opening', 'Budget', 'Any other business']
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

// @e2e agenda-live-management::req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
// @e2e agenda-live-management::chair-reorders-the-live-agenda
test('a chair who is not an admin reorders the agenda of an opened meeting', async ({
	browser,
}) => {
	const page = await signInAsChair(browser)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}/live`)
	const token = await page.evaluate(
		() =>
			(window as unknown as { OC: { requestToken: string } }).OC.requestToken,
	)

	const reversed = [...itemIds].reverse()
	const response = await page.request.put(
		`${BASE}/index.php/apps/decidiq/api/agendas/${meetingId}/reorder`,
		{
			headers: { requesttoken: token, Accept: 'application/json' },
			data: { ids: reversed },
		},
	)
	expect(response.status(), await response.text()).toBe(200)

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
	const orderOf = (id: string) =>
		results.find((item) => (item.id ?? item['@self']?.id) === id)?.orderNumber
	expect(reversed.map(orderOf)).toEqual([1, 2, 3])

	await page.reload()
	const tops: number[] = []
	for (const title of [...titles].reverse()) {
		const box = await page
			.getByText(`${tag}-${title}`)
			.first()
			.boundingBox()
		expect(box, `${title} is shown on the live agenda`).not.toBeNull()
		tops.push(box!.y)
	}
	expect(tops, 'the live agenda shows the items in the new order').toEqual(
		[...tops].sort((a, b) => a - b),
	)
	await page.context().close()
})
