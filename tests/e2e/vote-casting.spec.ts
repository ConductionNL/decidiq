/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: casting a vote on a motion page, the live tally per role,
 * a show-of-hands result and a roll call recorded by name (vote-casting).
 *
 * Fixtures: one meeting with chair1 (chair), griffier1 (secretary) and three
 * members (two of party "GroenLinks", one of "VVD"), none of them Nextcloud
 * admins; three deliberating motions in that meeting, one per kind of round.
 *
 * @spec openspec/specs/vote-casting/spec.md
 */

import type { APIRequestContext, Browser, Page, Playwright } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomBytes } from 'node:crypto'
import { BASE_URL as BASE } from './base-url.ts'
import { signInAs, widgetOn } from './support/sign-in.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const APP = `${BASE}/index.php/apps/decidiq/api`

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
const users = {
	chair1: `${tag}-chair1`.slice(0, 60),
	griffier1: `${tag}-griffier1`.slice(0, 60),
	member1: `${tag}-member1`.slice(0, 60),
	member2: `${tag}-member2`.slice(0, 60),
	member3: `${tag}-member3`.slice(0, 60),
}
const ids: Record<string, string> = {}

/**
 * The id of an OpenRegister object.
 *
 * @param o The object.
 */
function idOf(o: { id?: string; '@self'?: { id?: string } }): string {
	return o?.id ?? o?.['@self']?.id ?? ''
}

/**
 * Basic-auth headers for the admin.
 */
function adminHeaders(): Record<string, string> {
	return {
		Authorization:
			'Basic ' + Buffer.from(`${ADMIN_USER}:${ADMIN_PASS}`).toString('base64'),
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
	}
}

/**
 * An API context signed in as one of the fixture users.
 *
 * @param playwright The Playwright fixture.
 * @param uid The user.
 */
function as(playwright: Playwright, uid: string): Promise<APIRequestContext> {
	return playwright.request.newContext({
		httpCredentials: { username: uid, password, send: 'always' },
		extraHTTPHeaders: { Accept: 'application/json', 'OCS-APIRequest': 'true' },
		storageState: { cookies: [], origins: [] },
	})
}

/**
 * The voting round widget of a motion, opened as one of the fixture users.
 *
 * @param browser The Playwright browser.
 * @param uid The user.
 * @param motion The motion id.
 */
async function panelAs(browser: Browser, uid: string, motion: string) {
	const page: Page = await signInAs(browser, uid, password)
	await page.goto(`${BASE}/index.php/apps/decidiq/motions/${motion}`)
	await widgetOn(page, 'motion-voting-round')
	const panel = page.getByTestId('motion-voting-round-tab')
	await expect(panel).toBeVisible({ timeout: 20_000 })
	await expect(panel.getByText('Loading…')).toHaveCount(0, { timeout: 20_000 })
	return { page, panel }
}

/**
 * The chair opens a round on a motion through the panel's own dialog.
 *
 * @param browser The Playwright browser.
 * @param motion The motion id.
 * @param method The voting method's label in the dialog.
 */
async function chairOpens(browser: Browser, motion: string, method: string) {
	const { page, panel } = await panelAs(browser, users.chair1, motion)
	await panel.getByRole('button', { name: 'Open voting round' }).click()
	const dialog = page.getByRole('dialog', { name: 'Open voting round' })
	await dialog.getByLabel('Voting method').selectOption({ label: method })
	await dialog.getByRole('button', { name: 'Open', exact: true }).click()
	await expect(
		panel.getByRole('button', { name: 'Close voting round' }),
	).toBeVisible({ timeout: 15_000 })
	return { page, panel }
}

/**
 * The chair closes the open round from the panel.
 *
 * @param page The chair's page.
 * @param panel The chair's voting round widget.
 */
