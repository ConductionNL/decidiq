/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The decision page and the motion page in the simple structure, in a
 * browser: the one primary button per state, the step bar and the what-now
 * card (decision-management REQ-SDP-001..005).
 *
 * tests/vitest/simpleDecisionPage.spec.js proves the manifest says the right
 * thing; this spec proves the page draws it for a real record in that state.
 *
 * The CI instance runs on the full structure (tests/e2e/ci-seed.sh sets it),
 * so the spec turns the setting to `simple` through the endpoint the admin
 * tab uses and puts back what it found. The suite runs one worker, serially.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON. A page that failed to load
 * shows no buttons at all, so "no other transition is a button" holds on an
 * empty header. Each test therefore first waits for the record's own title
 * and its state pill, and asserts the primary button PRESENT before it reads
 * any absence.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupAll,
	createObject,
	newLedger,
	OR,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const SETTINGS_API = '/index.php/apps/decidiq/api/settings'
const STORAGE_STATE = 'tests/e2e/.auth/admin.json'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

/** Every transition label the decision page and the motion page declare. */
const TRANSITIONS = [
	'Propose',
	'Start deliberation',
	'Open voting',
	'Record decision',
	'Enact',
	'Publish',
	'Record as adopted',
	'Record as rejected',
	'Mark as carried out',
	'Submit motion',
	'Start the debate',
	'Put to the vote',
	'Archive',
]

const ids: Record<string, string> = {}

/**
 * The CSRF token for a write.
 *
 * @param api The request context.
 */
async function requestToken(api: APIRequestContext): Promise<string> {
	const answer = await api.get('/index.php/csrftoken')
	return (await answer.json()).token
}

/**
 * Store a structure and read back what the server kept.
 *
 * @param api The request context.
 * @param structure `simple` or `full`.
 */
async function store(api: APIRequestContext, structure: string): Promise<string> {
	const saved = await api.post(SETTINGS_API, {
		headers: {
			requesttoken: await requestToken(api),
			'Content-Type': 'application/json',
		},
		data: { menu_structure: structure },
	})
	expect(saved.status(), `POST menu_structure=${structure}`).toBe(200)
	return String((await saved.json()).config.menu_structure)
}

/**
 * Open a record and wait until its header and state pill are drawn.
 *
 * @param page The page.
 * @param path The app path, e.g. `decisions/<id>`.
 * @param title The record's title.
 * @param pill The state pill's text.
 */
async function openRecord(
	page: Page,
	path: string,
	title: string,
	pill: string,
): Promise<void> {
	await page.goto(`/index.php/apps/decidiq/${path}`, {
		waitUntil: 'domcontentloaded',
	})
	const header = page.getByTestId('cn-detail-page-header')
	await expect(header.getByText(title).first()).toBeVisible({ timeout: 60_000 })
	await expect(header.getByTestId('cn-detail-page-pills').first()).toContainText(
		pill,
		{ timeout: 60_000 },
	)
}

/**
 * The buttons on the page whose text is one of the transition labels.
 *
 * @param page The page.
 */
async function transitionButtons(page: Page): Promise<string[]> {
	const texts = await page
		.locator(
			'[data-testid="cn-detail-page"] button:visible, [data-testid="cn-detail-page"] a.button-vue:visible',
		)
		.allInnerTexts()
	return texts
		.map((text) => text.trim())
		.filter((text) => TRANSITIONS.includes(text))
}

/**
 * The what-now card: a region named after its title.
 *
 * @param page The page.
 */
function whatNow(page: Page) {
	return page.getByRole('region', { name: /^What now\?/ })
}

