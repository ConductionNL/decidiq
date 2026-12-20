/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the dashboard's My action items and Upcoming meetings
 * widgets with live data (dashboard spec, My Action Items Widget and Upcoming
 * Meetings List Widget).
 *
 * My action items lists the signed-in user's open and in-progress items by due
 * date, marks a past-due one as overdue and leaves out completed items and
 * items of someone else; a user with nothing assigned sees the empty state.
 * Upcoming meetings lists scheduled meetings by date with their body, flags the
 * one inside 24 hours and opens a meeting on click.
 *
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
	newLedger,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)
const APP = `${BASE}/index.php/apps/decidiq`
const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const newcomer = `e2e-${ledger.runId}-noor`.slice(0, 60)
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
const HOUR = 60 * 60 * 1000
const DAY = 24 * HOUR
const NOW = Date.now()
const due = (days: number) => new Date(NOW + days * DAY).toISOString()

/**
 * Basic-auth headers for the OCS user API.
 *
 * @param {string} user The user.
 * @param {string} pass The password.
 * @return {Record<string, string>} The headers.
 */
function basic(user: string, pass: string): Record<string, string> {
	return {
		Authorization: 'Basic ' + Buffer.from(`${user}:${pass}`).toString('base64'),
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
	}
}

/** Uids of the action items this file created (they are CalDAV VTODOs). */
const actionItemUids: string[] = []

/**
 * Create an action item through Decidiq's write path: the action-item schema
 * is a read-only projection over CalDAV VTODOs, so the object API refuses it.
 *
 * @param page The page (its session is the acting user).
 * @param data The item's fields.
 * @return The item as the projection names it ({ id }).
 */
