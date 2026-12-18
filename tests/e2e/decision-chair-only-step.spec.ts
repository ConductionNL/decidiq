/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * A chair-only step in a browser (decision-management, the walked process):
 * on a decision in deliberation whose meeting is chaired by someone else, the
 * signed-in member sees Open voting marked chair only, chooses it, and the
 * page shows the server's refusal while the decision stays in deliberation.
 *
 * The chair is a participant record for a fictitious account, so the signed-in
 * admin is a member of the body but not its chair. Everything carries this
 * run's tag and is deleted in afterAll.
 *
 * @spec openspec/specs/decision-management/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupAll,
	createObject,
	getObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)
const title = `${tag} Motie meer groen in de wijk`
let decisionId = ''

/**
 * Scroll the detail page down until a lazily mounted block is there: the
 * grid mounts a widget only once it comes into view.
 *
 * @param page The page.
 * @param block The block.
 */
async function scrollUntil(page: Page, block: Locator): Promise<void> {
	await page.mouse.move(700, 400)
	for (let i = 0; i < 60 && (await block.count()) === 0; i++) {
		await page.mouse.wheel(0, 400)
		await page.waitForTimeout(250)
	}
	await block.scrollIntoViewIfNeeded()
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(240_000)

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag} Gemeenteraad`,
		bodyType: 'legislative',
		domain: 'municipality',
	})
	const chair = await createObject(page, ledger, 'participant', {
		displayName: `${tag} Voorzitter`,
		role: 'chair',
		governanceBody: idOf(body),
		nextcloudUserId: `${tag}-voorzitter`,
	})
	await createObject(page, ledger, 'participant', {
		displayName: `${tag} Raadslid`,
		role: 'member',
		governanceBody: idOf(body),
		nextcloudUserId: 'admin',
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag} Raadsvergadering`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: '2026-09-01T10:00:00Z',
		governanceBody: idOf(body),
		chair: idOf(chair),
	})
	const decision = await createObject(page, ledger, 'decision', {
		decisionType: 'motion',
		title,
		text: 'De raad verzoekt het college meer groen in de wijk te planten.',
		meeting: idOf(meeting),
		lifecycle: 'deliberating',
	})
	decisionId = idOf(decision)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e decision-management::a-member-tries-a-chair-only-step
test('a member who is not the chair chooses Open voting and reads the refusal', async ({
	page,
}) => {
	await page.goto(`/index.php/apps/decidiq/decisions/${decisionId}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByText(title).first()).toBeVisible({ timeout: 60_000 })
	const open = page.getByTestId('lifecycle-action-openVoting')
	await scrollUntil(page, open)
	await expect(open).toBeVisible({ timeout: 60_000 })
	await expect(open).toContainText('Open voting')
	await expect(open).toContainText('chair only')

	await open.click()
	const refusal = page.locator('[title="Transition rejected"]')
	await expect(refusal).toBeVisible({ timeout: 30_000 })
	await expect(refusal).toHaveClass(/notecard--error/)
	await expect(refusal).toContainText(
		'Only the meeting chair may perform this transition.',
	)

	// The server kept it in deliberation.
	const stored = await getObject(page, 'decision', decisionId)
	expect(stored?.lifecycle).toBe('deliberating')
})
