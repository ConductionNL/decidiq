/*!
 * SPDX-FileCopyrightText: 2026 Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage: the meeting page in the simple structure
 * (meeting-detail-view REQ-SMP-001..004). Each test makes a fresh meeting in
 * the state the scenario names through the OpenRegister API, opens it in the
 * browser and reads the header: the one primary button, the What now card,
 * the step bar and the sentence that says who takes the next step.
 *
 * The CI instance runs on the full structure (tests/e2e/ci-seed.sh sets it),
 * so this file turns the setting to `simple` through the admin settings
 * endpoint and puts back what it found, as simple-structure-menu.spec.ts
 * does. The suite runs one worker, serially, so no other spec sees the change.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON, and what stops it. A page
 * that failed to build shows no button and no card, which is exactly what the
 * closed-meeting scenario asserts. So that test first sees the header and the
 * step bar drawn for the closed state, and only then reads the absences.
 *
 * @e2e openspec/specs/meeting-detail-view/spec.md#a-convened-meeting
 * @e2e openspec/specs/meeting-detail-view/spec.md#a-closed-meeting
 * @e2e openspec/specs/meeting-detail-view/spec.md#a-convened-meeting-that-is-ready
 * @e2e openspec/specs/meeting-detail-view/spec.md#a-paused-meeting
 * @e2e openspec/specs/meeting-detail-view/spec.md#a-member-opens-a-convened-meeting
 * @e2e openspec/specs/meeting-detail-view/spec.md#the-chair-opens-a-convened-meeting
 */

import type {
	APIRequestContext,
	Browser,
	Locator,
	Page,
	PlaywrightWorkerArgs,
} from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'

const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const SETTINGS_API = `${BASE}/index.php/apps/decidiq/api/settings`
const OCS_USERS = `${BASE}/ocs/v2.php/cloud/users`
const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'

/** Widget queries on this page are many and slow on a test instance. */
const SLOW = { timeout: 45_000 }

/** What a test created, deleted in reverse order afterwards. */
type Created = Array<{ schema: string; id: string }>

function basic(user: string, pass: string): string {
	return 'Basic ' + Buffer.from(`${user}:${pass}`).toString('base64')
}

async function adminApi(
	playwright: PlaywrightWorkerArgs['playwright'],
): Promise<APIRequestContext> {
	return playwright.request.newContext({
		extraHTTPHeaders: {
			Authorization: basic(ADMIN_USER, ADMIN_PASS),
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			'Content-Type': 'application/json',
		},
	})
}

/** Store a menu structure and return what the server kept. */
async function storeStructure(
	api: APIRequestContext,
	structure: string,
): Promise<string> {
	const saved = await api.post(SETTINGS_API, {
		data: { menu_structure: structure },
	})
	expect(saved.status(), `POST menu_structure=${structure}`).toBe(200)
	return String((await saved.json()).config.menu_structure)
}

function stamp(label: string): string {
	return `E2E ${label} ${Date.now()}-${Math.floor(Math.random() * 1e4)}`
}

/** Create a meeting in `lifecycle` with extra fields; returns its id and title. */
async function meetingIn(
	api: APIRequestContext,
	created: Created,
	lifecycle: string,
	extra: Record<string, unknown> = {},
): Promise<{ id: string; title: string }> {
	const title = stamp(`${lifecycle} meeting`)
	const resp = await api.post(`${OR}/meeting`, {
		data: {
			title,
			meetingType: 'regular',
			meetingMode: 'in-person',
			lifecycle,
			scheduledDate: new Date(Date.now() + 7 * 864e5).toISOString(),
			...extra,
		},
	})
	expect(
		resp.ok(),
		`create meeting: HTTP ${resp.status()} ${await resp.text()}`,
	).toBe(true)
	const body = await resp.json()
	const id = String(body?.id ?? body?.['@self']?.id)
	expect(id, 'create meeting: no id').toBeTruthy()
	created.push({ schema: 'meeting', id })
	return { id, title }
}

async function cleanUp(api: APIRequestContext, created: Created): Promise<void> {
	for (const { schema, id } of [...created].reverse()) {
		await api.delete(`${OR}/${schema}/${id}`).catch(() => null)
	}
}

/** Open a meeting and wait until its header and step bar are drawn. */
async function openMeeting(
	page: Page,
	meeting: { id: string; title: string },
): Promise<{ header: Locator; bar: Locator }> {
	await page.goto(`${BASE}/apps/decidiq/meetings/${meeting.id}`)
	await expect(
		page.getByRole('heading', { level: 1, name: meeting.title }),
	).toBeVisible(SLOW)
	const bar = page.getByTestId('meeting-step-bar')
	await expect(bar).toBeVisible(SLOW)
	return { header: page.getByTestId('cn-detail-page-header'), bar }
}

