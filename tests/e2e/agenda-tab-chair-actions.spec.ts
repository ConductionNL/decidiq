/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a chair who is not an admin sees "Publish agenda" and
 * "Open live meeting" on the meeting's agenda tab. The tab asks
 * GET /api/meetings/{id}/my-roles, which answers 412 when the request
 * carries no request token (story decidiq#3645).
 *
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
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
let meetingId = ''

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
		name: `${tag}-raad`,
		bodyType: 'legislative',
		domain: 'municipality',
	})
	await createObject(page, ledger, 'participant', {
		displayName: `${tag}-chair`,
		role: 'chair',
		nextcloudUserId: chair,
		governanceBody: objId(body),
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag} Raadsvergadering`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2026-12-10T19:30:00Z',
		lifecycle: 'scheduled',
		governanceBody: objId(body),
	})
	meetingId = objId(meeting)
	await createObject(page, ledger, 'agenda-item', {
		title: `${tag} Opening`,
		orderNumber: 1,
		meeting: meetingId,
	})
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

// @e2e agenda-management::the-chair-sees-the-chair-actions
test('a chair who is not an admin sees the chair actions on the agenda tab', async ({
	browser,
}) => {
	const page = await signInAsChair(browser)
	const myRoles = page.waitForResponse((response) =>
		response.url().includes(`/api/meetings/${meetingId}/my-roles`),
	)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}`)
	const tab = page.getByTestId('agenda-tab')
	if (!(await tab.isVisible())) {
		await page
			.getByRole('tab', { name: /agenda/i })
			.first()
			.click()
	}
	expect((await myRoles).status()).toBe(200)
	await expect(page.getByTestId('agenda-publish')).toBeVisible()
	await expect(page.getByTestId('agenda-open-live')).toBeVisible()
	await page.context().close()
})
