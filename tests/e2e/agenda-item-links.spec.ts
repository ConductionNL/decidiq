/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: an agenda item links to places in this Nextcloud.
 *
 * - REQ-AIL-001-S1: a link saved with the address of this instance is stored
 *   as a path, without scheme and host.
 * - REQ-AIL-004-S1: a member following the live meeting sees the current
 *   item's link, ready to open.
 * - REQ-AIL-005-S1: a member who cannot open the target sees the label marked
 *   "No access".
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
	OR,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const member = `${tag}-member`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
const dashboardPath = '/index.php/apps/dashboard/'
const privatePath = `/index.php/apps/files/?dir=/${tag}-private`
let meetingId = ''
let incidentsItemId = ''
let financeItemId = ''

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
	const incidents = await createObject(page, ledger, 'agenda-item', {
		title: `${tag}-Incidents`,
		itemType: 'informational',
		orderNumber: 1,
		meeting: meetingId,
		links: [
			{ label: 'Incidents dashboard', path: dashboardPath, newTab: false },
		],
	})
	incidentsItemId = objId(incidents)
	const finance = await createObject(page, ledger, 'agenda-item', {
		title: `${tag}-Finance`,
		itemType: 'informational',
		orderNumber: 2,
		meeting: meetingId,
		links: [{ label: 'Finance dashboard', path: privatePath, newTab: false }],
	})
	financeItemId = objId(finance)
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

/**
 * Point the live meeting at an agenda item, as the chair does.
 *
 * @param page An admin page.
 * @param itemId The item that becomes the current one.
 */
async function setCurrentItem(page: Page, itemId: string): Promise<void> {
	const saved = await page.request.patch(`${OR}/meeting/${meetingId}`, {
		headers: await writeHeaders(page),
		data: { currentAgendaItem: itemId },
	})
	expect(saved.ok(), await saved.text()).toBe(true)
}

// @e2e agenda-item-links::req-ail-001-s1-the-secretary-picks-a-dashboard-for-a-standing-item
test('a link saved with this instance address is stored as a path', async ({
	browser,
}) => {
	const page = await browser.newPage()
	const saved = await page.request.patch(`${OR}/agenda-item/${incidentsItemId}`, {
		headers: await writeHeaders(page),
		data: {
			links: [
				{
					label: 'Incidents dashboard',
					path: `${BASE}${dashboardPath}`,
					newTab: false,
				},
			],
		},
	})
	expect(saved.ok(), await saved.text()).toBe(true)
	const stored = await getObject(page, 'agenda-item', incidentsItemId)
	const links = stored?.links as Array<{ label: string; path: string }>
	expect(links).toHaveLength(1)
	expect(links[0].label).toBe('Incidents dashboard')
	expect(links[0].path).toBe(dashboardPath)
	expect(links[0].path).not.toContain('http')
	await page.close()
})

// @e2e agenda-item-links::req-ail-004-s1-members-open-the-dashboard-during-the-discussion
test('a member following the live meeting sees the current item link', async ({
	browser,
}) => {
	const admin = await browser.newPage()
	await setCurrentItem(admin, incidentsItemId)
	await admin.close()

	const page = await signInAsMember(browser)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}/live`)
	const links = page.getByTestId('agenda-item-place-links')
	await expect(links).toBeVisible()
	await expect(links.getByText('Incidents dashboard')).toBeVisible()
	await page.context().close()
})

// @e2e agenda-item-links::req-ail-005-s1-a-member-without-access-sees-the-label-only
test('a member who cannot open the target sees the label marked No access', async ({
	browser,
}) => {
	const admin = await browser.newPage()
	await setCurrentItem(admin, financeItemId)
	await admin.close()

	const page = await signInAsMember(browser)
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}/live`)
	const links = page.getByTestId('agenda-item-place-links')
	await expect(links.getByText('Finance dashboard')).toBeVisible()
	await expect(links.getByText('No access')).toBeVisible()
	await page.context().close()
})