async function chairCloses(page: Page, panel: ReturnType<Page['getByTestId']>) {
	await panel.getByRole('button', { name: 'Close voting round' }).click()
	await panel
		.getByRole('dialog')
		.getByRole('button', { name: 'Close', exact: true })
		.click()
	await expect(
		panel.getByRole('button', { name: 'Close voting round' }),
	).toHaveCount(0, { timeout: 15_000 })
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	for (const uid of Object.values(users)) {
		const resp = await page.request.post(
			`${BASE}/ocs/v2.php/cloud/users?format=json`,
			{ headers: adminHeaders(), data: { userid: uid, password } },
		)
		expect(resp.ok(), `provisioning ${uid}: ${await resp.text()}`).toBe(true)
	}
	ids.body = idOf(
		await createObject(page, ledger, 'governance-body', {
			name: `${tag}-raad`,
			bodyType: 'legislative',
		}),
	)
	ids.meeting = idOf(
		await createObject(page, ledger, 'meeting', {
			title: `${tag}-Raad 12 maart`,
			meetingType: 'regular',
			scheduledDate: '2026-03-12T19:30:00Z',
			lifecycle: 'opened',
			governanceBody: ids.body,
		}),
	)
	const roles: Array<[string, string, string]> = [
		[users.chair1, 'chair', ''],
		[users.griffier1, 'secretary', ''],
		[users.member1, 'member', 'GroenLinks'],
		[users.member2, 'member', 'GroenLinks'],
		[users.member3, 'member', 'VVD'],
	]
	for (const [uid, role, party] of roles) {
		ids[uid] = idOf(
			await createObject(page, ledger, 'participant', {
				displayName: uid,
				role,
				nextcloudUserId: uid,
				governanceBody: ids.body,
				attendanceStatus: 'present',
				...(party ? { party } : {}),
			}),
		)
	}
	for (const key of ['cast', 'hands', 'roll']) {
		ids[key] = idOf(
			await createObject(page, ledger, 'decision', {
				decisionType: 'motion',
				title: `${tag}-motion-${key}`,
				lifecycle: 'deliberating',
				meeting: ids.meeting,
			}),
		)
	}
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	for (const uid of Object.values(users)) {
		await page.request
			.delete(`${BASE}/ocs/v2.php/cloud/users/${uid}?format=json`, {
				headers: adminHeaders(),
			})
			.catch(() => undefined)
	}
	await page.close()
})

// @e2e vote-casting::participant-casts-a-vote
// @e2e vote-casting::colour-blind-user-can-identify-their-selected-vote
// @e2e vote-casting::participant-changes-their-vote-before-the-round-closes
test('a member casts a vote, sees it marked in text and changes it before the close', async ({
	browser,
}) => {
	const chair = await chairOpens(browser, ids.cast, 'For / Against / Abstain')
	await chair.page.context().close()

	const { page, panel } = await panelAs(browser, users.member1, ids.cast)
	const against = panel.getByTestId('vote-against')
	const forBtn = panel.getByTestId('vote-for')
	await against.click()
	await expect(panel.getByText('Your vote has been recorded.')).toBeVisible()
	// The chosen option is named in text, not by its colour alone.
	await expect(panel.getByTestId('own-vote')).toHaveText('Your vote: Against')
	await expect(against).toHaveText(/✓\s*Against/)
	await expect(against).toHaveAttribute('aria-pressed', 'true')
	await expect(forBtn).toHaveAttribute('aria-pressed', 'false')

	// WHEN the member picks For while the round is still open.
	await forBtn.click()
	await expect(panel.getByTestId('own-vote')).toHaveText('Your vote: For')
	await expect(forBtn).toHaveAttribute('aria-pressed', 'true')
	await expect(against).not.toHaveText(/✓/)
	// One ballot, now For: the member's own count still reads one cast.
	await expect(panel.getByText(/Cast: 1 \/ \d+/)).toBeVisible({ timeout: 15_000 })
	await page.context().close()
})

// @e2e vote-casting::keyboard-user-casts-a-vote
test('a keyboard user tabs to For and presses Enter', async ({ browser }) => {
	const { page, panel } = await panelAs(browser, users.member2, ids.cast)
	const forBtn = panel.getByTestId('vote-for')
	await expect(forBtn).toBeVisible()
	let reached = false
	for (let i = 0; i < 120 && !reached; i++) {
		await page.keyboard.press('Tab')
		reached = await forBtn.evaluate((el) => el === document.activeElement)
	}
	expect(reached, 'Tab reaches the For button').toBe(true)
	await page.keyboard.press('Enter')
	await expect(panel.getByText('Your vote has been recorded.')).toBeVisible()
	await expect(panel.getByTestId('own-vote')).toHaveText('Your vote: For')
	await page.context().close()
})

// @e2e live-voting-projection::chair-copies-projection-url-during-voting
test('the chair copies the projection link of the open round', async ({
	browser,
}) => {
	const { page, panel } = await panelAs(browser, users.chair1, ids.cast)
	await page.context().grantPermissions(['clipboard-read', 'clipboard-write'])
	await panel.getByTestId('copy-projection-link').click()
	await expect(page.getByText('Link copied')).toBeVisible()
	const copied = await page.evaluate(() => navigator.clipboard.readText())
	expect(copied).toMatch(/\/apps\/decidiq\/projection\/[0-9a-f-]{36}$/)
	await page.context().close()
})

