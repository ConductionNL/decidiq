/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Minutes made and edited in a browser (p2-minutes-and-decisions REQ-ML-002
 * and REQ-ML-009): the secretary adds minutes from the minutes list with a
 * title and the meeting they record, and the stored record starts in draft at
 * version 1 and opens on its own page; she then edits the content of draft
 * minutes, the new text is stored, the version stays where it was, and the
 * edit is in the record's audit trail.
 *
 * Every record carries this run's tag; everything seeded or made here is
 * deleted in afterAll.
 *
 * @spec openspec/specs/p2-minutes-and-decisions/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)
const OBJECTS = `${BASE}/index.php/apps/openregister/api/objects/decidiq/minutes`
const made: string[] = []

test.describe.configure({ mode: 'serial' })
test.setTimeout(240_000)

let meetingTitle = ''
let draftId = ''

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	meetingTitle = `${tag} Raadsvergadering 12 maart`
	await createObject(page, ledger, 'meeting', {
		title: meetingTitle,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2098-03-12T19:00:00Z',
		lifecycle: 'closed',
	})
	const draft = await createObject(page, ledger, 'minutes', {
		title: `${tag} Notulen concept`,
		lifecycle: 'draft',
		version: 1,
		content: 'Opening om 19.30 uur.',
	})
	draftId = idOf(draft)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	for (const id of made) {
		await page.request.delete(`${OBJECTS}/${id}`).catch(() => null)
	}
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Read one minutes record as the signed-in admin.
 *
 * @param page The page.
 * @param id The uuid.
 */
async function stored(page: Page, id: string): Promise<Record<string, any>> {
	const res = await page.request.get(`${OBJECTS}/${id}`)
	expect(res.status(), await res.text()).toBe(200)
	return res.json()
}

// @e2e p2-minutes-and-decisions::successful-creation
test('minutes added with a title and a meeting start in draft at version 1', async ({
	page,
}) => {
	await page.goto(`${BASE}/index.php/apps/decidiq/minutes`, {
		waitUntil: 'domcontentloaded',
	})
	await page.getByRole('button', { name: 'Add Minutes' }).click()
	const dialog = page.getByRole('dialog', { name: 'Create Minutes' })
	await expect(dialog).toBeVisible({ timeout: 60_000 })
	await dialog.locator('#cn-form-title').fill(`${tag} Notulen 12 maart`)
	const meeting = dialog.locator('#cn-form-meeting')
	await meeting.click()
	await meeting.fill(tag)
	const listbox = page.locator(`#${await meeting.getAttribute('aria-controls')}`)
	await listbox
		.getByRole('option')
		.filter({ hasText: meetingTitle })
		.first()
		.click()
	await dialog.getByRole('button', { name: 'Create', exact: true }).click()

	// It opens on its own page.
	await expect(page).toHaveURL(/\/minutes\/[0-9a-f-]{36}$/, { timeout: 60_000 })
	const id = page.url().split('/').pop() as string
	made.push(id)
	await expect(page.getByText(`${tag} Notulen 12 maart`).first()).toBeVisible({
		timeout: 60_000,
	})

	const record = await stored(page, id)
	expect(record.title).toBe(`${tag} Notulen 12 maart`)
	expect(record.lifecycle).toBe('draft')
	expect(Number(record.version)).toBe(1)
	expect(String(record.meeting ?? '')).not.toBe('')
})

// @e2e p2-minutes-and-decisions::edit-content-field
test('editing the content of draft minutes keeps the version and is audited', async ({
	page,
}) => {
	await page.goto(`${BASE}/index.php/apps/decidiq/minutes/${draftId}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByText(`${tag} Notulen concept`).first()).toBeVisible({
		timeout: 60_000,
	})
	await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('#cn-form-content') })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await dialog
		.locator('#cn-form-content')
		.fill('Opening om 19.30 uur. De voorzitter heet iedereen welkom.')
	await dialog.getByRole('button', { name: 'Save', exact: true }).click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })

	const record = await stored(page, draftId)
	expect(record.content).toBe(
		'Opening om 19.30 uur. De voorzitter heet iedereen welkom.',
	)
	expect(Number(record.version)).toBe(1)
	expect(record.lifecycle).toBe('draft')

	// The edit is in the record's audit trail, naming the content field.
	const trail = await page.request.get(`${OBJECTS}/${draftId}/audit-trails`)
	expect(trail.status(), await trail.text()).toBe(200)
	const entries = ((await trail.json()).results ?? []) as Array<
		Record<string, any>
	>
	expect(
		entries.some(
			(entry) =>
				entry.action === 'update'
				&& JSON.stringify(entry.changed ?? {}).includes('content'),
		),
		JSON.stringify(
			entries.map((entry) => [entry.action, Object.keys(entry.changed ?? {})]),
		),
	).toBe(true)
})
