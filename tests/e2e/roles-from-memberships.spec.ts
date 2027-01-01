/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a chair who is not an admin, whose body has memberships only
 * and no participant rows, holds the chair role in the body's meetings and adds
 * an agenda item; a former chair and the chair of another body hold no role
 * there (change one-place-for-body-members, REQ-GBD-014, story #3742).
 *
 * @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships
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
const formerChair = `${tag}-former`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
let bodyId = ''
let meetingId = ''
let otherMeetingId = ''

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
 * A page signed in as the account, in a context without the suite's admin state.
 *
 * @param browser The browser.
 * @param user    The account.
 */
async function signInAs(browser: Browser, user: string): Promise<Page> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await page.goto(`${BASE}/index.php/login`)
	await page.locator('input[name="user"]').fill(user)
	await page.locator('input[name="password"]').fill(password)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'))
	return page
}

/**
 * The signed-in page's request headers for a write.
 *
 * @param page The signed-in page.
 */
async function sessionHeaders(page: Page): Promise<Record<string, string>> {
	const token = await page.evaluate(
		() =>
			(window as unknown as { OC: { requestToken: string } }).OC.requestToken,
	)
	return { requesttoken: token, Accept: 'application/json' }
}

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	for (const user of [chair, formerChair]) {
		const created = await page.request.post(
			`${BASE}/ocs/v2.php/cloud/users?format=json`,
			{
				headers: basic(ADMIN_USER, ADMIN_PASS),
				data: { userid: user, password },
			},
		)
		expect(created.ok(), await created.text()).toBe(true)
	}

	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-mt`,
		bodyType: 'operational',
		domain: tag,
	})
	bodyId = objId(body)
	const other = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-other`,
		bodyType: 'operational',
		domain: tag,
	})
	const chairPerson = await createObject(page, ledger, 'person', {
		name: `${tag} Chair`,
		nextcloudUserId: chair,
	})
	const formerPerson = await createObject(page, ledger, 'person', {
		name: `${tag} Former chair`,
		nextcloudUserId: formerChair,
	})
	await createObject(page, ledger, 'membership', {
		role: 'chair',
		person: objId(chairPerson),
		governanceBody: bodyId,
	})
	await createObject(page, ledger, 'membership', {
		role: 'chair',
		person: objId(formerPerson),
		governanceBody: bodyId,
		startDate: '2000-01-01',
		endDate: '2001-12-31',
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag} MT Monday`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2027-06-07T09:00:00Z',
		lifecycle: 'scheduled',
		governanceBody: bodyId,
	})
	meetingId = objId(meeting)
	const otherMeeting = await createObject(page, ledger, 'meeting', {
		title: `${tag} other meeting`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2027-06-08T09:00:00Z',
		lifecycle: 'scheduled',
		governanceBody: objId(other),
	})
	otherMeetingId = objId(otherMeeting)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	for (const user of [chair, formerChair]) {
		await page.request
			.delete(
				`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(user)}?format=json`,
				{ headers: basic(ADMIN_USER, ADMIN_PASS) },
			)
			.catch(() => undefined)
	}
	await page.close()
})

// @e2e governance-bodies::a-chair-with-only-a-membership-runs-the-meeting
// @e2e governance-bodies::roles-and-electorate-come-from-the-same-source
test('a chair with only a membership runs the meeting and adds an agenda item', async ({
	browser,
}) => {
	const page = await signInAs(browser, chair)
	const myRoles = page.waitForResponse((response) =>
		response.url().includes(`/api/meetings/${meetingId}/my-roles`),
	)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}`)
	const roles = await myRoles
	expect(roles.status()).toBe(200)
	expect(await roles.json()).toMatchObject({ chair: true, admin: false })

	const tab = page.getByTestId('agenda-tab')
	if (!(await tab.isVisible())) {
		await page.getByRole('tab', { name: /agenda/i }).first().click()
	}
	await expect(page.getByTestId('agenda-add-item')).toBeVisible()

	const headers = await sessionHeaders(page)
	const slots = await page.request.get(
		`${BASE}/index.php/apps/decidiq/api/meetings/${meetingId}/speaking-slots`,
		{ headers },
	)
	expect(slots.status()).toBe(200)

	// The payload the Agenda tab sends: the meeting and the meeting's body.
	const created = await page.request.post(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/agenda-item`,
		{
			headers,
			data: {
				title: `${tag} item from the chair`,
				itemType: 'discussion',
				orderNumber: 1,
				meeting: meetingId,
				governanceBody: bodyId,
			},
		},
	)
	expect(created.status(), await created.text()).toBeLessThan(300)
	const item = await created.json()
	ledger.created['agenda-item'] = [...(ledger.created['agenda-item'] ?? []), objId(item)]
	expect(item.governanceBody).toBe(bodyId)
	await page.context().close()
})

// @e2e governance-bodies::an-agenda-item-cannot-be-put-in-another-bodys-meeting
test('the chair cannot put an item in another body\'s meeting', async ({
	browser,
}) => {
	const page = await signInAs(browser, chair)
	const roles = await page.request.get(
		`${BASE}/index.php/apps/decidiq/api/meetings/${otherMeetingId}/my-roles`,
	)
	expect((await roles.json()).chair).toBe(false)

	const refused = await page.request.post(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/agenda-item`,
		{
			headers: await sessionHeaders(page),
			data: {
				title: `${tag} spoofed item`,
				itemType: 'discussion',
				orderNumber: 1,
				meeting: otherMeetingId,
				governanceBody: bodyId,
			},
		},
	)
	expect(refused.status()).toBeGreaterThanOrEqual(400)
	expect(refused.status()).toBeLessThan(500)
	await page.context().close()
})

// @e2e governance-bodies::an-ended-term-or-another-body-gives-no-role
test('a chair whose term has ended holds no role and cannot add an item', async ({
	browser,
}) => {
	const page = await signInAs(browser, formerChair)
	const roles = await page.request.get(
		`${BASE}/index.php/apps/decidiq/api/meetings/${meetingId}/my-roles`,
	)
	expect((await roles.json()).chair).toBe(false)

	const headers = await sessionHeaders(page)
	const slots = await page.request.get(
		`${BASE}/index.php/apps/decidiq/api/meetings/${meetingId}/speaking-slots`,
		{ headers },
	)
	expect(slots.status()).toBe(403)

	const refused = await page.request.post(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/agenda-item`,
		{
			headers,
			data: {
				title: `${tag} item from the former chair`,
				itemType: 'discussion',
				orderNumber: 2,
				meeting: meetingId,
				governanceBody: bodyId,
			},
		},
	)
	expect(refused.status()).toBe(403)
	await page.context().close()
})