// @e2e live-voting-projection::chair-shows-an-open-round-on-the-projector
test('the chair shows the open round on the public projector page', async ({
	browser,
}) => {
	const { page, panel } = await panelAs(browser, users.chair1, ids.cast)
	await page.context().grantPermissions(['clipboard-read', 'clipboard-write'])
	await panel.getByTestId('show-on-projector').click()
	await expect(
		page.getByText('The vote is now shown on the projector page'),
	).toBeVisible()
	await panel.getByTestId('copy-projection-link').click()
	const link = await page.evaluate(() => navigator.clipboard.readText())
	const anonymous = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const projector = await anonymous.newPage()
	await projector.goto(link)
	await expect(projector.getByTestId('projection-tile-for')).toBeVisible()
	await anonymous.close()
	await page.context().close()
})

// @e2e vote-casting::chair-sees-partial-results-during-voting
// @e2e vote-casting::member-sees-count-only-during-voting
test('the chair sees the split while the round is open, a member only the count', async ({
	browser,
	playwright,
}) => {
	const m3 = await as(playwright, users.member3)
	const rounds = await (
		await (
			await playwright.request.newContext({
				extraHTTPHeaders: adminHeaders(),
				storageState: { cookies: [], origins: [] },
			})
		).get(
			`${BASE}/index.php/apps/openregister/api/objects/decidiq/voting-round?_relations_contains=${ids.cast}&_limit=10`,
		)
	).json()
	const open = (rounds.results ?? []).find((r: any) => !r.closedAt)
	expect(open?.id, 'the round opened on the motion').toBeTruthy()
	ids.castRound = open.id
	const cast = await m3.post(`${APP}/voting-rounds/${open.id}/cast`, {
		data: { value: 'abstain' },
	})
	expect(cast.status(), await cast.text()).toBeLessThan(300)
	await m3.dispose()

	// member1 For, member2 For, member3 Abstain.
	const chair = await panelAs(browser, users.chair1, ids.cast)
	const chairTally = chair.panel.locator('.decidiq-tally')
	await expect(chairTally).toContainText(/Cast: 3 \/ \d+/, {
		timeout: 15_000,
	})
	await expect(chairTally).toContainText('For: 2, against: 0, abstain: 1')
	await chair.page.context().close()

	const member = await panelAs(browser, users.member1, ids.cast)
	const memberTally = member.panel.locator('.decidiq-tally')
	await expect(memberTally).toContainText(/Cast: 3 \/ \d+/, {
		timeout: 15_000,
	})
	await expect(memberTally).not.toContainText('against')
	await member.page.context().close()
})

// @e2e vote-casting::vote-is-rejected-after-round-closes
test('a vote sent after the chair closed the round is refused on screen', async ({
	browser,
}) => {
	// The member's page still shows the open round with its buttons.
	const member = await panelAs(browser, users.member1, ids.cast)
	await expect(member.panel.getByTestId('vote-against')).toBeVisible()

	const chair = await panelAs(browser, users.chair1, ids.cast)
	await chairCloses(chair.page, chair.panel)
	await expect(chair.panel.getByText(/Adopted/i).first()).toBeVisible({
		timeout: 15_000,
	})
	await chair.page.context().close()

	await member.panel.getByTestId('vote-against').click()
	await expect(member.panel.getByRole('alert')).toBeVisible({ timeout: 15_000 })
	await expect(member.panel.getByText('Your vote: Against')).toHaveCount(0)
	await member.page.context().close()
})

// @e2e vote-casting::chair-records-show-of-hands-result
// @e2e vote-casting::totals-survive-the-close
test('the chair saves a show-of-hands result and the totals survive the close', async ({
	browser,
}) => {
	const { page, panel } = await chairOpens(browser, ids.hands, 'Show of hands')
	// A show-of-hands round has no vote buttons.
	await expect(panel.getByTestId('vote-for')).toHaveCount(0)
	// More hands than members present is refused, with the reason on screen.
	await panel.getByLabel('Votes for').fill('14')
	await panel.getByLabel('Votes against').fill('9')
	await panel.getByLabel('Abstentions').fill('2')
	await panel.getByRole('button', { name: 'Save result' }).click()
	await expect(panel.getByTestId('show-of-hands-error')).toContainText(
		'exceed the number of active participants',
	)
	await expect(panel.getByText('For: 0, against: 0, abstain: 0')).toBeVisible()

	await panel.getByLabel('Votes for').fill('3')
	await panel.getByLabel('Votes against').fill('1')
	await panel.getByLabel('Abstentions').fill('1')
	const [saved] = await Promise.all([
		page.waitForResponse((r) => r.url().includes('/tally')),
		panel.getByRole('button', { name: 'Save result' }).click(),
	])
	expect(saved.status()).toBe(200)
	await expect(panel.getByTestId('show-of-hands-error')).toHaveCount(0)
	await expect(panel.getByText('For: 3, against: 1, abstain: 1')).toBeVisible({
		timeout: 15_000,
	})
	await chairCloses(page, panel)
	await expect(panel.getByText('For: 3, against: 1, abstain: 1')).toBeVisible({
		timeout: 15_000,
	})
	await expect(panel.getByText(/Adopted/i).first()).toBeVisible()
	await page.reload()
	await widgetOn(page, 'motion-voting-round')
	await expect(
		page
			.getByTestId('motion-voting-round-tab')
			.getByText('For: 3, against: 1, abstain: 1'),
	).toBeVisible({ timeout: 20_000 })
	await page.context().close()
})