async function createActionItem(
	page: Page,
	data: Record<string, unknown>,
): Promise<{ id: string }> {
	const resp = await page.request.post(`${APP}/api/action-items`, {
		headers: await writeHeaders(page),
		data,
	})
	expect(resp.status(), await resp.text()).toBe(201)
	const uid = String((await resp.json()).actionItem.uid)
	actionItemUids.push(uid)
	return { id: uid }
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
 * The data-testids of a widget's rows, in the order shown.
 *
 * @param rows The row locator.
 * @return The testids.
 */
async function order(rows: Locator): Promise<string[]> {
	return rows.evaluateAll((els) =>
		els.map((e) => e.getAttribute('data-testid') ?? ''),
	)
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

// @e2e dashboard::display-current-users-open-action-items
test("my action items lists the user's open items by due date, marks the overdue one, and leaves the rest out", async ({
	page,
}) => {
	const item = (title: string, data: Record<string, unknown>) =>
		createActionItem(page, {
			title: `${tag}-${title}`,
			assignee: ADMIN_USER,
			...data,
		})
	const late = await item('Notulen rondsturen', {
		taskStatus: 'open',
		dueDate: due(-3),
	})
	const soon = await item('Begroting toelichten', {
		taskStatus: 'in-progress',
		dueDate: due(2),
	})
	const later = await item('Zaal reserveren', {
		taskStatus: 'open',
		dueDate: due(9),
	})
	const done = await item('Agenda versturen', {
		taskStatus: 'completed',
		dueDate: due(1),
	})
	const other = await item('Offerte opvragen', {
		taskStatus: 'open',
		assignee: newcomer,
		dueDate: due(1),
	})

	const widget = await dashboardWidget(page, 'my-action-items')
	const row = (o: Record<string, any>) =>
		widget.getByTestId(`my-action-item-row-${idOf(o)}`)
	await expect(row(late)).toBeVisible({ timeout: 30_000 })
	await expect(row(soon)).toBeVisible()
	await expect(row(later)).toBeVisible()
	// Completed items and items of another user are not the user's open work.
	await expect(row(done)).toHaveCount(0)
	await expect(row(other)).toHaveCount(0)

	// Sorted by due date ascending.
	const ids = await order(widget.locator('[data-testid^="my-action-item-row-"]'))
	const at = (o: Record<string, any>) =>
		ids.indexOf(`my-action-item-row-${idOf(o)}`)
	expect(at(late)).toBeLessThan(at(soon))
	expect(at(soon)).toBeLessThan(at(later))

	// Title, due date and status badge on each row; the past-due one is overdue.
	const badges = (r: Locator) => r.locator('.dashboard-list-widget__badge')
	await expect(row(late)).toContainText(`${tag}-Notulen rondsturen`)
	await expect(badges(row(late))).toHaveText(['Overdue', 'open'])
	await expect(row(late)).toHaveClass(/dashboard-list-widget__row--overdue/)
	await expect(row(soon)).toContainText(`${tag}-Begroting toelichten`)
	await expect(badges(row(soon))).toHaveText(['in-progress'])
	await expect(row(soon)).not.toHaveClass(/dashboard-list-widget__row--overdue/)
	await expect(badges(row(later))).toHaveText(['open'])
	for (const [o, days] of [
		[late, -3],
		[soon, 2],
		[later, 9],
	] as const) {
		const dueIso = due(days)
		const shown = await page.evaluate(
			(d) => new Date(d).toLocaleDateString(),
			dueIso,
		)
		await expect(row(o).locator('.dashboard-list-widget__meta')).toHaveText(
			shown,
		)
	}
})

// @e2e dashboard::no-action-items-assigned-to-user
test('my action items shows its empty state to a user with nothing assigned', async ({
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

	const page = await signInAs(browser, newcomer, password)
	const widget = await dashboardWidget(page, 'my-action-items')
	await expect(widget.getByTestId('my-action-items-empty')).toContainText(
		'No action items assigned to you',
		{ timeout: 30_000 },
	)
	await expect(widget.locator('[data-testid^="my-action-item-row-"]')).toHaveCount(
		0,
	)
	await page.context().close()
})

// @e2e dashboard::list-upcoming-meetings-with-24h-highlight
// @e2e dashboard::navigate-to-meeting-detail-on-click
test('upcoming meetings lists scheduled meetings by date with their body, flags the one inside 24 hours, and opens a meeting on click', async ({
	page,
}) => {
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag} Gemeenteraad Zuidwaard`,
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
	const third = await meeting('Raad 3', 6 * DAY)
	const first = await meeting('Raad 1', 3 * HOUR)
	const second = await meeting('Raad 2', 3 * DAY)
	const past = await meeting('Raad vorige week', -7 * DAY)
	const draft = await meeting('Raad nog in concept', 2 * DAY, 'draft')

	const widget = await dashboardWidget(page, 'upcoming-meetings-list')
	const row = (o: Record<string, any>) =>
		widget.getByTestId(`upcoming-meeting-row-${idOf(o)}`)
	await expect(row(first)).toBeVisible({ timeout: 30_000 })
	await expect(row(second)).toBeVisible()
	await expect(row(third)).toBeVisible()
	await expect(row(past)).toHaveCount(0)
	await expect(row(draft)).toHaveCount(0)

	const ids = await order(widget.locator('[data-testid^="upcoming-meeting-row-"]'))
	const at = (o: Record<string, any>) =>
		ids.indexOf(`upcoming-meeting-row-${idOf(o)}`)
	expect(at(first)).toBeLessThan(at(second))
	expect(at(second)).toBeLessThan(at(third))

	// Only the meeting inside 24 hours carries the urgency highlight.
	await expect(row(first)).toHaveClass(/dashboard-list-widget__row--urgent/)
	await expect(
		row(first).locator('.dashboard-list-widget__badge--urgent'),
	).toBeVisible()
	for (const o of [second, third]) {
		await expect(row(o)).not.toHaveClass(/dashboard-list-widget__row--urgent/)
		await expect(
			row(o).locator('.dashboard-list-widget__badge--urgent'),
		).toHaveCount(0)
	}

	// Title, date, body name and agenda-item count on every row.
	for (const [o, title] of [
		[first, 'Raad 1'],
		[second, 'Raad 2'],
		[third, 'Raad 3'],
	] as const) {
		await expect(row(o).locator('.dashboard-list-widget__title')).toHaveText(
			`${tag}-${title}`,
		)
		await expect(row(o)).toContainText(`${tag} Gemeenteraad Zuidwaard`)
		await expect(row(o)).toContainText(/\d+ agenda items/)
		await expect(row(o).locator('.dashboard-list-widget__date')).not.toBeEmpty()
	}

	await row(second).click()
	await expect(page).toHaveURL(new RegExp(`/${idOf(second)}$`))
	await expect(
		page.getByRole('heading', { name: `${tag}-Raad 2`, level: 1 }),
	).toBeVisible({ timeout: 30_000 })
})
