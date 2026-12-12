/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the meeting lifecycle of p2-meeting-management (REQ-ML-001)
 * driven from the meeting page's stage buttons. Each step is the chair's
 * button on the Stage tab, which posts to POST /api/meetings/{id}/lifecycle;
 * the test asserts the stage the page shows after the step, and again after
 * a reload, so the step was stored and not only drawn.
 *
 * @spec openspec/specs/p2-meeting-management/spec.md
 */
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => o.id ?? o['@self']?.id

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * Create a meeting in the given stage and open its page.
 *
 * @param page The admin page
 * @param name Title suffix
 * @param lifecycle The stage the meeting starts in
 * @return The meeting's id
 */
async function meetingIn(page: Page, name: string, lifecycle: string): Promise<string> {
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-${name}`,
		meetingType: 'regular',
		meetingMode: 'in-person',
		scheduledDate: new Date().toISOString(),
		lifecycle,
	})
	const id = String(idOf(meeting))
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${id}`)
	await expect(page.getByTestId('meeting-stage')).toBeVisible({ timeout: 30_000 })
	return id
}

/**
 * Click one stage button and wait for the stage the page then shows, then
 * reload and read the stage again.
 *
 * @param page The page on the meeting
 * @param action The step
 * @param label The stage label expected after the step
 */
async function step(page: Page, action: string, label: RegExp): Promise<void> {
	await page.getByTestId(`meeting-stage-${action}`).click()
	await expect(page.getByTestId('meeting-stage')).toHaveText(label)
	await page.reload()
	await expect(page.getByTestId('meeting-stage')).toHaveText(label, { timeout: 30_000 })
}

// @e2e p2-meeting-management::schedule-a-draft-meeting
test('a draft meeting is convened with the Convene button', async ({ page }) => {
	await meetingIn(page, 'concept', 'draft')
	await expect(page.getByTestId('meeting-stage')).toHaveText(/draft/i)
	await expect(page.getByTestId('meeting-stage-open')).toHaveCount(0)
	await step(page, 'schedule', /convened/i)
})

// @e2e p2-meeting-management::open-a-scheduled-meeting
test('a convened meeting is opened by the chair', async ({ page }) => {
	await meetingIn(page, 'openen', 'scheduled')
	await step(page, 'open', /in session/i)
})

// @e2e p2-meeting-management::pause-an-open-meeting
// @e2e p2-meeting-management::resume-a-paused-meeting
test('an open meeting is paused and resumed', async ({ page }) => {
	await meetingIn(page, 'schorsen', 'opened')
	await step(page, 'pause', /paused/i)
	// A paused meeting offers resume, and no second pause.
	await expect(page.getByTestId('meeting-stage-pause')).toHaveCount(0)
	await step(page, 'resume', /in session/i)
	await expect(page.getByTestId('meeting-stage-resume')).toHaveCount(0)
})

// @e2e p2-meeting-management::adjourn-a-meeting
test('an open and a paused meeting are both adjourned', async ({ page }) => {
	await meetingIn(page, 'verdagen-open', 'opened')
	await step(page, 'adjourn', /adjourned/i)
	await meetingIn(page, 'verdagen-geschorst', 'paused')
	await step(page, 'adjourn', /adjourned/i)
	// An adjourned meeting can be opened again.
	await expect(page.getByTestId('meeting-stage-open')).toBeVisible()
})

// @e2e p2-meeting-management::close-a-meeting-from-multiple-valid-states
// @e2e p2-meeting-management::reject-invalid-transition
test('a meeting closes from each valid stage, and a closed meeting goes nowhere', async ({ page }) => {
	let lastId = ''
	for (const from of ['scheduled', 'opened', 'paused', 'adjourned']) {
		lastId = await meetingIn(page, `sluiten-${from}`, from)
		await step(page, 'close', /closed/i)
		// Terminal: no step is offered on a closed meeting.
		await expect(page.getByTestId('meeting-stage-tab').getByRole('button')).toHaveCount(0)
	}

	// Asking the server to open the closed meeting anyway is refused with 422
	// and a message, and the page still reads Closed.
	const refused = await page.request.post(
		`${BASE}/index.php/apps/decidiq/api/meetings/${lastId}/lifecycle`,
		{ headers: await writeHeaders(page), data: { action: 'open' } },
	)
	const answer = { status: refused.status(), body: await refused.json().catch(() => ({})) }
	expect(answer.status).toBe(422)
	expect(String(answer.body.message ?? '')).not.toBe('')
	await page.reload()
	await expect(page.getByTestId('meeting-stage')).toHaveText(/closed/i, { timeout: 30_000 })
})
