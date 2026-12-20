/*!
 * SPDX-FileCopyrightText: 2026 Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage: the dashboard and the lists in the simple structure
 * (dashboard REQ-SLD-001..003). The attention card shows only while a
 * decision is open for voting and opens Decisions on that filter, the open
 * commitments' "View all" opens Commitments on `lifecycle=open`, and the
 * proposals list leads with five counted views.
 *
 * The CI instance runs on the full structure (tests/e2e/ci-seed.sh sets it),
 * so this file turns the setting to `simple` through the admin settings
 * endpoint and puts back what it found, as simple-structure-menu.spec.ts
 * does. The suite runs one worker, serially.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON, and what stops it. "The
 * attention card does not show" also holds on a dashboard that never drew,
 * or on one that can never draw the card. So that test first sees the
 * greeting and the counters, and the next test makes a decision open for
 * voting and sees the same card appear.
 *
 * @e2e openspec/specs/dashboard/spec.md#nothing-is-open-for-voting
 * @e2e openspec/specs/dashboard/spec.md#the-attention-card-and-the-voting-view
 * @e2e openspec/specs/dashboard/spec.md#open-commitments
 * @e2e openspec/specs/dashboard/spec.md#the-views-of-the-proposals-list
 */

import type { APIRequestContext, Page, PlaywrightWorkerArgs } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'

const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const SETTINGS_API = `${BASE}/index.php/apps/decidiq/api/settings`
const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'

/** Widget queries on this page are many and slow on a test instance. */
const SLOW = { timeout: 45_000 }

/** The attention card's title, as the simple layout declares it. */
const CARD_TITLE = 'Decisions wait for the vote'

async function adminApi(
	playwright: PlaywrightWorkerArgs['playwright'],
): Promise<APIRequestContext> {
	return playwright.request.newContext({
		extraHTTPHeaders: {
			Authorization:
				'Basic '
				+ Buffer.from(`${ADMIN_USER}:${ADMIN_PASS}`).toString('base64'),
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			'Content-Type': 'application/json',
		},
	})
}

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

/** How many decisions are open for voting right now. */
async function votingCount(api: APIRequestContext): Promise<number> {
	const resp = await api.get(`${OR}/decision?lifecycle=voting&_limit=1`)
	expect(resp.ok(), 'count voting decisions').toBe(true)
	return Number((await resp.json()).total ?? 0)
}

/** Open the dashboard and wait until its greeting and counters are drawn. */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(`${BASE}/apps/decidiq/`)
	await expect(page.getByText('My decision-making')).toBeVisible(SLOW)
	await expect(page.getByTestId('pending-votes-kpi')).toBeVisible(SLOW)
	await expect(page.getByTestId('active-decisions-kpi')).toBeVisible(SLOW)
}

/** The view chips of a list page, in order. */
function viewChips(page: Page) {
	return page
		.getByTestId('cn-actions-bar-row-views')
		.getByRole('group')
		.first()
		.getByRole('button')
}

