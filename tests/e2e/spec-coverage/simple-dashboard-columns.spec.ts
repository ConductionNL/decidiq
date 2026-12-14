/*
 * SPDX-FileCopyrightText: 2026 Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage: the simple dashboard's two columns (dashboard
 * REQ-SLD-001, "Two columns under the counters"). At 1440 px the proposals
 * per step, the pending votes and the reader's action items sit in a column
 * eight of twelve wide at the left, the upcoming meetings and the
 * commitments with a deadline in a column four wide at the right, and the
 * commitments card keeps everything inside its own edges.
 *
 * The CI instance runs on the full structure, so this file turns the setting
 * to `simple` and puts back what it found, as the sibling spec does. The
 * suite runs one worker, serially.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON, and what stops it. A column
 * check on boxes that are not drawn yet reads zeros, so every card is waited
 * for first. A layout of two equal columns, or of one, would fail the 2:1
 * width ratio and the shared left edges.
 *
 * @e2e openspec/specs/dashboard/spec.md#two-columns-under-the-counters
 */
import type {
	APIRequestContext,
	Locator,
	Page,
	PlaywrightWorkerArgs,
} from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'

const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const SETTINGS_API = `${BASE}/index.php/apps/decidiq/api/settings`
const ADMIN_USER = process.env.NEXTCLOUD_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_PASS || 'admin'

/** Widget queries on this page are many and slow on a test instance. */
const SLOW = { timeout: 45_000 }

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

/** Open the dashboard and wait until its greeting and counters are drawn. */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(`${BASE}/apps/decidiq/`)
	await expect(page.getByText('My decision-making')).toBeVisible(SLOW)
	await expect(page.getByTestId('pending-votes-kpi')).toBeVisible(SLOW)
	await expect(page.getByTestId('active-decisions-kpi')).toBeVisible(SLOW)
}

/** The dashboard card whose text starts with the given title. */
function card(page: Page, title: string): Locator {
	return page
		.locator('.grid-stack-item')
		.filter({ hasText: new RegExp(`^\\s*${title}`) })
		.first()
}

async function box(locator: Locator) {
	await expect(locator).toBeVisible(SLOW)
	const found = await locator.boundingBox()
	expect(found, 'card has a box').not.toBeNull()
	return found as { x: number; y: number; width: number; height: number }
}

test.describe('The simple dashboard columns', () => {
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

	// @e2e dashboard::two-columns-under-the-counters
	test('the proposals, pending votes and action items fill a left column twice as wide as the right one with the meetings and commitments, nothing running past a card', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await openDashboard(page)

		const main = [
			await box(card(page, 'Proposals per step')),
			await box(card(page, 'Pending votes')),
			await box(card(page, 'My action items')),
		]
		const side = [
			await box(card(page, 'Upcoming meetings')),
			await box(card(page, 'Commitments with a deadline')),
		]

		// One left edge per column, the side column right of the main one.
		for (const each of main) {
			expect(each.x, 'main column shares one left edge').toBeCloseTo(
				main[0].x,
				0,
			)
		}
		for (const each of side) {
			expect(each.x, 'side column shares one left edge').toBeCloseTo(
				side[0].x,
				0,
			)
		}
		expect(
			side[0].x,
			'side column sits right of the main one',
		).toBeGreaterThanOrEqual(main[0].x + main[0].width - 1)

		// Eight of twelve against four of twelve: the main column is twice the side one.
		expect(main[0].width / side[0].width).toBeGreaterThan(1.8)
		expect(main[0].width / side[0].width).toBeLessThan(2.2)

		// The commitments card keeps its content inside its own box.
		const commitments = card(page, 'Commitments with a deadline')
		const outside = await commitments.evaluate((el) => {
			const frame = el.getBoundingClientRect()
			return [...el.querySelectorAll('*')]
				.filter((node) => {
					const rect = node.getBoundingClientRect()
					return rect.width > 0 && rect.right > frame.right + 1
				})
				.map(
					(node) =>
						node.tagName + '.' + String(node.className).slice(0, 40),
				)
		})
		expect(
			outside,
			'nothing in the commitments card runs past its right edge',
		).toEqual([])
	})
})
