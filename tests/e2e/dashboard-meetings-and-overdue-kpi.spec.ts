/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the dashboard's Upcoming meetings and Overdue actions
 * counters (dashboard spec, Upcoming Meetings KPI Widget and Overdue Actions
 * KPI Widget).
 *
 * Upcoming meetings counts the scheduled meetings dated from now on; a past
 * meeting and a draft meeting do not count. Overdue actions counts the open
 * action items past their due date in the error colour; a completed or a
 * not-yet-due item does not count, and a member with nothing overdue reads 0 in
 * the default colour.
 *
 * The instance may already hold meetings and action items, so the counters are
 * read before and after the objects made here are created, and the difference
 * is asserted. Every object and the extra user are created here and removed
 * afterwards.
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
	newLedger,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)
const APP = `${BASE}/index.php/apps/decidiq`
const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const newcomer = `e2e-${ledger.runId}-sanne`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
const HOUR = 60 * 60 * 1000
const DAY = 24 * HOUR

/** Uids of the action items this file created (they are CalDAV VTODOs). */
const actionItemUids: string[] = []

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
	const headers = await writeHeaders(page)
	for (const uid of actionItemUids) {
		await page.request
			.delete(`${APP}/api/action-items/${uid}`, { headers })
			.catch(() => undefined)
	}
	await page.close()
	const admin = await playwright.request.newContext({
		storageState: { cookies: [], origins: [] },
	})
	await admin
		.delete(
			`${BASE}/ocs/v2.php/cloud/users/${encodeURIComponent(newcomer)}?format=json`,
			{ headers: basic(ADMIN_USER, ADMIN_PASS) },
		)
		.catch(() => undefined)
	await admin.dispose()
})

/**
 * Create an action item through Decidiq's write path: the action-item schema
 * is a read-only projection over CalDAV VTODOs, so the object API refuses it.
 *
 * @param page The page (its session is the acting user).
 * @param data The item's fields.
 * @return Nothing.
 */
async function createActionItem(
	page: Page,
	data: Record<string, unknown>,
): Promise<void> {
	const resp = await page.request.post(`${APP}/api/action-items`, {
		headers: await writeHeaders(page),
		data,
	})
	expect(resp.status(), await resp.text()).toBe(201)
	actionItemUids.push(String((await resp.json()).actionItem.uid))
}

/**
 * The grid cell of each counter in the default dashboard layout. The cards are
 * report-engine stats-blocks with no test id of their own, so they are found by
 * their layout cell, as dashboard-layout.spec.ts does.
 */
const KPI_CELL: Record<string, string> = {
	'upcoming-meetings-kpi': '2',
	'overdue-actions-kpi': '4',
}

/**
 * A counter on the dashboard.
 *
 * @param page The page.
 * @param widgetId The counter's widget id in the manifest.
 * @return The counter.
 */
async function kpi(page: Page, widgetId: string): Promise<Locator> {
	await page.goto(`${APP}/`)
	const block = page
		.locator(`[gs-id="${KPI_CELL[widgetId]}"] .cn-stats-block`)
		.first()
	await expect(block).toBeVisible({ timeout: 30_000 })
	return block
}

/**
 * The number a counter shows once it has loaded. The counter reads 0 while it
 * loads, so it waits for the loading state to end before reading.
 *
 * @param block The counter.
 * @return The number shown.
 */
async function shown(block: Locator): Promise<number> {
	const value = block.locator('.cn-stats-block__count-value')
	await expect(value).toBeVisible({ timeout: 30_000 })
	await block.page().waitForLoadState('domcontentloaded')
	return Number((await value.textContent())?.trim())
}

/**
 * Wait until a counter shows the expected number. The report engine caches a
 * json render for 60 seconds per reader, so the dashboard is reloaded until the
 * objects created by the test are counted.
 *
 * @param page The page.
 * @param widgetId The counter's widget id in the manifest.
 * @param count The expected number.
 * @return The counter, once it shows the number.
 */