test.describe('The simple dashboard and lists', () => {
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

	// @e2e dashboard::nothing-is-open-for-voting
	test('with no decision open for voting the attention card does not show', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		try {
			test.skip(
				(await votingCount(api)) > 0,
				'This instance already has a decision open for voting.',
			)
			await openDashboard(page)
			await expect(page.getByTestId('pending-votes-kpi')).toContainText('0')
			await expect(page.getByText(CARD_TITLE)).toHaveCount(0)
		} finally {
			await api.dispose()
		}
	})

	// @e2e dashboard::the-attention-card-and-the-voting-view
	test('a decision open for voting brings the attention card, whose primary action opens Decisions on lifecycle=voting with a counted Voting view', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		let id = ''
		try {
			const title = `E2E voting decision ${Date.now()}`
			// A decision is born in draft and walked to voting along the declared edges.
			const made = await api.post(`${OR}/decision`, {
				data: {
					title,
					text: title,
					decisionType: 'motion',
					lifecycle: 'draft',
				},
			})
			expect(
				made.ok(),
				`create decision: HTTP ${made.status()} ${await made.text()}`,
			).toBe(true)
			const body = await made.json()
			id = String(body?.id ?? body?.['@self']?.id)
			for (const lifecycle of ['proposed', 'deliberating', 'voting']) {
				const moved = await api.patch(`${OR}/decision/${id}`, {
					data: { lifecycle },
				})
				expect(
					moved.ok(),
					`move to ${lifecycle}: HTTP ${moved.status()} ${await moved.text()}`,
				).toBe(true)
			}
			const open = await votingCount(api)
			expect(open).toBeGreaterThan(0)

			await openDashboard(page)
			const card = page.getByText(CARD_TITLE)
			await expect(card).toBeVisible(SLOW)
			await expect(
				page.getByText(`${open} decisions are open for voting.`),
			).toBeVisible(SLOW)

			await page
				.getByRole('button', { name: 'Open these decisions' })
				.or(page.getByRole('link', { name: 'Open these decisions' }))
				.first()
				.click()
			await expect(page).toHaveURL(
				/\/apps\/decidiq\/decisions\?lifecycle=voting$/,
				SLOW,
			)

			// The Decisions list has a counted Voting view, counting the same thing.
			const voting = viewChips(page).filter({ hasText: /^Voting/ })
			await expect(voting).toHaveCount(1, SLOW)
			await expect(voting.getByTestId('cn-quick-filter-count')).toHaveText(
				new RegExp(`^\\s*${open}\\s*$`),
				SLOW,
			)
		} finally {
			if (id !== '') {
				await api.delete(`${OR}/decision/${id}`).catch(() => null)
			}
			await api.dispose()
		}
	})

	// @e2e dashboard::open-commitments
	test('"View all" on the open commitments opens Commitments on lifecycle=open', async ({
		page,
	}) => {
		await openDashboard(page)
		const empty = page.getByText('No open commitments.')
		await expect(empty).toBeVisible(SLOW)
		const viewAll = page
			.getByTestId('cn-widget-wrapper-header-link')
			.filter({ hasText: 'View all' })
			.filter({ has: page.locator('[href*="/commitments"]') })
			.or(
				page.locator(
					'a[data-testid="cn-widget-wrapper-header-link"][href*="/commitments"]',
				),
			)
			.first()
		await expect(viewAll).toHaveAttribute(
			'href',
			/\/apps\/decidiq\/commitments\?lifecycle=open$/,
		)
		await viewAll.click()
		await expect(page).toHaveURL(
			/\/apps\/decidiq\/commitments\?lifecycle=open$/,
			SLOW,
		)
		await expect(page.getByTestId('cn-actions-bar-filter-badge')).toHaveText(
			'1',
			SLOW,
		)
	})

	// @e2e dashboard::the-views-of-the-proposals-list
	test('the proposals list leads with five counted views, with Decided and Urgent behind the overflow', async ({
		page,
	}) => {
		await page.goto(`${BASE}/apps/decidiq/motions`)
		const chips = viewChips(page)
		await expect(chips.first()).toBeVisible(SLOW)
		const names = [
			'All proposals',
			'Draft',
			'Proposed',
			'Deliberating',
			'Voting',
		]
		for (const [index, name] of names.entries()) {
			const chip = chips.nth(index)
			await expect(chip).toContainText(name)
			await expect(chip.getByTestId('cn-quick-filter-count')).toHaveText(
				/^\s*\d+\s*$/,
			)
		}
		// Five views in front; the rest sit behind the overflow.
		await expect(chips).toHaveCount(5)
		await page.getByTestId('cn-quick-filter-more').click()
		// Decided (labelled "Decision taken", lifecycle `decided`) and Urgent follow, in that order.
		const overflow = page.getByText('More filters').locator('..')
		const following = overflow.getByRole('button')
		await expect(following.nth(0)).toContainText('Decision taken', SLOW)
		await expect(following.nth(1)).toContainText('Urgent')
	})
})
