/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a member who is not an admin opens a meeting whose agenda
 * item links to a folder only the admin can read. The link was pasted from
 * the Files address bar, so the server stores it as `/f/<id>`; the Agenda tab
 * resolves it as the member and marks it "No access", and the item page shows
 * the link without any editing control (REQ-AIL-001, REQ-AIL-004,
 * REQ-AIL-005, REQ-AIL-008).
 *
 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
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
const folder = `${tag}-admin-only`
const label = 'Admin folder'
let meetingId = ''
let itemId = ''
let fileId = ''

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
	await signIn(page, member, password)
	return page
}

/**
 * Sign a page in through the login form.
 *
 * @param page The page.
 * @param user The account.
 * @param pass Its password.
 */
async function signIn(page: Page, user: string, pass: string): Promise<void> {
	await page.goto(`${BASE}/index.php/login`)
	await page.locator('input[name="user"]').fill(user)
	await page.locator('input[name="password"]').fill(pass)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'))
}

/**
 * Create a folder in the admin's files and answer its file id.
 *
 * @param page A page for the requests.
 */
async function adminFolderId(page: Page): Promise<string> {
	const dav = `${BASE}/remote.php/dav/files/${encodeURIComponent(ADMIN_USER)}/${encodeURIComponent(folder)}`
	const made = await page.request.fetch(dav, { method: 'MKCOL', headers: basic(ADMIN_USER, ADMIN_PASS) })
	expect(made.status(), await made.text()).toBe(201)
	const found = await page.request.fetch(dav, {
		method: 'PROPFIND',
		headers: { ...basic(ADMIN_USER, ADMIN_PASS), Depth: '0', 'Content-Type': 'application/xml' },
		data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
	})
	const id = /<oc:fileid>(\d+)<\/oc:fileid>/.exec(await found.text())?.[1] ?? ''
	expect(id).not.toBe('')
	return id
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
	fileId = await adminFolderId(page)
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
		lifecycle: 'scheduled',
		governanceBody: objId(body),
	})
	meetingId = objId(meeting)
	const item = await createObject(page, ledger, 'agenda-item', {
		title: `${tag}-Incidents`,
		itemType: 'discussion',
		orderNumber: 1,
		meeting: meetingId,
		links: [
			{ label, path: `/apps/files/files/${fileId}?dir=/${folder}`, newTab: false },
		],
	})
	itemId = objId(item)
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
	await page.request
		.fetch(`${BASE}/remote.php/dav/files/${encodeURIComponent(ADMIN_USER)}/${encodeURIComponent(folder)}`, {
			method: 'DELETE',
			headers: basic(ADMIN_USER, ADMIN_PASS),
		})
		.catch(() => undefined)
	await page.close()
})

// @e2e agenda-item-links::req-ail-002-s1-a-pasted-address-of-this-nextcloud-is-accepted-and-normalised
// @e2e agenda-item-links::req-ail-001-s4-a-link-copied-from-the-files-address-bar-is-stored-in-its-short-form
test('a link copied from the Files address bar is stored as /f/<id>', async ({ page }) => {
	const stored = await getObject(page, 'agenda-item', itemId)
	expect(stored.links).toEqual([{ label, path: `/f/${fileId}`, newTab: false }])
})

// @e2e agenda-item-links::req-ail-005-s1-a-member-without-access-sees-the-label-only
// @e2e agenda-item-links::req-ail-004-s1-members-open-the-dashboard-during-the-discussion
test('a member who is not an admin sees the link marked No access on the Agenda tab', async ({
	browser,
}) => {
	const page = await signInAsMember(browser)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}`)
	const tab = page.getByTestId('agenda-tab')
	if (!(await tab.isVisible())) {
		await page.getByRole('tab', { name: /agenda/i }).first().click()
	}
	const links = page.getByTestId(`agenda-item-links-${itemId}`)
	await expect(links.getByText(label)).toBeVisible()
	await expect(links.getByTestId('cn-place-links-no-access')).toHaveText('No access')
	const href = await links.locator('a.cn-place-links__link').getAttribute('href')
	expect(href).toMatch(new RegExp(`/f/${fileId}$`))
	expect(href).not.toContain('/apps/decidiq/')
	await page.context().close()
})

// @e2e agenda-item-links::req-ail-008-s2-another-member-cannot-change-the-links
// @e2e agenda-item-links::req-ail-008-s4-a-reader-sees-the-links-without-editing-controls
test('a member who may not edit the item sees its links without editing controls', async ({
	browser,
}) => {
	const page = await signInAsMember(browser)
	await page.goto(`${BASE}/index.php/apps/decidiq/agenda-items/${itemId}`)
	const widget = page.getByTestId('agenda-item-links-tab')
	await expect(widget.getByText(label)).toBeVisible()
	await expect(widget.getByTestId('cn-place-links-no-access')).toHaveText('No access')
	await expect(widget.getByTestId('cn-place-links-pick')).toHaveCount(0)
	await expect(widget.getByTestId('cn-place-links-remove')).toHaveCount(0)
	await expect(widget.getByRole('textbox')).toHaveCount(0)
	await page.context().close()
})

// @e2e agenda-item-links::req-ail-005-s3-another-user-in-the-same-browser-gets-their-own-answer
test('a member signing in after the admin in the same browser never sees what the admin resolved', async ({
	browser,
}) => {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await signIn(page, ADMIN_USER, ADMIN_PASS)
	await page.goto(`${BASE}/index.php/apps/decidiq/agenda-items/${itemId}`)
	const widget = page.getByTestId('agenda-item-links-tab')
	await expect(widget.getByTestId('cn-place-links-item')).toHaveCount(1)
	await expect(widget.getByTestId('cn-place-links-no-access')).toHaveCount(0)

	const token = await page.evaluate(
		() => (window as unknown as { OC: { requestToken: string } }).OC.requestToken,
	)
	await page.goto(`${BASE}/index.php/logout?requesttoken=${encodeURIComponent(token)}`)
	await signIn(page, member, password)
	await page.goto(`${BASE}/index.php/apps/decidiq/agenda-items/${itemId}`)
	await expect(widget.getByText(label)).toBeVisible()
	await expect(widget.getByTestId('cn-place-links-no-access')).toHaveText('No access')
	await expect(widget.getByText(folder)).toHaveCount(0)
	await context.close()
})

