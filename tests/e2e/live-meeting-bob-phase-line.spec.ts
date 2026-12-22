/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The BOB phase line of the active item on the live meeting screen, in a
 * browser (agenda-live-management REQ-LIV-002): the item's phase is the one
 * marked current, and the chair's Next phase moves the mark.
 *
 * The line once marked no stage at all: LiveMeeting bound an index to
 * CnTimelineStages' non-existent `current` prop instead of a stage id to
 * `currentStage`. Both tests fail on that code.
 *
 * The phase is the declared `phase` property (REQ-LIV-010); older scenario
 * text says `status`, which the agenda-item schema never declared.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON. A line where every stage
 * is current, or none, would pass a single aria-current read; so each test
 * also asserts exactly one stage carries the mark.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	OR,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

test.describe.configure({ mode: 'serial' })
test.setTimeout(240_000)

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * A meeting with the given agenda items, in order.
 *
 * @param page The page.
 * @param name A suffix for the meeting title.
 * @param items The items: title suffix and extra fields.
 */
async function meetingWith(
	page: Page,
	name: string,
	items: Array<Record<string, unknown>>,
): Promise<{ meetingId: string; itemIds: string[] }> {
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-${name}`,
		meetingType: 'regular',
		scheduledDate: new Date().toISOString(),
	})
	const meetingId = idOf(meeting)
	const itemIds: string[] = []
	for (const [index, item] of items.entries()) {
		itemIds.push(
			idOf(
				await createObject(page, ledger, 'agenda-item', {
					meeting: meetingId,
					orderNumber: index + 1,
					...item,
				}),
			),
		)
	}
	return { meetingId, itemIds }
}

/**
 * Open the live screen and make an item the active one, as the chair does.
 *
 * @param page The page.
 * @param meetingId The meeting.
 * @param title The item's title.
 */
async function activate(
	page: Page,
	meetingId: string,
	title: string,
): Promise<void> {
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}/live`)
	await page
		.getByRole('button', { name: `Activate ${title}`, exact: true })
		.click({ timeout: 60_000 })
	await expect(
		page.getByRole('heading', { name: `Active: ${title}`, exact: true }),
	).toBeVisible({ timeout: 30_000 })
}

// @e2e agenda-live-management::bob-phase-timeline-shows-current-stage-visually
test('a discussion item at forming an opinion shows three stages, the second current', async ({
	page,
}) => {
	const title = `${tag}-bespreekpunt`
	const { meetingId } = await meetingWith(page, 'timeline', [
		{ title, itemType: 'discussion', phase: 'oordeelsvorming' },
	])
	await activate(page, meetingId, title)
	const line = page.getByRole('list', { name: `BOB phase for ${title}` })
	const stages = line.getByRole('listitem')
	await expect(stages).toHaveCount(3)
	await expect(stages).toContainText([
		// The three BOB stages, in the English the admin reads.
		'Image formation',
		'Opinion forming',
		'Decision making',
	])
	await expect(stages.nth(1)).toHaveAttribute('aria-current', 'step')
	await expect(line.locator('[aria-current="step"]')).toHaveCount(1)
})

// @e2e agenda-live-management::chair-advances-bob-phase
test('the chair moves a decision item from beeldvorming to oordeelsvorming', async ({
	page,
}) => {
	const title = `${tag}-besluitpunt`
	const {
		meetingId,
		itemIds: [itemId],
	} = await meetingWith(page, 'advance', [
		{ title, itemType: 'decision', phase: 'beeldvorming' },
	])
	await activate(page, meetingId, title)
	const line = page.getByRole('list', { name: `BOB phase for ${title}` })
	const stages = line.getByRole('listitem')
	await expect(stages.nth(0)).toHaveAttribute('aria-current', 'step')
	await expect(line.locator('[aria-current="step"]')).toHaveCount(1)

	await page
		.getByRole('button', { name: `Advance to next BOB phase for ${title}` })
		.click()
	await expect(stages.nth(1)).toHaveAttribute('aria-current', 'step', {
		timeout: 30_000,
	})

	await expect(line.locator('[aria-current="step"]')).toHaveCount(1)
	const stored = await page.request.get(`${OR}/agenda-item/${itemId}`)
	expect((await stored.json()).phase).toBe('oordeelsvorming')
})
