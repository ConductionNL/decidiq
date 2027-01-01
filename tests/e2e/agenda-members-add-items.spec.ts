/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a member of the body adds an item to a scheduled meeting
 * from the agenda tab, and adding closes once the meeting opened
 * (REQ-BLD-008, members-add-agenda-items). The signed-in user is made an
 * active member of a body whose agendaSubmission is direct.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => o.id ?? o['@self']?.id

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * A body with direct submission, the signed-in admin as its member, and a meeting in the lifecycle asked.
 *
 * @param page      The page.
 * @param lifecycle The meeting's lifecycle.
 */
async function meetingOfMyBody(page: Page, lifecycle: string) {
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-management team`,
		bodyType: 'operational',
		domain: tag,
	})
	await createObject(page, ledger, 'body-governance-configuration', {
		governanceBody: idOf(body),
		agendaSubmission: 'direct',
	})
	const person = await createObject(page, ledger, 'person', {
		name: `${tag}-admin`,
		nextcloudUserId: 'admin',
	})
	await createObject(page, ledger, 'membership', {
		role: 'member',
		person: idOf(person),
		governanceBody: idOf(body),
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-Monday 11:00`,
		meetingType: 'regular',
		scheduledDate: '2027-06-07T09:00:00Z',
		meetingMode: 'in-person',
		lifecycle,
		governanceBody: idOf(body),
	})
	await createObject(page, ledger, 'agenda-item', {
		title: `${tag}-Opening`,
		itemType: 'informational',
		orderNumber: 1,
		meeting: idOf(meeting),
	})
	return meeting
}

// @e2e agenda-builder::req-bld-008-s1-a-member-adds-an-item-directly
test('a member adds an item to the scheduled meeting and it joins the agenda', async ({
	page,
}) => {
	const meeting = await meetingOfMyBody(page, 'scheduled')
	const response = await page.request.post(
		`${BASE}/index.php/apps/decidiq/api/agendas/${idOf(meeting)}/items`,
		{
			headers: await writeHeaders(page),
			data: { title: `${tag}-Office lease renewal` },
		},
	)
	expect(response.status()).toBe(201)
	const item = await response.json()
	expect(item.submitter).toBe('admin')
	expect(item.status ?? null).toBeNull()
	;(ledger.created['agenda-item'] ??= []).push(idOf(item))

	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${idOf(meeting)}/live`)
	await expect(page.getByTestId('add-agenda-item')).toBeVisible()
	// The item joins the agenda after the last item: it is number 2.
	await expect(
		page.getByText(`2. ${tag}-Office lease renewal`, { exact: true }),
	).toBeVisible()
})

// @e2e agenda-builder::req-bld-008-s3-adding-closes-when-the-meeting-opens
test('adding closes once the meeting opened, in the app and on the server', async ({
	page,
}) => {
	const meeting = await meetingOfMyBody(page, 'opened')
	const response = await page.request.post(
		`${BASE}/index.php/apps/decidiq/api/agendas/${idOf(meeting)}/items`,
		{
			headers: await writeHeaders(page),
			data: { title: `${tag}-Late item` },
		},
	)
	expect(response.status()).toBe(403)
	expect((await response.json()).message).toBe(
		'The meeting has started; ask the chair to add the item',
	)

	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${idOf(meeting)}/live`)
	await expect(page.getByTestId('add-agenda-item')).toHaveCount(0)
})
