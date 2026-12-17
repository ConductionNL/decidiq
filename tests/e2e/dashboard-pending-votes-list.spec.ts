/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the dashboard's Pending votes list (dashboard spec, Pending
 * Votes List Widget). It lists the open voting rounds the signed-in member has
 * not voted in yet, under their motion's title with the time remaining, marks
 * the one closing within 24 hours as urgent, and opens the motion on click. A
 * user who is no voting member, or a member who has voted in every open round,
 * sees "No pending votes".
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
const outsider = `e2e-${ledger.runId}-ruud`.slice(0, 60)
const voter = `e2e-${ledger.runId}-ilse`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
const HOUR = 60 * 60 * 1000
const DAY = 24 * HOUR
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
	for (const user of [outsider, voter]) {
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
 * Open the dashboard and bring one widget into view (the dashboard grid
 * mounts its widgets as they scroll in).
 *
 * @param page The page.
 * @param testId The widget's data-testid.
 * @return The widget.
 */
async function dashboardWidget(page: Page, testId: string): Promise<Locator> {
	await page.goto(`${APP}/`)
	await expect(
		page.getByRole('heading', { name: 'Dashboard', exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })
	const widget = page.getByTestId(testId)
	await page.mouse.move(800, 500)
	await expect(async () => {
		if ((await widget.count()) === 0) {
			await page.mouse.wheel(0, 600)
		}
		expect(await widget.count()).toBe(1)
	}).toPass({ timeout: 30_000 })
	await widget.scrollIntoViewIfNeeded()
	await expect(widget).toBeVisible()
	return widget
}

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
 * The signed-in admin's participant record: the first one naming the admin
 * (the widget resolves the user the same way), created when there is none.
 *
 * @param page The page.
 * @return The participant id.
 */
async function adminParticipant(page: Page): Promise<string> {
	const all = await listObjects(page, 'participant', 500)
	const own = all.find(
		(p: Record<string, any>) => p.nextcloudUserId === ADMIN_USER,
	)
	if (own) {
		return idOf(own)
	}
	return idOf(
		await createObject(page, ledger, 'participant', {
			displayName: `${tag} Admin`,
			role: 'member',
			nextcloudUserId: ADMIN_USER,
		}),
	)
}

// @e2e dashboard::list-decisions-pending-the-users-vote-with-urgency
// @e2e dashboard::navigate-to-voting-interface-on-click
test('pending votes lists the open rounds the member has not voted in, marks the one closing within 24 hours, and opens the motion on click', async ({
	page,
}) => {
	const participant = await adminParticipant(page)
	const motion = (title: string) =>
		createObject(page, ledger, 'decision', {
			title: `${tag}-${title}`,
			decisionType: 'motion',
		})
	const round = (decision: Record<string, any>, data: Record<string, unknown>) =>
		createObject(page, ledger, 'voting-round', {
			votingMethod: 'for-against-abstain',
			isSecret: false,
			decision: idOf(decision),
			openedAt: at(-HOUR),
			...data,
		})

	const urgentMotion = await motion('Motie zwembad openhouden')
	const laterMotion = await motion('Motie bomenplan Noord')
	const votedMotion = await motion('Motie marktplein')
	const closedMotion = await motion('Motie oude raadszaal')
	const urgent = await round(urgentMotion, { votingDeadline: at(5 * HOUR) })
	const later = await round(laterMotion, { votingDeadline: at(3 * DAY) })
	const voted = await round(votedMotion, { votingDeadline: at(2 * DAY) })
	const closed = await round(closedMotion, {
		votingDeadline: at(-DAY),
		closedAt: at(-DAY),
	})
	await createObject(page, ledger, 'vote', {
		value: 'for',
		castAt: at(-HOUR / 2),
		participant,
		votingRound: idOf(voted),
	})

	const widget = await dashboardWidget(page, 'pending-votes-list')
	const row = (o: Record<string, any>) =>
		widget.getByTestId(`pending-vote-row-${idOf(o)}`)
	await expect(row(urgent)).toBeVisible({ timeout: 30_000 })
	await expect(row(later)).toBeVisible()
	// Voted in already, or no longer open: not pending.
	await expect(row(voted)).toHaveCount(0)
	await expect(row(closed)).toHaveCount(0)

	// The motion's title and the time remaining on each row.
	await expect(row(urgent).locator('.dashboard-list-widget__title')).toHaveText(
		`${tag}-Motie zwembad openhouden`,
	)
	await expect(row(urgent).locator('.dashboard-list-widget__meta')).toHaveText(
		'Less than 24 hours remaining',
	)
	await expect(row(later).locator('.dashboard-list-widget__title')).toHaveText(
		`${tag}-Motie bomenplan Noord`,
	)
	const laterDate = await page.evaluate(
		(d) => new Date(d).toLocaleDateString(),
		at(3 * DAY),
	)
	await expect(row(later).locator('.dashboard-list-widget__meta')).toHaveText(
		laterDate,
	)

	// Only the round closing within 24 hours carries the red urgency mark.
	await expect(row(urgent)).toHaveClass(/dashboard-list-widget__row--urgent/)
	await expect(
		row(urgent).locator('.dashboard-list-widget__badge--urgent'),
	).toHaveText('Urgent')
	await expect(row(later)).not.toHaveClass(/dashboard-list-widget__row--urgent/)
	await expect(
		row(later).locator('.dashboard-list-widget__badge--urgent'),
	).toHaveCount(0)

	await row(later).getByRole('button', { name: 'Vote now' }).click()
	await expect(page).toHaveURL(new RegExp(`/${idOf(laterMotion)}$`))
	await expect(
		page.getByRole('heading', {
			name: `${tag}-Motie bomenplan Noord`,
			level: 1,
		}),
	).toBeVisible({ timeout: 30_000 })
})

// @e2e dashboard::empty-state-when-no-votes-pending
test('pending votes shows "No pending votes" to a user who is no voting member', async ({
	browser,
	playwright,
}) => {
	const admin = await playwright.request.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const created = await admin.post(`${BASE}/ocs/v2.php/cloud/users?format=json`, {
		headers: basic(ADMIN_USER, ADMIN_PASS),
		data: { userid: outsider, password },
	})
	expect(created.ok(), await created.text()).toBe(true)
	await admin.dispose()

	const page = await signInAs(browser, outsider, password)
	const widget = await dashboardWidget(page, 'pending-votes-list')
	await expect(widget.getByTestId('pending-votes-list-empty')).toContainText(
		'No pending votes',
		{ timeout: 30_000 },
	)
	await expect(
		widget.getByTestId('pending-votes-list-empty').locator('svg'),
	).toBeVisible()
	await expect(widget.locator('[data-testid^="pending-vote-row-"]')).toHaveCount(0)
	await page.context().close()
})

// @e2e dashboard::no-pending-votes-in-the-my-pending-votes-widget
test('pending votes shows "No pending votes" to a member who has voted in every open round', async ({
	browser,
	page,
	playwright,
}) => {
	const admin = await playwright.request.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const created = await admin.post(`${BASE}/ocs/v2.php/cloud/users?format=json`, {
		headers: basic(ADMIN_USER, ADMIN_PASS),
		data: { userid: voter, password },
	})
	expect(created.ok(), await created.text()).toBe(true)
	await admin.dispose()

	const participant = idOf(
		await createObject(page, ledger, 'participant', {
			displayName: `${tag} Ilse`,
			role: 'member',
			nextcloudUserId: voter,
		}),
	)
	const motion = await createObject(page, ledger, 'decision', {
		title: `${tag}-Motie speeltuin Oost`,
		decisionType: 'motion',
	})
	await createObject(page, ledger, 'voting-round', {
		votingMethod: 'for-against-abstain',
		isSecret: false,
		decision: idOf(motion),
		openedAt: at(-HOUR),
		votingDeadline: at(2 * DAY),
	})
	// The member votes in every round that is open, this one and any already there.
	const open = (await listObjects(page, 'voting-round', 500)).filter(
		(r: Record<string, any>) => r.openedAt && !r.closedAt,
	)
	expect(open.length).toBeGreaterThan(0)
	for (const r of open) {
		await createObject(page, ledger, 'vote', {
			value: 'against',
			castAt: at(-HOUR / 4),
			participant,
			votingRound: idOf(r),
		})
	}

	const own = await signInAs(browser, voter, password)
	const widget = await dashboardWidget(own, 'pending-votes-list')
	await expect(widget.getByTestId('pending-votes-list-empty')).toContainText(
		'No pending votes',
		{ timeout: 30_000 },
	)
	await expect(
		widget.getByTestId('pending-votes-list-empty').locator('svg'),
	).toBeVisible()
	await expect(widget.locator('[data-testid^="pending-vote-row-"]')).toHaveCount(0)
	await own.context().close()
})