async function kpiShowing(
	page: Page,
	widgetId: string,
	count: number,
): Promise<Locator> {
	let block = page.locator('body')
	await expect(async () => {
		block = await kpi(page, widgetId)
		await expect(block.locator('.cn-stats-block__count-value')).toHaveText(
			String(count),
			{ timeout: 5_000 },
		)
	}).toPass({ timeout: 100_000, intervals: [10_000] })
	return block
}

// @e2e dashboard::display-count-of-upcoming-scheduled-meetings
test('the upcoming meetings counter counts the scheduled meetings dated from now on, not a past or a draft meeting', async ({
	page,
}) => {
	const before = await shown(await kpi(page, 'upcoming-meetings-kpi'))
	expect(Number.isNaN(before)).toBe(false)

	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag} Gemeenteraad Lindewaard`,
		bodyType: 'legislative',
	})
	const meeting = (title: string, inMs: number, lifecycle = 'scheduled') =>
		createObject(page, ledger, 'meeting', {
			title: `${tag}-${title}`,
			lifecycle,
			meetingMode: 'in-person',
			meetingType: 'regular',
			scheduledDate: new Date(Date.now() + inMs).toISOString(),
			governanceBody: idOf(body),
		})
	await meeting('Raad januari', 3 * DAY)
	await meeting('Raad februari', 10 * DAY)
	await meeting('Commissie morgen', 20 * HOUR)
	await meeting('Raad vorige maand', -30 * DAY)
	await meeting('Raad in concept', 5 * DAY, 'draft')

	test.setTimeout(150_000)
	await kpiShowing(page, 'upcoming-meetings-kpi', before + 3)
})

// @e2e dashboard::count-overdue-action-items
test('the overdue actions counter counts the open items past their due date, in the error colour', async ({
	page,
}) => {
	const before = await shown(await kpi(page, 'overdue-actions-kpi'))
	expect(Number.isNaN(before)).toBe(false)

	const due = (days: number) => new Date(Date.now() + days * DAY).toISOString()
	await createActionItem(page, {
		title: `${tag} Raadsvoorstel parkeerbeleid nasturen`,
		taskStatus: 'open',
		dueDate: due(-3),
		assignee: ADMIN_USER,
	})
	await createActionItem(page, {
		title: `${tag} Inspraakreacties bundelen`,
		taskStatus: 'open',
		dueDate: due(-1),
		assignee: ADMIN_USER,
	})
	// Neither counts: one is done, the other is not due yet.
	await createActionItem(page, {
		title: `${tag} Notulen vorige raad rondsturen`,
		taskStatus: 'completed',
		dueDate: due(-2),
		assignee: ADMIN_USER,
	})
	await createActionItem(page, {
		title: `${tag} Agenda commissie voorbereiden`,
		taskStatus: 'open',
		dueDate: due(4),
		assignee: ADMIN_USER,
	})

	test.setTimeout(150_000)
	const block = await kpiShowing(page, 'overdue-actions-kpi', before + 2)
	await expect(block).toHaveClass(/cn-stats-block--error/)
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
	const own = await context.newPage()
	await own.goto(`${BASE}/index.php/login`)
	await own.locator('input[name="user"]').fill(user)
	await own.locator('input[name="password"]').fill(pass)
	await own.locator('button[type="submit"]').click()
	await own.waitForURL((url) => !url.pathname.includes('/login'))
	return own
}

// @e2e dashboard::no-overdue-action-items
test('the overdue actions counter reads 0 in the default colour for a member with nothing overdue', async ({
	browser,
	playwright,
}) => {
	const admin = await playwright.request.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const created = await admin.post(`${BASE}/ocs/v2.php/cloud/users?format=json`, {
		headers: basic(ADMIN_USER, ADMIN_PASS),
		data: { userid: newcomer, password },
	})
	expect(created.ok(), await created.text()).toBe(true)
	await admin.dispose()

	// A new member has no task calendar yet, so nothing of theirs is overdue.
	const own = await signInAs(browser, newcomer, password)
	const block = await kpi(own, 'overdue-actions-kpi')
	await expect(block.locator('.cn-stats-block__count-value')).toHaveText('0', {
		timeout: 30_000,
	})
	await expect(block).not.toHaveClass(/cn-stats-block--error/)
	await own.context().close()
})
