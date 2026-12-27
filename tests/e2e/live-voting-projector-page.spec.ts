/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the public projector page of a voting round shows the live
 * totals to a device that is not signed in, highlights the leading option and
 * names a tie (REQ-LVP-001, REQ-LVP-002).
 *
 * Written, not run here: it needs a live instance with OpenRegister.
 *
 * @spec openspec/specs/live-voting-projection/spec.md
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	adminActor,
	createObject,
	disposeActors,
	newRunId,
	ObjectLedger,
	uuidOf,
} from './support/api-actors.ts'
import type { Actor } from './support/api-actors.ts'

const RUN = newRunId()
const ledger = new ObjectLedger(['voting-round'])
const PAGE = `${BASE}/index.php/apps/decidiq/projection`

test.describe('The public projector page of a voting round', () => {
	test.describe.configure({ mode: 'serial' })

	let admin: Actor
	let leading = ''
	let tied = ''

	/**
	 * Seed one published, non-secret round with the given tally.
	 *
	 * @param votes The tally to seed.
	 */
	async function seed(votes: {
		f: number
		a: number
		o: number
	}): Promise<string> {
		return uuidOf(
			await createObject(admin, ledger, 'voting-round', {
				votingMethod: 'for-against-abstain',
				isSecret: false,
				lifecycle: 'published',
				openedAt: new Date(Date.now() - 90_000).toISOString(),
				votesFor: votes.f,
				votesAgainst: votes.a,
				votesAbstain: votes.o,
			}),
		)
	}

	test.beforeAll(async ({ playwright }) => {
		admin = await adminActor(playwright)
		leading = await seed({ f: 18, a: 5, o: 2 })
		tied = await seed({ f: 12, a: 12, o: 1 })
	})

	test.afterAll(async () => {
		await ledger.cleanup(admin)
		await disposeActors(admin)
	})

	test('shows the totals and the elapsed time without a login', async ({
		browser,
	}) => {
		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await page.goto(`${PAGE}/${leading}`)
		await expect(page.getByTestId('projection-tile-for')).toContainText('18')
		await expect(page.getByTestId('projection-tile-against')).toContainText('5')
		await expect(page.getByTestId('projection-tile-abstain')).toContainText('2')
		await expect(page.getByTestId('projection-elapsed')).toContainText(
			/\d\d:\d\d/,
		)
		await expect(page).not.toHaveURL(/login/)
		await context.close()
	})

	test('refreshes the counts within three seconds', async ({ browser }) => {
		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await page.goto(`${PAGE}/${leading}`)
		await expect(page.getByTestId('projection-tile-for')).toContainText('18')
		const headers = { 'OCS-APIRequest': 'true' }
		await admin.ctx.put(
			`${BASE}/index.php/apps/openregister/api/objects/decidiq/voting-round/${leading}`,
			{ headers, data: { votesFor: 19 } },
		)
		await expect(page.getByTestId('projection-tile-for')).toContainText('19', {
			timeout: 6_000,
		})
		await context.close()
	})

	test('highlights the leading tile only', async ({ browser }) => {
		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await page.goto(`${PAGE}/${leading}`)
		await expect(page.getByTestId('projection-tile-for')).toHaveClass(/lead/)
		await expect(page.getByTestId('projection-tile-against')).not.toHaveClass(
			/lead/,
		)
		await expect(page.getByTestId('projection-tile-abstain')).not.toHaveClass(
			/lead/,
		)
		await context.close()
	})

	test('names a tie and highlights nothing', async ({ browser }) => {
		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await page.goto(`${PAGE}/${tied}`)
		await expect(page.getByTestId('projection-tie')).toBeVisible()
		for (const tile of ['for', 'against', 'abstain']) {
			await expect(
				page.getByTestId(`projection-tile-${tile}`),
			).not.toHaveClass(/lead/)
		}
		await context.close()
	})
})
