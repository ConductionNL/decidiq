/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the dashboard's Governance health widget (dashboard spec,
 * Governance Health Widget): it draws quorumPercentage and
 * actionItemCompletionRate from the meetings themselves, one point per meeting
 * in date order.
 *
 * Every object is created here and removed afterwards. The meetings sit in
 * 2099 so they are the most recent points on the instance.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	getObject,
	newLedger,
} from './workflows/governance-fixture.ts'
import { showDashboardCard } from './workflows/show-dashboard-card.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const APP = `${BASE}/index.php/apps/decidiq`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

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
	// The default layout keeps this card hidden (board DcDashboard); show it.
	await showDashboardCard(page, testId)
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

/**
 * A closed meeting of a new body whose participants give it the quorum asked
 * for: OpenRegister materialises quorumPercentage (present / all participants
 * of the body) and actionItemCompletionRate on save, and decidiq never writes
 * them.
 *
 * @param page The page.
 * @param title The title suffix.
 * @param date The scheduled date (ISO).
 * @param present Participants present.
 * @param total Participants in the body.
 * @return The meeting as stored.
 */
async function healthMeeting(
	page: Page,
	title: string,
	date: string,
	present: number,
	total: number,
): Promise<Record<string, any>> {
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag} ${title} body`,
		bodyType: 'legislative',
	})
	for (let i = 0; i < total; i++) {
		await createObject(page, ledger, 'participant', {
			displayName: `${tag} lid ${title} ${i + 1}`,
			role: 'member',
			governanceBody: idOf(body),
			attendanceStatus: i < present ? 'present' : 'absent',
		})
	}
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-${title}`,
		lifecycle: 'closed',
		scheduledDate: date,
		governanceBody: idOf(body),
	})
	return getObject(page, 'meeting', idOf(meeting))
}

// @e2e dashboard::render-governance-health-chart-from-meeting-data
test('governance health draws quorum and action-item completion from the meetings, one point per meeting in date order', async ({
	page,
}) => {
	const seeds = [
		{
			title: 'Raad februari',
			date: '2099-02-11T19:00:00Z',
			present: 3,
			total: 4,
			quorum: 75,
		},
		{
			title: 'Raad maart',
			date: '2099-03-11T19:00:00Z',
			present: 1,
			total: 2,
			quorum: 50,
		},
		{
			title: 'Raad april',
			date: '2099-04-15T19:00:00Z',
			present: 2,
			total: 5,
			quorum: 40,
		},
	]
	// Created out of date order: the chart orders them, not the seed.
	const stored: Record<string, Record<string, any>> = {}
	for (const p of [seeds[2], seeds[0], seeds[1]]) {
		stored[p.title] = await healthMeeting(
			page,
			p.title,
			p.date,
			p.present,
			p.total,
		)
	}
	const points = seeds.map((p) => {
		const m = stored[p.title]
		// The quorum is the body's own attendance, materialised on save.
		expect(m.quorumPercentage).toBe(p.quorum)
		expect(typeof m.actionItemCompletionRate).toBe('number')
		return { ...p, completion: m.actionItemCompletionRate }
	})

	const widget = await dashboardWidget(page, 'governance-health')
	const chart = widget.getByTestId('governance-health-chart')
	await expect(chart).toBeVisible({ timeout: 30_000 })
	await expect(widget.getByTestId('governance-health-empty')).toHaveCount(0)

	// Two named series.
	await expect(chart.locator('.apexcharts-legend-text')).toHaveText([
		'Quorum %',
		'Action item completion %',
	])

	// The last points on the x-axis are the newest meetings, in date order.
	const labels = await page.evaluate(
		(ds) => ds.map((d) => new Date(d).toLocaleDateString()),
		points.map((p) => p.date),
	)
	const xLabels = chart.locator('text.apexcharts-xaxis-label > tspan')
	await expect(async () => {
		const shown = (await xLabels.allTextContents()).map((s) => s.trim())
		expect(shown.slice(-3)).toEqual(labels)
	}).toPass({ timeout: 15_000 })

	// Each point carries that meeting's own figures (read from the tooltip on
	// hover; the chart may redraw while it settles, so re-measure each try).
	const tooltip = chart.locator('.apexcharts-tooltip')
	for (const [i, p] of points.entries()) {
		await expect(async () => {
			const plot = await chart.locator('.apexcharts-grid').boundingBox()
			const count = await xLabels.count()
			const label = await xLabels.nth(count - 3 + i).boundingBox()
			expect(plot).not.toBeNull()
			expect(label).not.toBeNull()
			await page.mouse.move(
				label!.x + label!.width / 2,
				plot!.y + plot!.height / 2,
			)
			await expect(tooltip.locator('.apexcharts-tooltip-title')).toHaveText(
				labels[i],
				{ timeout: 2_000 },
			)
			await expect(
				tooltip.locator('.apexcharts-tooltip-text-y-value'),
			).toHaveText([String(p.quorum), String(p.completion)], {
				timeout: 2_000,
			})
		}).toPass({ timeout: 20_000 })
	}
})
