/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a member of a body who is not an administrator adds a
 * decision (decision-management, story decidiq#3648). The account sends what
 * the "Add Decision" form sends for a new decision, which leaves the
 * publication fields out, and the decision is created in draft. The same
 * account naming `isPublished` or `publishedAt` is refused with a 403.
 *
 * @spec openspec/specs/decision-management/spec.md
 */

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
const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const member = `${tag}-lid`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
let bodyId = ''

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
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag} Gemeenteraad`,
		bodyType: 'legislative',
		domain: 'municipality',
	})
	bodyId = objId(body)
	await createObject(page, ledger, 'participant', {
		displayName: `${tag} Raadslid`,
		role: 'member',
		nextcloudUserId: member,
		governanceBody: bodyId,
	})
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.request
		.delete(
			`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(member)}?format=json`,
			{
				headers: basic(ADMIN_USER, ADMIN_PASS),
			},
		)
		.catch(() => undefined)
	await page.close()
})

test('a member who is not an administrator creates a decision in draft', async ({
	playwright,
}) => {
	const request = await playwright.request.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const response = await request.post(`${OR}/decision`, {
		headers: basic(member, password),
		data: {
			decisionType: 'motion',
			title: `${tag} Verzoek per mail`,
			text: 'Een verzoek dat per mail binnenkwam.',
			governanceBody: bodyId,
		},
	})
	expect(response.status(), await response.text()).toBeLessThan(300)
	const created = await response.json()
	;(ledger.created.decision ??= []).push(objId(created))
	expect(created.lifecycle).toBe('draft')
	await request.dispose()
})

test('the same member naming a publication field is refused', async ({
	playwright,
}) => {
	const request = await playwright.request.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const response = await request.post(`${OR}/decision`, {
		headers: basic(member, password),
		data: {
			decisionType: 'motion',
			title: `${tag} Zelf gepubliceerd`,
			text: 'Een verzoek dat zichzelf publiceert.',
			governanceBody: bodyId,
			isPublished: 'public',
		},
	})
	expect(response.status(), await response.text()).toBe(403)
	await request.dispose()
})
