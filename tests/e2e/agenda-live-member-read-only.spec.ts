/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: an ordinary member of a meeting in session sees the live
 * agenda read-only. There is no "Add agenda item" or remove button (the live
 * view gives only the chair the agenda builder), and the server refuses a
 * reorder with 403 and keeps the order
 * (REQ-LIV-001, live-agenda-chair-rights).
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
	getObject,
	newLedger,
	objId,
} from './workflows/governance-fixture.ts'

const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const member = `${tag}-member`.slice(0, 60)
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
 * A page signed in as the member, in a context without the suite's admin state.
 *
 * @param browser The browser.
 */
async function signInAsMember(browser: Browser): Promise<Page> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await page.goto(`${BASE}/index.php/login`)
	await page.locator('input[name="user"]').fill(member)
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
			data: { userid: member, password },
		},
	)
	expect(created.ok(), await created.text()).toBe(true)
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-board`,
		bodyType: 'operational',
		domain: tag,
	})
	await createObject(page, ledger, 'participant', {
		displayName: `${tag}-member`,
		role: 'member',
		nextcloudUserId: member,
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
			`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(member)}?format=json`,
			{ headers: basic(ADMIN_USER, ADMIN_PASS) },
		)
		.catch(() => undefined)
	await page.close()
})

// @e2e agenda-live-management::req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
// @e2e agenda-live-management::non-chair-cannot-amend-the-agenda-during-the-meeting
test('a member sees the agenda of an opened meeting read-only and cannot change it', async ({
	browser,
}) => {
	const page = await signInAsMember(browser)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}/live`)
	await expect(page.getByText(`${tag}-${titles[0]}`).first()).toBeVisible()
	await expect(page.getByTestId('add-agenda-item')).toHaveCount(0)
	await expect(page.getByTestId('remove-agenda-item')).toHaveCount(0)

	const token = await page.evaluate(
		() =>
			(window as unknown as { OC: { requestToken: string } }).OC.requestToken,
	)
	const headers = { requesttoken: token, Accept: 'application/json' }
	const api = `${BASE}/index.php/apps/decidiq/api/agendas/${meetingId}`
	const refused = [
		[
			'add',
			await page.request.post(`${api}/items`, {
				headers,
				data: { title: `${tag}-Added by a member` },
			}),
		],
		[
			'edit',
			await page.request.patch(`${api}/items/${itemIds[1]}`, {
				headers,
				data: { title: `${tag}-Edited by a member` },
			}),
		],
		[
			'remove',
			await page.request.delete(`${api}/items/${itemIds[2]}`, { headers }),
		],
		[
			'reorder',
			await page.request.put(`${api}/reorder`, {
				headers,
				data: { ids: [...itemIds].reverse() },
			}),
		],
	] as const
	for (const [action, response] of refused) {
		expect(response.status(), `${action}: ${await response.text()}`).toBe(403)
	}
	await page.context().close()

	// The refused changes store nothing: every item is still there, with its
	// title and its order number.
	const admin = await browser.newPage()
	for (const [index, id] of itemIds.entries()) {
		const item = await getObject(admin, 'agenda-item', id)
		expect(item?.title).toBe(`${tag}-${titles[index]}`)
		expect(item?.orderNumber).toBe(index + 1)
	}
	await admin.close()
})
