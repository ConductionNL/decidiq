/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The live meeting screen, in a browser: the BOB phase line of the active
 * item and the chair's Next phase button (agenda-live-management REQ-LIV-001),
 * and the consent agenda section above the regular items (REQ-LIV-002).
 *
 * The phase is the declared `phase` property (REQ-LIV-010); older scenario
 * text says `status`, which the agenda-item schema never declared.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON. "No phase line is shown"
 * holds on a screen that never drew the active item. So the informational
 * test first asserts the active item's own heading, and the consent tests
 * assert the regular list holds the regular items before reading what is
 * missing from it.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	OR,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

test.describe.configure({ mode: 'serial' })
test.setTimeout(240_000)

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * A meeting with the given agenda items, in order.
 *
 * @param page The page.
 * @param name A suffix for the meeting title.
 * @param items The items: title suffix and extra fields.
 */
async function meetingWith(
	page: Page,
	name: string,
	items: Array<Record<string, unknown>>,
): Promise<{ meetingId: string; itemIds: string[] }> {
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-${name}`,
		meetingType: 'regular',
		scheduledDate: new Date().toISOString(),
	})
	const meetingId = idOf(meeting)
	const itemIds: string[] = []
	for (const [index, item] of items.entries()) {
		itemIds.push(
			idOf(
				await createObject(page, ledger, 'agenda-item', {
					meeting: meetingId,
					orderNumber: index + 1,
					...item,
				}),
			),
		)
	}
	return { meetingId, itemIds }
}

/**
 * Open the live screen and make an item the active one, as the chair does.
 *
 * @param page The page.
 * @param meetingId The meeting.
 * @param title The item's title.
 */
async function activate(
	page: Page,
	meetingId: string,
	title: string,
): Promise<void> {
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}/live`)
	await page
		.getByRole('button', { name: `Activate ${title}`, exact: true })
		.click({ timeout: 60_000 })
	await expect(
		page.getByRole('heading', { name: `Active: ${title}`, exact: true }),
	).toBeVisible({ timeout: 30_000 })
}

// @e2e agenda-live-management::informational-items-do-not-show-bob-phase
test('an informational item shows no phase line and no Next phase', async ({
	page,
}) => {
	const title = `${tag}-mededeling`
	const { meetingId } = await meetingWith(page, 'informational', [
		{ title, itemType: 'informational' },
	])
	await activate(page, meetingId, title)
	const active = page.getByRole('region', {
		name: 'Active agenda item',
		exact: true,
	})
	await expect(active).toBeVisible()
	await expect(active.getByRole('list', { name: /^BOB phase for/ })).toHaveCount(0)
	await expect(
		active.getByRole('button', { name: /^Advance to next BOB phase/ }),
	).toHaveCount(0)
})

test.describe('the consent agenda', () => {
	let meetingId = ''
	let itemIds: string[] = []
	const consent = [1, 2, 3].map((n) => `${tag}-hamerstuk-${n}`)
	const regular = [4, 5, 6, 7].map((n) => `${tag}-punt-${n}`)

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		;({ meetingId, itemIds } = await meetingWith(page, 'consent', [
			...consent.map((title) => ({ title })),
			...regular.map((title) => ({ title })),
		]))
		const headers = await writeHeaders(page)
		for (const itemId of itemIds.slice(0, 3)) {
			const marked = await page.request.put(
				`${BASE}/index.php/apps/decidiq/api/agendas/${meetingId}/items/${itemId}/formality`,
				{ headers, data: { isFormality: true } },
			)
			expect(marked.ok(), await marked.text()).toBe(true)
		}
		await page.close()
	})

	/**
	 * The consent section and the regular list of the live screen.
	 *
	 * @param page The page.
	 */
	async function sections(page: Page) {
		await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${meetingId}/live`)
		const section = page.getByRole('region', {
			name: 'Consent agenda items',
			exact: true,
		})
		const items = page.getByRole('region', { name: 'Agenda items', exact: true })
		await expect(items).toContainText(regular[0], { timeout: 60_000 })
		return { section, items }
	}

	// @e2e agenda-live-management::hamerstukken-appear-in-dedicated-section
	test('three formalities are listed in their own section above the four regular items', async ({
		page,
	}) => {
		const { section, items } = await sections(page)
		await expect(section.getByRole('listitem')).toHaveCount(3)
		for (const title of consent) {
			await expect(section).toContainText(title)
			await expect(items).not.toContainText(title)
		}
		for (const title of regular) {
			await expect(items).toContainText(title)
		}
		const sectionTop = (await section.boundingBox())!.y
		const itemsTop = (await items.boundingBox())!.y
		expect(sectionTop).toBeLessThan(itemsTop)
	})

	// @e2e agenda-live-management::single-item-removed-from-consent-agenda-before-adoption
	test('a formality taken off the consent agenda moves to the regular items', async ({
		page,
	}) => {
		const { section, items } = await sections(page)
		await section
			.getByRole('button', {
				name: `Remove ${consent[2]} from consent agenda`,
			})
			.click()
		await expect(section.getByRole('listitem')).toHaveCount(2, {
			timeout: 30_000,
		})
		await expect(section).not.toContainText(consent[2])
		await expect(items).toContainText(consent[2])
		const stored = await page.request.get(`${OR}/agenda-item/${itemIds[2]}`)
		expect((await stored.json()).isFormality).not.toBe(true)
	})
})