test.describe('The simple decision and motion pages', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(300_000)

	let before = ''

	test.beforeAll(async ({ playwright, baseURL, browser }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		const current = await api.get(SETTINGS_API, {
			headers: { requesttoken: await requestToken(api) },
		})
		expect(current.status(), 'GET /api/settings').toBe(200)
		before = String((await current.json()).menu_structure ?? '')
		expect(await store(api, 'simple')).toBe('simple')
		await api.dispose()

		const page = await browser.newPage({ storageState: STORAGE_STATE })
		ids.deliberating = idOf(
			await createObject(page, ledger, 'decision', {
				title: `${tag} Besluit in beraad`,
				decisionType: 'resolution',
				lifecycle: 'deliberating',
			}),
		)
		ids.voting = idOf(
			await createObject(page, ledger, 'decision', {
				title: `${tag} Besluit in stemming`,
				decisionType: 'resolution',
				lifecycle: 'voting',
			}),
		)
		ids.draft = idOf(
			await createObject(page, ledger, 'decision', {
				title: `${tag} Concept met tekst`,
				decisionType: 'resolution',
				text: 'Het college besluit de verordening vast te stellen.',
				proposer: 'Wethouder De Vries',
				legalBasis: 'Gemeentewet art. 147',
			}),
		)
		const decided = await createObject(page, ledger, 'decision', {
			title: `${tag} Vastgesteld, nog niet openbaar`,
			decisionType: 'resolution',
			decisionDate: '2026-11-05',
			outcome: 'adopted',
			lifecycle: 'decided',
		})
		ids.enacted = idOf(decided)
		const enacted = await page.request.patch(`${OR}/decision/${ids.enacted}`, {
			headers: await writeHeaders(page),
			data: { lifecycle: 'enacted', enactedAt: '2026-11-12T10:00:00Z' },
		})
		expect(enacted.status(), await enacted.text()).toBeLessThan(300)
		ids.motion = idOf(
			await createObject(page, ledger, 'decision', {
				title: `${tag} Motie in stemming`,
				decisionType: 'motion',
				proposer: 'Raadslid Jansen',
				lifecycle: 'voting',
			}),
		)
		await page.close()
	})

	test.afterAll(async ({ playwright, baseURL, browser }) => {
		const page = await browser.newPage({ storageState: STORAGE_STATE })
		await cleanupAll(page, ledger)
		await page.close()
		if (before === '') {
			return
		}
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		await store(api, before === 'full' ? 'full' : 'simple')
		await api.dispose()
	})

	// @e2e decision-management::a-decision-in-deliberation
	test('a decision in deliberation offers Open voting and no other transition', async ({
		page,
	}) => {
		await openRecord(
			page,
			`decisions/${ids.deliberating}`,
			`${tag} Besluit in beraad`,
			'Deliberating',
		)
		const card = whatNow(page)
		await expect(card.getByRole('button')).toHaveText('Open voting', {
			timeout: 30_000,
		})
		expect(await transitionButtons(page)).toEqual(['Open voting'])
	})

	// @e2e decision-management::a-decision-in-voting
	test('the step bar of a decision in voting marks three steps done and Voting current', async ({
		page,
	}) => {
		await openRecord(
			page,
			`decisions/${ids.voting}`,
			`${tag} Besluit in stemming`,
			'Voting',
		)
		const bar = page.getByRole('navigation', { name: 'Steps of this decision' })
		await expect(bar).toBeVisible({ timeout: 30_000 })
		// Each step says its state in words, the same words a screen reader hears.
		await expect(bar.getByRole('listitem')).toHaveText([
			/Draft\s*Done/,
			/Proposed\s*Done/,
			/Deliberating\s*Done/,
			/Voting\s*Now/,
			/Decision taken\s*Next/,
			/Enacted\s*Next/,
			/Archived\s*Next/,
		])
		await expect(bar.getByTestId('decision-step-voting')).toHaveClass(
			/decision-steps__step--current/,
		)
	})

	// @e2e decision-management::a-draft-with-its-text-written
	test('a draft with its text, proposer and legal basis ticks all three items', async ({
		page,
	}) => {
		await openRecord(
			page,
			`decisions/${ids.draft}`,
			`${tag} Concept met tekst`,
			'Draft',
		)
		const card = page.getByRole('region', {
			name: 'What now? Finish the proposal',
		})
		await expect(card).toBeVisible({ timeout: 30_000 })
		await expect(card.getByRole('listitem')).toHaveText([
			/Write the text\s*Done/,
			/Name the proposer\s*Done/,
			/Give the legal basis\s*Done/,
		])
	})

	// @e2e decision-management::an-enacted-decision-that-is-not-public
	test('an enacted decision that is not public offers Publish, and asks first', async ({
		page,
	}) => {
		await openRecord(
			page,
			`decisions/${ids.enacted}`,
			`${tag} Vastgesteld, nog niet openbaar`,
			'Enacted',
		)
		const action = whatNow(page).getByRole('button')
		await expect(action).toHaveText('Publish', { timeout: 30_000 })
		await action.click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		// Asking means nothing was published yet: cancel, and the record is
		// still not public.
		await dialog.getByRole('button', { name: /cancel/i }).click()
		await expect(dialog).toHaveCount(0, { timeout: 15_000 })
		const stored = await page.request.get(`${OR}/decision/${ids.enacted}`)
		expect((await stored.json()).isPublished ?? '').not.toBe('public')
	})

	// @e2e decision-management::a-motion-in-voting
	test('a motion in voting offers Record as adopted, with Record as rejected beside it', async ({
		page,
	}) => {
		await openRecord(
			page,
			`motions/${ids.motion}`,
			`${tag} Motie in stemming`,
			'Voting',
		)
		await expect(whatNow(page).getByRole('button')).toHaveText(
			'Record as adopted',
			{
				timeout: 30_000,
			},
		)
		const header = page.getByTestId('cn-detail-page-header')
		await expect(
			header.getByRole('button', { name: 'Record as rejected' }),
		).toBeVisible()
		expect((await transitionButtons(page)).sort()).toEqual([
			'Record as adopted',
			'Record as rejected',
		])
	})
})
