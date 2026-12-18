/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the advisory vote by residents on the motion page
 * (MotionCitizenAdviceTab). A motion stored without citizenVotingAllowed
 * offers no advisory vote; a published motion with citizen voting allowed is
 * opened by the griffie from the page, shows no counts while it is open, and
 * after closing shows the residents' voor, tegen and onthoud as three numbers,
 * nobody's name.
 *
 * The residents' votes are seeded as citizen-vote objects (the portal is the
 * residents' way in, and is not what this page tests); everything is created
 * here and removed afterwards.
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md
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
const idOf = (o: Record<string, any>) => o.id ?? o['@self']?.id
const APP = `${BASE}/index.php/apps/decidiq`

/**
 * Open a motion page and bring its advisory-vote widget into view (the page
 * grid mounts widgets as they scroll in).
 *
 * @param page The page.
 * @param motionId The motion's uuid.
 * @return The widget locator.
 */
async function openAdviceWidget(page: Page, motionId: string): Promise<Locator> {
	await page.goto(`${APP}/motions/${motionId}`)
	await expect(
		page.getByRole('heading', { name: 'Motion', level: 2 }).first(),
	).toBeVisible({ timeout: 30_000 })
	const widget = page.getByTestId('motion-citizen-advice-tab')
	await page.mouse.move(800, 500)
	await expect(async () => {
		await page.mouse.wheel(0, 1200)
		expect(await widget.count()).toBe(1)
	}).toPass({ timeout: 30_000 })
	await widget.scrollIntoViewIfNeeded()
	await expect(widget).toBeVisible()
	return widget
}

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e p3-citizen-participation::existing-motions-unaffected-by-upgrade
test('a motion stored without citizenVotingAllowed offers residents no advisory vote', async ({
	page,
}) => {
	const motion = await createObject(page, ledger, 'decision', {
		title: `${tag}-Motie oude stijl`,
		decisionType: 'motion',
		isPublished: 'public',
	})
	expect(motion.citizenVotingAllowed ?? false).toBe(false)

	const widget = await openAdviceWidget(page, idOf(motion))
	await expect(
		widget.getByRole('note', { name: 'Residents cannot vote on this motion' }),
	).toContainText('Allow citizen voting on the motion first.')
	await expect(widget.getByTestId('citizen-advice-open')).toHaveCount(0)
	await expect(widget.getByTestId('citizen-advice-status')).toHaveCount(0)
})

// @e2e p3-citizen-participation::motion-enabled-for-citizen-voting
// @e2e p3-citizen-participation::results-unavailable-before-voting-closes
// @e2e p3-citizen-participation::results-returned-after-voting-closes
// @e2e p3-citizen-participation::voter-identity-excluded-from-results
test('the griffie opens the advisory vote, no counts show while it is open, and closing shows voor, tegen and onthoud without names', async ({
	page,
}) => {
	const motion = await createObject(page, ledger, 'decision', {
		title: `${tag}-Motie meer bankjes in het park`,
		decisionType: 'motion',
		isPublished: 'public',
		citizenVotingAllowed: true,
		citizenVotingMethod: 'simple',
	})
	const motionId = idOf(motion)

	let widget = await openAdviceWidget(page, motionId)
	const status = widget.getByTestId('citizen-advice-status')
	await expect(status).toHaveText('The advisory vote has not been opened.')

	await widget.getByTestId('citizen-advice-open').click()
	await expect(status).toHaveText('Residents can give their advice now.')
	await expect(widget.getByTestId('citizen-advice-close')).toBeVisible()

	// Residents give their advice while it is open.
	const voters = [
		[`${tag}-bewoner-a`, 'voor'],
		[`${tag}-bewoner-b`, 'voor'],
		[`${tag}-bewoner-c`, 'tegen'],
	]
	for (const [voterId, voteValue] of voters) {
		await createObject(page, ledger, 'citizen-vote', {
			motionId,
			voterId,
			voteValue,
			castAt: new Date().toISOString(),
		})
	}

	// Still open: the motion carries no counts, also after a reload.
	widget = await openAdviceWidget(page, motionId)
	const status2 = widget.getByTestId('citizen-advice-status')
	await expect(status2).toHaveText('Residents can give their advice now.')
	await expect(widget.getByTestId('citizen-advice-counts')).toHaveCount(0)

	await widget.getByTestId('citizen-advice-close').click()
	await expect(status2).toHaveText('The advisory vote has closed.')
	const counts = widget.getByTestId('citizen-advice-counts')
	await expect(counts).toBeVisible()
	const numbers = counts.locator('dd')
	await expect(numbers).toHaveText(['2', '1', '0'])
	await expect(counts.locator('dt')).toHaveText(['For', 'Against', 'Abstain'])
	await expect(widget).not.toContainText('bewoner')
	await expect(widget.getByTestId('citizen-advice-open')).toHaveCount(0)
	await expect(widget.getByTestId('citizen-advice-close')).toHaveCount(0)

	// The counts are stored on the motion and survive a reload.
	widget = await openAdviceWidget(page, motionId)
	await expect(
		widget.getByTestId('citizen-advice-counts').locator('dd'),
	).toHaveText(['2', '1', '0'])
})
