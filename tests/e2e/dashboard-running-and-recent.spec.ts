/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: two dashboard widgets with live data (dashboard spec,
 * REQ-002/REQ-003). Running processes groups the motions in flight under
 * Submitted, Under discussion and Voting and opens a motion on click; Recent
 * decisions lists the newest decisions first with an outcome and a
 * publication badge and opens a decision on click.
 *
 * Every object is created here and removed afterwards. The recent decisions
 * carry a decision date far in the future so they sort above anything already
 * on the instance.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)
const APP = `${BASE}/index.php/apps/decidiq`

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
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

// Recent decisions runs first: with this file's in-flight motions on the
// instance the widget was seen listing only the older decisions (noted in
// COORDINATOR-QUEUE.md, cov-pw-d4, 13 Dec 2026).
// @e2e dashboard::display-recent-decisions-with-badges
test('recent decisions lists the newest first with outcome and publication badges, and opens a decision on click', async ({
	page,
}) => {
	const decision = (title: string, data: Record<string, unknown>) =>
		createObject(page, ledger, 'decision', {
			title: `${tag}-${title}`,
			decisionType: 'decision',
			...data,
		})
	const adopted = await decision('Besluit begroting 2100', {
		lifecycle: 'decided',
		outcome: 'adopted',
		isPublished: 'public',
		decisionDate: '2099-03-03',
	})
	const rejected = await decision('Besluit verkoop pand', {
		lifecycle: 'decided',
		outcome: 'rejected',
		isPublished: 'confidential',
		decisionDate: '2099-03-02',
	})
	const undecided = await decision('Besluit parkeerbeleid', {
		isPublished: 'internal',
		decisionDate: '2099-03-01',
	})

	const widget = await dashboardWidget(page, 'recent-decisions')
	const rows = widget.locator('[data-testid^="recent-decision-row-"]')
	// Newest first: the three seeded decisions head the list, in date order.
	await expect(rows.locator('.dashboard-list-widget__title').first()).toHaveText(
		`${tag}-Besluit begroting 2100`,
		{ timeout: 30_000 },
	)
	await expect(rows.nth(0)).toHaveAttribute(
		'data-testid',
		`recent-decision-row-${idOf(adopted)}`,
	)
	await expect(rows.nth(1)).toHaveAttribute(
		'data-testid',
		`recent-decision-row-${idOf(rejected)}`,
	)
	await expect(rows.nth(2)).toHaveAttribute(
		'data-testid',
		`recent-decision-row-${idOf(undecided)}`,
	)
	expect(await rows.count()).toBeLessThanOrEqual(10)

	const badges = (row: Locator) => row.locator('.dashboard-list-widget__badge')
	await expect(rows.nth(0)).toContainText(`${tag}-Besluit begroting 2100`)
	await expect(badges(rows.nth(0))).toHaveText(['Adopted', 'Public'])
	await expect(rows.nth(1)).toContainText(`${tag}-Besluit verkoop pand`)
	await expect(badges(rows.nth(1))).toHaveText(['Rejected', 'Confidential'])
	await expect(rows.nth(2)).toContainText(`${tag}-Besluit parkeerbeleid`)
	await expect(badges(rows.nth(2))).toHaveText(['Undecided', 'Internal'])

	await rows.nth(1).click()
	await expect(page).toHaveURL(new RegExp(`/${idOf(rejected)}$`))
	await expect(
		page.getByRole('heading', { name: `${tag}-Besluit verkoop pand`, level: 1 }),
	).toBeVisible({ timeout: 30_000 })
})

// @e2e dashboard::display-in-flight-motions-grouped-by-lifecycle
test('running processes groups the motions in flight by stage, leaves the others out, and opens a motion on click', async ({
	page,
}) => {
	const motion = (title: string, lifecycle: string) =>
		createObject(page, ledger, 'decision', {
			title: `${tag}-${title}`,
			decisionType: 'motion',
			lifecycle,
		})
	const submitted = await motion('Motie fietspad Dorpsstraat', 'proposed')
	const debated = await motion('Motie speeltuin Oosterpark', 'deliberating')
	const voting = await motion('Motie zonnepanelen op scholen', 'voting')
	const draft = await motion('Motie nog in concept', 'draft')

	const widget = await dashboardWidget(page, 'running-processes')
	const stage = (key: string) =>
		widget.getByTestId(`running-processes-stage-${key}`)

	await expect(stage('proposed').getByRole('heading')).toContainText('Submitted')
	await expect(
		stage('proposed').getByTestId(`running-motion-row-${idOf(submitted)}`),
	).toHaveText(`${tag}-Motie fietspad Dorpsstraat`)
	await expect(stage('deliberating').getByRole('heading')).toContainText(
		'Under discussion',
	)
	await expect(
		stage('deliberating').getByTestId(`running-motion-row-${idOf(debated)}`),
	).toHaveText(`${tag}-Motie speeltuin Oosterpark`)
	await expect(stage('voting').getByRole('heading')).toContainText('Voting')
	await expect(
		stage('voting').getByTestId(`running-motion-row-${idOf(voting)}`),
	).toHaveText(`${tag}-Motie zonnepanelen op scholen`)

	// Each motion sits under its own stage only; the draft is not in flight.
	await expect(widget.getByText(`${tag}-Motie fietspad Dorpsstraat`)).toHaveCount(
		1,
	)
	await expect(widget.getByText(`${tag}-Motie nog in concept`)).toHaveCount(0)
	await expect(
		widget.getByTestId(`running-motion-row-${idOf(draft)}`),
	).toHaveCount(0)

	await stage('deliberating')
		.getByTestId(`running-motion-row-${idOf(debated)}`)
		.click()
	await expect(page).toHaveURL(new RegExp(`/motions/${idOf(debated)}$`))
	await expect(
		page.getByRole('heading', {
			name: `${tag}-Motie speeltuin Oosterpark`,
			level: 1,
		}),
	).toBeVisible({ timeout: 30_000 })
})
