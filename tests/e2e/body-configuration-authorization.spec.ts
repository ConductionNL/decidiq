/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: only a body's chair, secretary or an administrator can
 * change its governance configuration. An ordinary member reads it, but the
 * object API answers 403 when they change it, and the row stays as it was.
 *
 * @spec openspec/specs/generic-body-configuration/spec.md
 */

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
} from './workflows/governance-fixture.ts'

const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const member = `${tag}-member`.slice(0, 60)
const chair = `${tag}-chair`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
let bodyId = ''
let configurationId = ''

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
		'Content-Type': 'application/json',
	}
}

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	for (const userid of [member, chair]) {
		const created = await page.request.post(
			`${BASE}/ocs/v2.php/cloud/users?format=json`,
			{ headers: basic(ADMIN_USER, ADMIN_PASS), data: { userid, password } },
		)
		expect(created.ok(), await created.text()).toBe(true)
	}
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-board`,
		bodyType: 'operational',
		domain: tag,
	})
	bodyId = objId(body)
	await createObject(page, ledger, 'participant', {
		displayName: `${tag}-member`,
		role: 'member',
		nextcloudUserId: member,
		governanceBody: bodyId,
	})
	await createObject(page, ledger, 'participant', {
		displayName: `${tag}-chair`,
		role: 'chair',
		nextcloudUserId: chair,
		governanceBody: bodyId,
	})
	const configuration = await createObject(
		page,
		ledger,
		'body-governance-configuration',
		{ governanceBody: bodyId, agendaSubmission: 'proposal' },
	)
	configurationId = objId(configuration)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	for (const userid of [member, chair]) {
		await page.request
			.delete(`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(userid)}?format=json`, {
				headers: basic(ADMIN_USER, ADMIN_PASS),
			})
			.catch(() => undefined)
	}
	await page.close()
})

// @e2e generic-body-configuration::a-member-cannot-change-the-configuration
test('a member cannot change, create or delete a body configuration', async ({
	request,
}) => {
	const headers = basic(member, password)
	const changed = await request.patch(`${OR}/body-governance-configuration/${configurationId}`, {
		headers,
		data: { agendaSubmission: 'direct' },
	})
	expect(changed.status(), await changed.text()).toBe(403)
	const removed = await request.delete(`${OR}/body-governance-configuration/${configurationId}`, { headers })
	expect(removed.status(), await removed.text()).toBe(403)
	const another = await request.post(`${OR}/body-governance-configuration`, {
		headers,
		data: { governanceBody: bodyId, agendaSubmission: 'direct' },
	})
	expect(another.status(), await another.text()).toBe(403)

	const admin = await request.get(`${OR}/body-governance-configuration/${configurationId}`, {
		headers: basic(ADMIN_USER, ADMIN_PASS),
	})
	expect((await admin.json()).agendaSubmission).toBe('proposal')
})

// @e2e generic-body-configuration::the-chair-or-secretary-changes-the-configuration
test('the chair changes the configuration', async ({ request, browser }) => {
	const changed = await request.patch(`${OR}/body-governance-configuration/${configurationId}`, {
		headers: basic(chair, password),
		data: { agendaSubmission: 'direct' },
	})
	expect(changed.ok(), await changed.text()).toBe(true)
	const admin = await browser.newPage()
	expect((await getObject(admin, 'body-governance-configuration', configurationId))?.agendaSubmission).toBe('direct')
	await admin.close()
})

// @e2e generic-body-configuration::members-still-read-the-configuration
test('a member still reads the configuration', async ({ request }) => {
	const read = await request.get(`${OR}/body-governance-configuration/${configurationId}`, {
		headers: basic(member, password),
	})
	expect(read.ok(), await read.text()).toBe(true)
})
