/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the dashboard's Pending votes counter (dashboard spec,
 * Pending Votes KPI Widget). It counts the open voting rounds the signed-in
 * member has not voted in and turns to the warning colour while any is
 * pending; with every round voted, or for a user who is no voting member, it
 * reads 0 in the default colour.
 *
 * A voting round has no lifecycle: it is open from openedAt until closedAt.
 * Every object and the extra user are created here and removed afterwards.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { Browser, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomBytes } from 'node:crypto'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	listObjects,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)
const APP = `${BASE}/index.php/apps/decidiq`
const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const member = `e2e-${ledger.runId}-fleur`.slice(0, 60)
const outsider = `e2e-${ledger.runId}-ruud`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
const HOUR = 60 * 60 * 1000
const NOW = Date.now()
const at = (ms: number) => new Date(NOW + ms).toISOString()

/**
 * Basic-auth headers for the OCS user API.
 *
 * @param user The user.
 * @param pass The password.
 * @return The headers.
 */
function basic(user: string, pass: string): Record<string, string> {
	return {
		Authorization: 'Basic ' + Buffer.from(`${user}:${pass}`).toString('base64'),
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
	}
}

test.afterAll(async ({ browser, playwright }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
	const admin = await playwright.request.newContext({
		storageState: { cookies: [], origins: [] },
	})
	for (const user of [member, outsider]) {
		await admin
			.delete(
				`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(user)}?format=json`,
				{ headers: basic(ADMIN_USER, ADMIN_PASS) },
			)
			.catch(() => undefined)
	}
	await admin.dispose()
})

/**
 * A page signed in as a user, in a context without the suite's admin state.
 *
 * @param browser The browser.
 * @param user The user.
 * @param pass The password.
 * @return The page.
 */
async function signInAs(
	browser: Browser,
	user: string,
	pass: string,
): Promise<Page> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await page.goto(`${BASE}/index.php/login`)
	await page.locator('input[name="user"]').fill(user)
	await page.locator('input[name="password"]').fill(pass)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'))
	return page
}

/**
 * Create a Nextcloud user.
 *
 * @param playwright The Playwright API.
 * @param user The user id.
 * @return Nothing.
 */
async function addUser(playwright: any, user: string): Promise<void> {
	const admin = await playwright.request.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const created = await admin.post(`${BASE}/ocs/v2.php/cloud/users?format=json`, {
		headers: basic(ADMIN_USER, ADMIN_PASS),
		data: { userid: user, password },
	})
	expect(created.ok(), await created.text()).toBe(true)
	await admin.dispose()
}

/**
 * An open voting round on a new motion.
 *
 * @param page The page.
 * @param title The motion title suffix.
 * @return The round.
 */
async function openRound(page: Page, title: string): Promise<Record<string, any>> {
	const motion = await createObject(page, ledger, 'decision', {
		title: `${tag}-${title}`,
		decisionType: 'motion',
	})
	return createObject(page, ledger, 'voting-round', {
		votingMethod: 'for-against-abstain',
		isSecret: false,
		decision: idOf(motion),
		openedAt: at(-HOUR),
		votingDeadline: at(2 * HOUR),
	})
}

/**
 * Cast a vote for a participant in a round.
 *
 * @param page The page.
 * @param participant The participant id.
 * @param round The round id.
 * @return The vote.
 */
function castVote(page: Page, participant: string, round: string) {
	return createObject(page, ledger, 'vote', {
		value: 'for',
		castAt: at(-HOUR / 4),
		participant,
		votingRound: round,
	})
}

/**
 * The Pending votes counter on the dashboard.
 *
 * @param page The page.
 * @return The counter.
 */
async function pendingKpi(page: Page): Promise<Locator> {
	await page.goto(`${APP}/`)
	const kpi = page.getByTestId('pending-votes-kpi')
	await expect(kpi).toBeVisible({ timeout: 30_000 })
	return kpi
}

// @e2e dashboard::count-open-voting-rounds-pending-users-vote
// @e2e dashboard::no-pending-votes-in-the-kpi-widget
test('the pending votes counter counts the open rounds the member has not voted in, in the warning colour, and reads 0 in the default colour once all are voted', async ({
	browser,
	page,
	playwright,
}) => {
	await addUser(playwright, member)
	const participant = idOf(
		await createObject(page, ledger, 'participant', {
			displayName: `${tag} Fleur`,
			role: 'member',
			nextcloudUserId: member,
		}),
	)
	// Rounds already open on the instance: the member has voted in those.
	const before = (await listObjects(page, 'voting-round', 500)).filter(
		(r: Record<string, any>) => r.openedAt && !r.closedAt,
	)
	for (const r of before) {
		await castVote(page, participant, idOf(r))
	}
	const first = await openRound(page, 'Motie fietsenstalling')
	const second = await openRound(page, 'Motie hondenlosloopgebied')
	await castVote(page, participant, idOf(first))

	const own = await signInAs(browser, member, password)
	let kpi = await pendingKpi(own)
	await expect(kpi.locator('.cn-stats-block__count-value')).toHaveText('1', {
		timeout: 30_000,
	})
	await expect(kpi).toHaveClass(/cn-stats-block--warning/)

	await castVote(page, participant, idOf(second))
	kpi = await pendingKpi(own)
	await expect(kpi.locator('.cn-stats-block__count-value')).toHaveText('0', {
		timeout: 30_000,
	})
	await expect(kpi).not.toHaveClass(/cn-stats-block--warning/)
	await own.context().close()
})

// @e2e dashboard::user-without-participant-record-sees-zero
test('the pending votes counter reads 0 in the default colour for a user who is no voting member, while rounds are open', async ({
	browser,
	page,
	playwright,
}) => {
	await addUser(playwright, outsider)
	await openRound(page, 'Motie ijsbaan')
	expect(
		(await listObjects(page, 'participant', 500)).some(
			(p: Record<string, any>) => p.nextcloudUserId === outsider,
		),
	).toBe(false)

	const own = await signInAs(browser, outsider, password)
	const kpi = await pendingKpi(own)
	await expect(kpi.locator('.cn-stats-block__count-value')).toHaveText('0', {
		timeout: 30_000,
	})
	await expect(kpi).not.toHaveClass(/cn-stats-block--warning/)
	await own.context().close()
})
