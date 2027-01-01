/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the secretary adds a member with their Nextcloud account
 * and role chair in one place, and that member is recognised as chair of
 * the body (change one-place-for-body-members, REQ-PMB-014, REQ-GBD-014).
 *
 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => o.id ?? o['@self']?.id
const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
// The account search leaves out the signed-in user, so the chair is a user of its own.
const CHAIR = `${tag}-chair`.slice(0, 60)

/**
 * Basic-auth headers for an OCS call.
 *
 * @param user The user.
 * @param pass The password.
 * @return The headers.
 */
function basic(user: string, pass: string): Record<string, string> {
	return {
		Authorization: `Basic ${Buffer.from(`${user}:${pass}`).toString('base64')}`,
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
	}
}

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const created = await page.request.post(
		`${BASE}/ocs/v2.php/cloud/users?format=json`,
		{
			headers: basic(ADMIN_USER, ADMIN_PASS),
			data: {
				userid: CHAIR,
				password: `Dq-${ledger.runId}-Pw1!x`,
				displayName: CHAIR,
			},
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
			`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(CHAIR)}?format=json`,
			{
				headers: basic(ADMIN_USER, ADMIN_PASS),
			},
		)
		.catch(() => undefined)
	await page.close()
})

// @e2e person-and-membership::add-a-member-with-their-account-and-role
test('the secretary adds a chair with their Nextcloud account', async ({ page }) => {
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-board`,
		bodyType: 'operational',
		domain: 'general',
	})

	await page.goto(`${BASE}/index.php/apps/decidiq/governance-bodies/${idOf(body)}`)
	await page.getByRole('tab', { name: 'Members' }).click()
	await page.getByTestId('body-members-add').click()
	const dialog = page.getByTestId('member-add-dialog')
	await dialog.getByTestId('member-add-account').locator('input').fill(CHAIR)
	await page.locator('.vs__dropdown-option', { hasText: CHAIR }).first().click()
	await expect(
		dialog.getByRole('textbox', { name: 'Name', exact: true }),
	).not.toHaveValue('')
	await dialog.getByTestId('member-add-role').locator('input').click()
	await page
		.locator('.vs__dropdown-menu')
		.getByText('Chair', { exact: true })
		.click()
	await dialog.getByTestId('member-add-submit').click()
	await expect(dialog).toBeHidden()

	const row = page
		.getByTestId('body-members-tab')
		.getByRole('row', { name: new RegExp(CHAIR) })
	await expect(row).toBeVisible()

	// One membership, role chair, whose person carries the account.
	const memberships = await page.request.get(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/membership?governanceBody=${idOf(body)}&_limit=10`,
		{ headers: basic(ADMIN_USER, ADMIN_PASS) },
	)
	const rows = ((await memberships.json()).results ?? []).filter(
		(m: any) => m.governanceBody === idOf(body),
	)
	expect(rows).toHaveLength(1)
	expect(rows[0].role).toBe('chair')
	for (const membership of rows) {
		ledger.created.membership = [
			...(ledger.created.membership ?? []),
			idOf(membership),
		]
	}

	const person = await page.request.get(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/person/${rows[0].person}`,
		{ headers: basic(ADMIN_USER, ADMIN_PASS) },
	)
	expect((await person.json()).nextcloudUserId).toBe(CHAIR)

	// The member is recognised as chair: they are in the body's chair scope group.
	await expect
		.poll(async () => {
			const group = await page.request.get(
				`${BASE}/ocs/v2.php/cloud/groups/${encodeURIComponent(`decidesk:body:${idOf(body)}:chair`)}/users?format=json`,
				{ headers: basic(ADMIN_USER, ADMIN_PASS) },
			)
			return group.ok() ? ((await group.json()).ocs?.data?.users ?? []) : []
		})
		.toContain(CHAIR)
})
