/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a member of the body who is NOT an administrator adds an
 * item to a scheduled meeting from the meeting page's agenda tab, with the
 * member dialog of board DcMeeting, through the guarded route; a proposal
 * shows as "Proposed, waiting for the chair" with its place in the list,
 * never 999; and adding
 * closes once the meeting opened (REQ-BLD-008, members-add-agenda-items).
 * The bug this guards was non-admin only: the tab opened the generic object
 * form and OpenRegister refused the member with a 403.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md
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
const member = `${tag}-member`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`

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

/**
 * Open the meeting page on its agenda tab.
 *
 * @param page      The member's page.
 * @param meetingId The meeting.
 */
async function openAgenda(page: Page, meetingId: string) {
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}`)
	const agenda = page.getByTestId('agenda-tab')
	if (!(await agenda.isVisible())) {
		await page.getByRole('tab', { name: /agenda/i }).first().click()
	}
	await expect(agenda).toBeVisible()
}

/**
 * Add an item with the member dialog and answer the guarded route's response.
 *
 * @param page     The member's page.
 * @param title    The item's title.
 * @param duration The duration in minutes.
 * @param meetingId The meeting.
 */
async function addWithMemberDialog(
	page: Page,
	title: string,
	duration: string,
	meetingId: string,
) {
	await page.getByTestId('agenda-add-item').click()
	const dialog = page.getByTestId('propose-item-dialog')
	await expect(dialog).toBeVisible()
	await dialog.getByLabel('Title').fill(title)
	await dialog.getByLabel('Duration (minutes)').fill(duration)
	const posted = page.waitForResponse(
		(response) =>
			response.url().includes(`/api/agendas/${meetingId}/items`)
			&& response.request().method() === 'POST',
	)
	await dialog.getByRole('button', { name: 'Add', exact: true }).click()
	const response = await posted
	const item = await response.json()
	if (objId(item)) {
		;(ledger.created['agenda-item'] ??= []).push(objId(item))
	}
	return { status: response.status(), item }
}

/**
 * A body with the asked agenda submission, the member as an active member of it, and a meeting in the lifecycle asked.
 *
 * @param page       The admin's page.
 * @param lifecycle  The meeting's lifecycle.
 * @param submission The body's agendaSubmission.
 */
async function meetingOfMemberBody(
	page: Page,
	lifecycle: string,
	submission: string,
) {
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-management team ${submission}`,
		bodyType: 'operational',
		domain: tag,
	})
	await createObject(page, ledger, 'body-governance-configuration', {
		governanceBody: objId(body),
		agendaSubmission: submission,
	})
	const person = await createObject(page, ledger, 'person', {
		name: `${tag}-member`,
		nextcloudUserId: member,
	})
	await createObject(page, ledger, 'membership', {
		role: 'member',
		person: objId(person),
		governanceBody: objId(body),
	})
	await createObject(page, ledger, 'participant', {
		displayName: `${tag}-member`,
		role: 'member',
		nextcloudUserId: member,
		governanceBody: objId(body),
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-Monday 11:00 ${submission}`,
		meetingType: 'regular',
		scheduledDate: '2027-06-07T09:00:00Z',
		meetingMode: 'in-person',
		lifecycle,
		governanceBody: objId(body),
	})
	await createObject(page, ledger, 'agenda-item', {
		title: `${tag}-Opening`,
		itemType: 'informational',
		orderNumber: 1,
		meeting: objId(meeting),
		governanceBody: objId(body),
	})
	return objId(meeting)
}

test.describe.configure({ mode: 'serial' })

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

// @e2e agenda-builder::req-bld-008-s1-a-member-adds-an-item-directly
test('a member who is not an admin adds an item from the meeting page and it joins the agenda', async ({
	browser,
	page: adminPage,
}) => {
	const meetingId = await meetingOfMemberBody(adminPage, 'scheduled', 'direct')
	const page = await signInAsMember(browser)
	await openAgenda(page, meetingId)

	const { status, item } = await addWithMemberDialog(
		page,
		`${tag}-Office lease renewal`,
		'20',
		meetingId,
	)
	expect(status).toBe(201)
	expect(item.submitter).toBe(member)
	expect(item.status ?? null).toBeNull()
	expect(item.orderNumber).toBe(2)
	expect(item.estimatedDuration).toBe(20)
	await expect(page.getByText(`${tag}-Office lease renewal`)).toBeVisible()
	await page.context().close()
})

// @e2e agenda-builder::req-bld-008-s2-a-body-that-reviews-proposals-keeps-the-review
// @e2e agenda-builder::req-bld-008-s7-a-member-sees-where-their-item-stands-on-the-meeting-page
// @e2e agenda-builder::participant-submits-a-proposal
test('a proposal shows as waiting for the chair with its place in the list, never 999', async ({
	browser,
	page: adminPage,
}) => {
	const meetingId = await meetingOfMemberBody(adminPage, 'scheduled', 'proposal')
	const page = await signInAsMember(browser)
	await openAgenda(page, meetingId)

	const { status, item } = await addWithMemberDialog(
		page,
		`${tag}-Home working allowance 2027`,
		'15',
		meetingId,
	)
	expect(status).toBe(201)
	expect(item.status).toBe('proposed')
	await expect(page.getByTestId(`agenda-proposed-${objId(item)}`)).toHaveText(
		'Proposed, waiting for the chair',
	)
	const number = page.getByTestId(`agenda-drag-${objId(item)}`)
	await expect(number).not.toContainText('999')
	// After the opening item, the proposal takes the next place: number 2.
	await expect(number).toHaveText('2')
	await page.context().close()
})

// @e2e agenda-builder::req-bld-008-s3-adding-closes-when-the-meeting-opens
test('adding closes for the member once the meeting opened, in the app and on the server', async ({
	browser,
	page: adminPage,
}) => {
	const meetingId = await meetingOfMemberBody(adminPage, 'opened', 'direct')
	const page = await signInAsMember(browser)
	await openAgenda(page, meetingId)
	await expect(page.getByTestId('agenda-closed')).toBeVisible()
	await expect(page.getByTestId('agenda-add-item')).toBeDisabled()

	const token = await page.evaluate(
		() =>
			(window as unknown as { OC: { requestToken: string } }).OC.requestToken,
	)
	const response = await page.request.post(
		`${BASE}/index.php/apps/decidiq/api/agendas/${meetingId}/items`,
		{
			headers: {
				requesttoken: token,
				Accept: 'application/json',
				'Content-Type': 'application/json',
			},
			data: { title: `${tag}-Late item` },
		},
	)
	expect(response.status()).toBe(403)
	expect((await response.json()).message).toBe(
		'The meeting has started; ask the chair to add the item',
	)
	await page.context().close()
})
