/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a motion's stage on its own page, moved on by the chair of
 * its meeting and withdrawn by the member who submitted it, and the motions
 * list filtered on stage with a badge per row (motion-management).
 *
 * Fixtures: one council with chair1 (chair) and member1 (member), neither of
 * them Nextcloud admins, and one opened meeting of it. Motions are linked to
 * that meeting, so the chair's authority is the meeting role, not admin.
 * member1's motions are created by member1 (she is their owner, the
 * submitter); the administrator walks them to the stage a test needs.
 *
 * @spec openspec/specs/motion-management/spec.md
 */

import type { Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomBytes } from 'node:crypto'
import { BASE_URL as BASE } from './base-url.ts'
import { signInAs, widgetOn } from './support/sign-in.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'
const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const password = `Dq-${randomBytes(12).toString('hex')}-Pw1!`
const users = {
	chair1: `${tag}-chair1`.slice(0, 60),
	member1: `${tag}-member1`.slice(0, 60),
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
 * Walk a motion along its lifecycle as the administrator, one declared edge
 * at a time, the way the stage buttons move it.
 *
 * @param page   The admin's page.
 * @param id     The motion.
 * @param stages The stages to pass through, in order.
 */
async function walk(page: Page, id: string, stages: string[]): Promise<void> {
	const headers = await writeHeaders(page)
	for (const lifecycle of stages) {
		const moved = await page.request.patch(`${OR}/decision/${id}`, {
			headers,
			data: { lifecycle },
		})
		expect(
			moved.status(),
			`moving ${id} to ${lifecycle}: ${await moved.text()}`,
		).toBeLessThan(300)
	}
}

/**
 * A motion submitted by member1: created by her (she owns it, so she is its
 * submitter) and walked by the administrator to the stage the test needs.
 *
 * @param browser The Playwright browser.
 * @param title   The motion's title.
 * @param stages  The stages after draft to walk it through.
 */
async function memberMotion(
	browser: Browser,
	title: string,
	stages: string[],
): Promise<string> {
	const member = await signInAs(browser, users.member1, password)
	const motion = await createObject(member, ledger, 'decision', {
		decisionType: 'motion',
		title,
		proposer: users.member1,
		meeting: ids.meeting,
	})
	await member.context().close()
	const admin = await browser.newPage()
	await walk(admin, idOf(motion), stages)
	await admin.close()
	return idOf(motion)
}

/**
 * A motion page signed in as one of the fixture users, with its Stage widget
 * loaded.
 *
 * @param browser The Playwright browser.
 * @param uid     The user.
 * @param motion  The motion id.
 */
async function stageAs(browser: Browser, uid: string, motion: string) {
	const page = await signInAs(browser, uid, password)
	await page.goto(`${BASE}/index.php/apps/decidiq/motions/${motion}`)
	await widgetOn(page, 'motion-stage')
	const stage = page.getByTestId('motion-stage-tab')
	await expect(stage).toBeVisible({ timeout: 20_000 })
	return { page, stage }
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
	for (const [uid, role] of [
		[users.chair1, 'chair'],
		[users.member1, 'member'],
	]) {
		await createObject(page, ledger, 'participant', {
			displayName: uid,
			role,
			nextcloudUserId: uid,
			governanceBody: ids.body,
			attendanceStatus: 'present',
		})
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

// @e2e motion-management::chair-starts-debate-on-a-motion
// @e2e motion-management::user-views-motion-detail
test('the chair of the meeting starts the debate and the motion page shows it in debate', async ({
	browser,
}) => {
	const motion = await memberMotion(browser, `${tag}-debat`, ['proposed'])
	const { page, stage } = await stageAs(browser, users.chair1, motion)
	await expect(page.getByTestId('motion-stage')).toHaveText('Submitted')
	await stage.getByRole('button', { name: 'Start the debate' }).click()
	await expect(page.getByTestId('motion-stage')).toHaveText('In debate')

	// The stage is stored: a fresh load reads In debate and offers the next step.
	await page.reload()
	await widgetOn(page, 'motion-stage')
	await expect(page.getByTestId('motion-stage')).toHaveText('In debate', {
		timeout: 20_000,
	})
	await expect(
		stage.getByRole('button', { name: 'Put to the vote' }),
	).toBeVisible()
	await expect(
		stage.getByRole('button', { name: 'Start the debate' }),
	).toHaveCount(0)
	await page.context().close()
})

// @e2e motion-management::proposer-withdraws-their-motion-before-voting
// @e2e motion-management::withdrawn-motion-is-shown-as-terminal-state
test('the proposer withdraws her motion in debate, which then offers no step and no vote', async ({
	browser,
}) => {
	const motion = await memberMotion(browser, `${tag}-intrekken`, [
		'proposed',
		'deliberating',
	])
	const { page, stage } = await stageAs(browser, users.member1, motion)
	await expect(page.getByTestId('motion-stage')).toHaveText('In debate')
	// The proposer is offered Withdraw only, not the chair's steps.
	await expect(stage.getByRole('button')).toHaveCount(1)
	await stage.getByRole('button', { name: 'Withdraw motion' }).click()
	await expect(page.getByTestId('motion-stage')).toHaveText('Withdrawn')
	await expect(stage.getByRole('button')).toHaveCount(0)
	await page.context().close()

	// The chair sees a terminal motion: no stage step and no voting round to open.
	const chair = await stageAs(browser, users.chair1, motion)
	await expect(chair.page.getByTestId('motion-stage')).toHaveText('Withdrawn')
	await expect(chair.stage.getByRole('button')).toHaveCount(0)
	await widgetOn(chair.page, 'motion-voting-round')
	const round = chair.page.getByTestId('motion-voting-round-tab')
	await expect(round).toBeVisible({ timeout: 20_000 })
	await expect(round.getByText('Loading…')).toHaveCount(0, { timeout: 20_000 })
	await expect(
		round.getByRole('button', { name: 'Open voting round' }),
	).toHaveCount(0)
	await chair.page.context().close()
})

// @e2e motion-management::proposer-cannot-withdraw-after-voting-starts
test('the proposer cannot withdraw a motion that is being voted on', async ({
	browser,
}) => {
	const motion = await memberMotion(browser, `${tag}-stemming`, [
		'proposed',
		'deliberating',
		'voting',
	])
	const { page, stage } = await stageAs(browser, users.member1, motion)
	await expect(page.getByTestId('motion-stage')).toHaveText('Being voted on')
	await expect(stage.getByRole('button', { name: 'Withdraw motion' })).toHaveCount(
		0,
	)

	// Asked directly, the server refuses too and the stage stays.
	const refused = await page.request.post(
		`${BASE}/index.php/apps/decidiq/api/motions/${motion}/transition`,
		{ headers: await writeHeaders(page), data: { newState: 'withdrawn' } },
	)
	expect(refused.status()).toBeGreaterThanOrEqual(400)
	await page.reload()
	await widgetOn(page, 'motion-stage')
	await expect(page.getByTestId('motion-stage')).toHaveText('Being voted on', {
		timeout: 20_000,
	})
	await page.context().close()
})

// @e2e motion-management::chair-sees-lifecycle-badge-on-each-motion
// @e2e motion-management::user-filters-motions-by-lifecycle
test('the motions list shows each stage as a badge and filters on the stage', async ({
	page,
}) => {
	for (const [key, lifecycle] of [
		['concept', 'draft'],
		['ingediend', 'proposed'],
		['debat', 'deliberating'],
	]) {
		await createObject(page, ledger, 'decision', {
			decisionType: 'motion',
			title: `${tag}-lijst-${key}`,
			lifecycle,
			meeting: ids.meeting,
		})
	}

	await page.goto(`${BASE}/index.php/apps/decidiq/motions`)
	await page.getByPlaceholder('Search in this list').fill(`${tag}-lijst`)
	const rowOf = (key: string) =>
		page.getByRole('row').filter({ hasText: `${tag}-lijst-${key}` })
	await expect(rowOf('concept')).toBeVisible({ timeout: 20_000 })
	await expect(
		page.getByRole('row').filter({ hasText: `${tag}-lijst-` }),
	).toHaveCount(3)
	// Each row carries its own stage as a badge in the Status column.
	await expect(rowOf('concept')).toContainText('draft')
	await expect(rowOf('ingediend')).toContainText('proposed')
	await expect(rowOf('debat')).toContainText('deliberating')

	// Ticking the submitted stage in the Status filter leaves only that motion.
	await page.getByRole('button', { name: 'Filter' }).click()
	const status = page.locator('.cn-index-sidebar__filter-group').filter({
		has: page.locator('.cn-index-sidebar__filter-label', {
			hasText: /^Status$/,
		}),
	})
	await status.getByRole('checkbox', { name: /proposed/ }).check({ force: true })
	await expect(rowOf('ingediend')).toBeVisible({ timeout: 20_000 })
	await expect(rowOf('concept')).toHaveCount(0, { timeout: 20_000 })
	await expect(rowOf('debat')).toHaveCount(0)
})