// @e2e vote-casting::the-chair-opens-a-roll-call
test('a roll call shows the chair the entry sheet and a member no vote buttons', async ({
	browser,
}) => {
	const chair = await chairOpens(browser, ids.roll, 'Roll call, recorded by name')
	await expect(chair.panel.getByTestId('recorded-votes-open')).toHaveText(
		/Record votes by name/,
	)
	await chair.page.context().close()

	const member = await panelAs(browser, users.member1, ids.roll)
	await expect(member.panel.getByTestId('roll-call-notice')).toBeVisible()
	await expect(member.panel.getByTestId('vote-for')).toHaveCount(0)
	await expect(member.panel.getByTestId('recorded-votes-open')).toHaveCount(0)
	await member.page.context().close()
})

// @e2e vote-casting::the-griffier-enters-a-paper-roll-call
// @e2e vote-casting::a-whole-party-at-once
// @e2e vote-casting::a-correction-does-not-double-count
// @e2e vote-casting::the-recorded-votes-decide-the-motion
test('the secretary records the roll call by party and by name, the close decides the motion', async ({
	browser,
}) => {
	const { page, panel } = await panelAs(browser, users.griffier1, ids.roll)
	await panel.getByTestId('recorded-votes-open').click()
	const sheet = page.getByTestId('recorded-votes-modal')
	await expect(sheet).toBeVisible()

	// GroenLinks (member1, member2) for, all at once.
	const party = sheet.getByTestId('recorded-votes-party-control')
	const partyBox = party.getByRole('combobox', { name: 'Party', exact: true })
	await partyBox.focus()
	await partyBox.fill('GroenLinks')
	await page.keyboard.press('Enter')
	const valueBox = party.getByRole('combobox', { name: 'Vote of the party' })
	await valueBox.focus()
	await valueBox.fill('For')
	await page.keyboard.press('Enter')
	await party.getByTestId('recorded-votes-party-apply').click()
	for (const uid of [users.member1, users.member2]) {
		await expect(
			sheet
				.getByTestId(`recorded-votes-member-${ids[uid]}`)
				.getByRole('radio', { name: 'For', exact: true }),
		).toBeChecked()
	}
	// The VVD member has no choice until one is set.
	const vvd = sheet.getByTestId(`recorded-votes-member-${ids[users.member3]}`)
	await expect(
		vvd.getByRole('radio', { name: 'Against', exact: true }),
	).not.toBeChecked()
	await vvd.getByText('Against', { exact: true }).click()
	await sheet.getByRole('button', { name: 'Save votes' }).click()
	await expect(sheet).toHaveCount(0, { timeout: 15_000 })
	await expect(panel.getByText('For: 2, against: 1, abstain: 0')).toBeVisible({
		timeout: 15_000,
	})

	// A correction: the VVD member abstained after all. One vote, not two.
	await panel.getByTestId('recorded-votes-open').click()
	const again = page.getByTestId('recorded-votes-modal')
	const vvd2 = again.getByTestId(`recorded-votes-member-${ids[users.member3]}`)
	await vvd2.getByText('Abstain', { exact: true }).click()
	for (const uid of [users.member1, users.member2]) {
		const row = again.getByTestId(`recorded-votes-member-${ids[uid]}`)
		if (
			!(await row.getByRole('radio', { name: 'For', exact: true }).isChecked())
		) {
			await row.getByText('For', { exact: true }).click()
		}
	}
	await again.getByRole('button', { name: 'Save votes' }).click()
	await expect(again).toHaveCount(0, { timeout: 15_000 })
	await expect(panel.getByText('For: 2, against: 0, abstain: 1')).toBeVisible({
		timeout: 15_000,
	})
	await expect(panel.getByText(/Cast: 3 \/ \d+/)).toBeVisible()

	// The secretary closes; the recorded votes decide the motion.
	await chairCloses(page, panel)
	await expect(panel.getByText('For: 2, against: 0, abstain: 1')).toBeVisible({
		timeout: 15_000,
	})
	await expect(panel.getByText(/Adopted/i).first()).toBeVisible()
	await page.context().close()
})
