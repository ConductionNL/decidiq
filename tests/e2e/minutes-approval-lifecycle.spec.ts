/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the minutes lifecycle of p2-minutes-and-decisions
 * (REQ-ML-002 to REQ-ML-007) driven from the minutes page's Approval
 * workflow block: draft offers only Submit for review with the later stages
 * ahead of it, then submit, approve, sign and publish, each read back after a
 * reload. The stored record is checked after approval (signedBy, approvedAt,
 * version), and every step leaves an entry in the object's audit trail.
 *
 * @spec openspec/specs/p2-minutes-and-decisions/spec.md
 */

import type { Locator, Page } from '@playwright/test'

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

test.describe.configure({ mode: 'serial' })
test.setTimeout(240_000)

let minutesId = ''

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-vergadering`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2098-03-12T19:00:00Z',
		lifecycle: 'closed',
	})
	const minutes = await createObject(page, ledger, 'minutes', {
		title: `${tag}-notulen`,
		lifecycle: 'draft',
		version: 1,
		content: '# Notulen\n\nOpening, mededelingen, sluiting.',
		meeting: idOf(meeting),
	})
	minutesId = idOf(minutes)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Open the minutes page and return its Approval workflow block once the
 * record is in.
 *
 * @param page The admin page
 */
async function approval(page: Page): Promise<Locator> {
	await page.goto(`${BASE}/index.php/apps/decidiq/minutes/${minutesId}`)
	const tab = page.getByTestId('minutes-approval-tab')
	await expect(tab).toBeVisible({ timeout: 60_000 })
	await expect(tab.getByTestId('minutes-approval-actions')).toBeVisible({
		timeout: 60_000,
	})
	return tab
}

/**
 * The stage the lifecycle timeline marks as current.
 *
 * @param tab The Approval workflow block
 */
function currentStage(tab: Locator): Locator {
	return tab
		.getByRole('list', { name: 'Minutes lifecycle' })
		.locator('[aria-current="step"]')
}

/**
 * The stored minutes record and its audit trail length.
 *
 * @param page The admin page
 */
async function stored(
	page: Page,
): Promise<{ record: Record<string, any>; audits: number }> {
	const record = await (await page.request.get(`${OBJECTS}/${minutesId}`)).json()
	const trail = await (
		await page.request.get(`${OBJECTS}/${minutesId}/audit-trails?_limit=1000`)
	).json()
	const rows = Array.isArray(trail) ? trail : (trail.results ?? [])
	return { record, audits: rows.length }
}

/**
 * Take one lifecycle step from the Approval block and check the stage the
 * page shows, after the click and again after a reload, and that the step
 * left an audit trail entry.
 *
 * @param page The admin page
 * @param action The step's action id
 * @param stage The stage label expected after it
 */
async function step(
	page: Page,
	action: string,
	stage: string,
): Promise<Record<string, any>> {
	const before = (await stored(page)).audits
	let tab = await approval(page)
	await tab.getByTestId(`minutes-action-${action}`).click()
	await expect(currentStage(tab)).toContainText(stage, { timeout: 30_000 })
	tab = await approval(page)
	await expect(currentStage(tab)).toContainText(stage)
	const after = await stored(page)
	expect(after.audits, `the ${action} step is in the audit trail`).toBeGreaterThan(
		before,
	)
	return after.record
}

// @e2e p2-minutes-and-decisions::correct-buttons-shown-for-draft-state
test('draft minutes offer only Submit for review, with the later stages ahead', async ({
	page,
}) => {
	const tab = await approval(page)
	await expect(currentStage(tab)).toContainText('Draft')
	const buttons = tab.getByTestId('minutes-approval-actions').getByRole('button')
	await expect(buttons).toHaveCount(1)
	await expect(buttons.first()).toHaveAttribute(
		'data-testid',
		'minutes-action-submit',
	)
	// The later stages are drawn, as stages still to come.
	const timeline = tab.getByRole('list', { name: 'Minutes lifecycle' })
	for (const later of ['In review', 'Approved', 'Signed', 'Published']) {
		const item = timeline.getByRole('listitem').filter({ hasText: later })
		await expect(item).toHaveCount(1)
		await expect(item).not.toHaveAttribute('aria-current', 'step')
	}
})

// @e2e p2-minutes-and-decisions::submit-for-review
test('Submit for review moves the minutes to In review', async ({ page }) => {
	const record = await step(page, 'submit', 'In review')
	expect(record.lifecycle).toBe('review')
})

// @e2e p2-minutes-and-decisions::approve
test('Approve records who approved and when, and raises the version', async ({
	page,
}) => {
	const before = (await stored(page)).record
	const record = await step(page, 'approve', 'Approved')
	expect(record.lifecycle).toBe('approved')
	expect(record.signedBy).toEqual(
		expect.arrayContaining([expect.stringMatching(/admin/i)]),
	)
	expect(String(record.approvedAt ?? '')).not.toBe('')
	expect(Number(record.version)).toBe(Number(before.version ?? 1) + 1)
	const tab = await approval(page)
	await expect(tab.getByText(/Approved at .+ by .*admin/i)).toBeVisible()
})

// @e2e p2-minutes-and-decisions::sign-minutes
test('Sign moves approved minutes to Signed without naming the signer twice', async ({
	page,
}) => {
	const record = await step(page, 'sign', 'Signed')
	expect(record.lifecycle).toBe('signed')
	const admins = (record.signedBy ?? []).filter((name: string) =>
		/admin/i.test(name),
	)
	expect(admins).toHaveLength(1)
})

// @e2e p2-minutes-and-decisions::publish-signed-minutes
test('Publish moves signed minutes to Published', async ({ page }) => {
	const record = await step(page, 'publish', 'Published')
	expect(record.lifecycle).toBe('published')
	const tab = await approval(page)
	await expect(
		tab.getByTestId('minutes-approval-actions').getByRole('button'),
	).toHaveCount(0)
})