/** The word a step of the bar carries: Done, Now or Next. */
function step(bar: Locator, state: string): Locator {
	return bar.getByTestId(`meeting-step-${state}`)
}

test.describe('The meeting page in the simple structure', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(240_000)

	let before = ''

	test.beforeAll(async ({ playwright }) => {
		const api = await adminApi(playwright)
		const current = await api.get(SETTINGS_API)
		expect(current.status(), 'GET /api/settings').toBe(200)
		before = String((await current.json()).menu_structure ?? '')
		expect(await storeStructure(api, 'simple')).toBe('simple')
		await api.dispose()
	})

	test.afterAll(async ({ playwright }) => {
		if (before === '') {
			return
		}
		const api = await adminApi(playwright)
		await storeStructure(api, before === 'full' ? 'full' : 'simple')
		await api.dispose()
	})

	// @e2e meeting-detail-view::a-convened-meeting
	test('a convened meeting offers Open meeting as the one primary button, asks before it opens, and keeps Close under More', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const created: Created = []
		try {
			const meeting = await meetingIn(api, created, 'scheduled')
			await openMeeting(page, meeting)

			const primary = page.getByTestId('cn-detail-page-primary-action')
			await expect(primary).toHaveCount(1)
			await expect(primary).toHaveText(/Open meeting/)

			// It asks first: a dialog, and cancelling it leaves the meeting convened.
			await primary.click()
			const dialog = page.getByRole('dialog')
			await expect(dialog).toBeVisible(SLOW)
			await dialog.getByRole('button', { name: /Cancel/ }).click()
			await expect(dialog).toBeHidden(SLOW)
			const stored = await (
				await api.get(`${OR}/meeting/${meeting.id}`)
			).json()
			expect(stored.lifecycle).toBe('scheduled')

			// Close is not a header button but an entry under More.
			await expect(
				page
					.getByTestId('cn-detail-page-header')
					.getByRole('button', { name: 'Close meeting', exact: true }),
			).toHaveCount(0)
			await page
				.getByTestId('cn-detail-page-actions')
				.getByRole('button', { name: 'More' })
				.click()
			await expect(
				page.getByRole('menuitem', { name: 'Close meeting' }),
			).toBeVisible(SLOW)
		} finally {
			await cleanUp(api, created)
			await api.dispose()
		}
	})

	// @e2e meeting-detail-view::a-closed-meeting
	test('a closed meeting shows no step button and no What now card', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const created: Created = []
		try {
			const meeting = await meetingIn(api, created, 'closed')
			const { header, bar } = await openMeeting(page, meeting)

			// The page is drawn, for the closed state: the pill and the bar say so.
			await expect(header).toContainText('Closed')
			await expect(step(bar, 'closed')).toContainText('Now')

			await expect(
				page.getByTestId('cn-detail-page-primary-action'),
			).toHaveCount(0)
			await expect(page.getByTestId('cn-detail-page-next-step')).toHaveCount(0)
		} finally {
			await cleanUp(api, created)
			await api.dispose()
		}
	})

	// @e2e meeting-detail-view::a-convened-meeting-that-is-ready
	test('a convened meeting with a published agenda, a sent convocation and a quorum has all three items ticked', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const created: Created = []
		try {
			const now = new Date().toISOString()
			const ready = await meetingIn(api, created, 'scheduled', {
				agendaPublishedAt: now,
				convocationSentAt: now,
				quorumWith: true,
			})
			await openMeeting(page, ready)

			const card = page.getByTestId('cn-detail-page-next-step')
			await expect(card).toContainText('What now? Get ready to open')
			const items = card.getByTestId('cn-next-step-item')
			await expect(items).toHaveCount(3)
			for (const label of [
				'Publish the agenda',
				'Send the convocation',
				'Reach the quorum',
			]) {
				const item = items.filter({ hasText: label })
				await expect(item).toHaveClass(/cn-next-step-card__item--done/)
				await expect(item).toContainText('Done')
			}
			await expect(card).not.toContainText('To do')
		} finally {
			await cleanUp(api, created)
			await api.dispose()
		}
	})

	// @e2e meeting-detail-view::a-paused-meeting
	test('a paused meeting has Draft and Convened done, In session current and Closed upcoming, and says the break', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const created: Created = []
		try {
			const meeting = await meetingIn(api, created, 'paused')
			const { bar } = await openMeeting(page, meeting)

			await expect(step(bar, 'draft')).toContainText('Done')
			await expect(step(bar, 'scheduled')).toContainText('Done')
			await expect(step(bar, 'opened')).toContainText('Now')
			await expect(step(bar, 'opened')).toHaveAttribute('aria-current', 'step')
			await expect(step(bar, 'closed')).toContainText('Next')
			await expect(bar.getByTestId('meeting-step-break')).toHaveText(
				'The meeting is paused.',
			)
		} finally {
			await cleanUp(api, created)
			await api.dispose()
		}
	})

	// @e2e meeting-detail-view::the-chair-opens-a-convened-meeting
	test('the chair (or an administrator) who is offered open does not see the chair-or-secretary sentence', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const created: Created = []
		try {
			const meeting = await meetingIn(api, created, 'scheduled')
			const offered = await api.get(
				`${BASE}/index.php/apps/decidiq/api/meetings/${meeting.id}/transitions`,
			)
			expect(offered.ok(), 'GET transitions as admin').toBe(true)
			expect(JSON.stringify(await offered.json())).toContain('open')

			const { bar } = await openMeeting(page, meeting)
			// Wait for the bar's own answer: the request it makes, answered.
			await page
				.waitForResponse(
					(r) =>
						r.url().includes(`/api/meetings/${meeting.id}/transitions`),
					SLOW,
				)
				.catch(() => null)
			await expect(step(bar, 'scheduled')).toContainText('Now')
			await expect(bar.getByTestId('meeting-step-who')).toHaveCount(0)
		} finally {
			await cleanUp(api, created)
			await api.dispose()
		}
	})

	// @e2e meeting-detail-view::a-member-opens-a-convened-meeting
	test('a member who is not chair or secretary is told who takes the next step, and Open meeting is refused by the server', async ({
		browser,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const created: Created = []
		const user = `e2e-member-${Date.now()}`
		const pass = `E2e-${Math.random().toString(36).slice(2)}-Pw!9`
		let member: Awaited<ReturnType<Browser['newContext']>> | null = null
		try {
			const made = await api.post(OCS_USERS, {
				data: { userid: user, password: pass },
			})
			expect(made.ok(), `create user: HTTP ${made.status()}`).toBe(true)

			const meeting = await meetingIn(api, created, 'scheduled')
			member = await browser.newContext({
				storageState: { cookies: [], origins: [] },
			})
			const page = await member.newPage()
			await page.goto(`${BASE}/index.php/login`)
			await page.getByLabel('Account name or email').fill(user)
			await page.getByLabel('Password', { exact: true }).fill(pass)
			await page.getByRole('button', { name: 'Log in', exact: true }).click()
			await page.waitForURL((url) => !url.pathname.includes('/login'), SLOW)
			const { bar } = await openMeeting(page, meeting)
			// A new account gets the support dialog on its first visit; it takes every click.
			const support = page.getByRole('dialog', { name: 'Support Decidiq' })
			if (await support.isVisible().catch(() => false)) {
				await page.keyboard.press('Escape')
				await expect(support).toBeHidden(SLOW)
			}

			await expect(bar.getByTestId('meeting-step-who')).toHaveText(
				'Only the chair or the secretary of this meeting can take the next step.',
				SLOW,
			)

			// Pressing the button still goes to the server, which refuses it.
			const primary = page.getByTestId('cn-detail-page-primary-action')
			await expect(primary).toHaveText(/Open meeting/)
			await primary.click()
			const dialog = page.getByRole('dialog')
			await expect(dialog).toBeVisible(SLOW)
			const answer = page.waitForResponse(
				(r) =>
					r.url().includes(`/api/meetings/${meeting.id}/lifecycle`)
					&& r.request().method() === 'POST',
				SLOW,
			)
			await dialog
				.getByRole('button', { name: /Open meeting|Confirm|OK/ })
				.last()
				.click()
			const refused = await answer
			expect(refused.status()).toBeGreaterThanOrEqual(400)
			// The server's own refusal reaches the reader.
			await expect(
				page.getByText(
					'Only the chair or secretary of the meeting may change its stage.',
				),
			).toBeVisible(SLOW)
			const stored = await (
				await api.get(`${OR}/meeting/${meeting.id}`)
			).json()
			expect(stored.lifecycle).toBe('scheduled')
		} finally {
			await member?.close()
			await cleanUp(api, created)
			await api.delete(`${OCS_USERS}/${user}`).catch(() => null)
			await api.dispose()
		}
	})
})
