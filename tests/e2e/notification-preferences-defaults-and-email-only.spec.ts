/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Notification preferences in the user settings dialog (p4-collaboration
 * REQ-NP-001).
 *
 * A fresh account that never saved its preferences opens the dialog and sees
 * the defaults: every event switch on, Nextcloud notification on, email off
 * (deliveryMethod in-app). It then switches "New meeting scheduled" off and
 * moves delivery to email only, saves, and after a reload the dialog shows
 * exactly that, read back from the server. The account is removed afterwards.
 *
 * Whether a later meeting-scheduled notice then stays out of the bell is the
 * hourly MeetingReminderJob's work; MeetingReminderServiceTest pins that the
 * job skips a member whose meetingCreated switch is off.
 *
 * @e2e openspec/specs/p4-collaboration/spec.md#scenario-default-preferences-created-on-first-access
 * @e2e openspec/specs/p4-collaboration/spec.md#scenario-user-saves-notification-preferences
 */
import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'

const ADMIN_USER = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASSWORD ?? 'admin'
const tag = `np${Date.now().toString(36)}`
const member = `${tag}-raadslid`
const password = `Pw-${tag}-Decidiq!2026`

const EVENTS = [
	'meetingCreated',
	'votingOpened',
	'decisionPublished',
	'taskAssigned',
	'commentMention',
]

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

/**
 * Sign in through the Nextcloud login form.
 *
 * @param page The page.
 */
async function signIn(page: Page): Promise<void> {
	await page.goto(`${BASE}/index.php/login`)
	await page.locator('#user').fill(member)
	await page.locator('#password').fill(password)
	await page
		.locator('form[name="login"] [type="submit"], button[type="submit"]')
		.first()
		.click()
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 30_000,
	})
}

/**
 * Open the user settings dialog on a list route and wait for the
 * notification section.
 *
 * @param page The page.
 */
async function openSettings(page: Page): Promise<void> {
	await page.goto(`${BASE}/index.php/apps/decidiq/decisions#user-settings`)
	await page
		.getByRole('dialog')
		.locator('[data-testid="notification-preferences-section"]')
		.waitFor({ state: 'visible', timeout: 30_000 })
}

/**
 * Flip a NcCheckboxRadioSwitch: its data-testid is the hidden <input>, so the
 * click is dispatched at the control (see user-settings.spec.ts).
 *
 * @param page The page.
 * @param testId The input's data-testid.
 * @param on The wanted state.
 */
async function setSwitch(page: Page, testId: string, on: boolean): Promise<void> {
	const input = page.locator(`[data-testid="${testId}"]`).first()
	if ((await input.isChecked()) !== on) {
		await input.dispatchEvent('click')
	}
	await expect(input).toBeChecked({ checked: on })
}

test.use({ storageState: { cookies: [], origins: [] } })

test.beforeAll(async ({ playwright }) => {
	const api = await playwright.request.newContext()
	const created = await api.post(`${BASE}/ocs/v2.php/cloud/users?format=json`, {
		headers: basic(ADMIN_USER, ADMIN_PASS),
		data: { userid: member, password },
	})
	expect(created.ok(), await created.text()).toBe(true)
	await api.dispose()
})

test.afterAll(async ({ playwright }) => {
	const api = await playwright.request.newContext()
	await api
		.delete(`${BASE}/ocs/v2.php/cloud/users/${member}?format=json`, {
			headers: basic(ADMIN_USER, ADMIN_PASS),
		})
		.catch(() => undefined)
	await api.dispose()
})

test.describe.configure({ mode: 'serial' })

// @e2e p4-collaboration::default-preferences-created-on-first-access
test('a new account sees every event on and Nextcloud notification as the only channel', async ({
	page,
}) => {
	await signIn(page)
	await openSettings(page)

	for (const event of EVENTS) {
		await expect(
			page.locator(`[data-testid="notification-toggle-${event}"]`).first(),
			`${event} defaults to on`,
		).toBeChecked()
	}
	await expect(
		page.locator('[data-testid="channel-in-app"]').first(),
	).toBeChecked()
	await expect(
		page.locator('[data-testid="channel-email"]').first(),
	).not.toBeChecked()

	// The server serves the same defaults for this account (deliveryMethod in-app).
	const pref = await (
		await page.request.get(
			`${BASE}/index.php/apps/decidiq/api/notification-preference`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
	).json()
	expect(pref).toMatchObject({
		meetingCreated: true,
		votingOpened: true,
		decisionPublished: true,
		taskAssigned: true,
		commentMention: true,
		deliveryMethod: 'in-app',
	})
})

// @e2e p4-collaboration::user-saves-notification-preferences
test('switching New meeting off and delivery to email only is saved and shown after a reload', async ({
	page,
}) => {
	await signIn(page)
	await openSettings(page)

	await setSwitch(page, 'notification-toggle-meetingCreated', false)
	await setSwitch(page, 'channel-email', true)
	await setSwitch(page, 'channel-in-app', false)
	await page.locator('[data-testid="notification-preferences-save"]').click()
	await expect(page.getByText('Notification preferences saved.')).toBeVisible()

	await page.reload()
	await page
		.getByRole('dialog')
		.locator('[data-testid="notification-preferences-section"]')
		.waitFor({ state: 'visible', timeout: 30_000 })
	await expect(
		page.locator('[data-testid="notification-toggle-meetingCreated"]').first(),
	).not.toBeChecked()
	await expect(
		page.locator('[data-testid="notification-toggle-votingOpened"]').first(),
	).toBeChecked()
	await expect(page.locator('[data-testid="channel-email"]').first()).toBeChecked()
	await expect(
		page.locator('[data-testid="channel-in-app"]').first(),
	).not.toBeChecked()

	const pref = await (
		await page.request.get(
			`${BASE}/index.php/apps/decidiq/api/notification-preference`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
	).json()
	expect(pref).toMatchObject({ meetingCreated: false, deliveryMethod: 'email' })
})
