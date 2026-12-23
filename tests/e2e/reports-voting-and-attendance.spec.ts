/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The voting and the meetings reports (reports spec, REQ-RPT-001 to
 * REQ-RPT-003): the griffier reaches the voting report from Reports in the
 * navigation footer, its tiles count the voting rounds and its chart splits
 * the votes, and the meetings report counts the recorded absences.
 *
 * The instance may already hold rounds, votes and attendance, so every tile
 * and chart is read before and after the objects made here are created, and
 * the difference is asserted.
 * Every object is created here and removed afterwards.
 *
 * @spec openspec/specs/reports/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-report-${ledger.runId}`
const APP = `${BASE}/index.php/apps/decidiq`

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * The value of one stat tile on the open report, found by its label.
 *
 * @param page  The page.
 * @param label The tile's label.
 * @return The tile's value locator.
 */
function tile(page: Page, label: string): Locator {
	return page
		.getByRole('region', { name: label, exact: true })
		.getByRole('link')
		.first()
}

/**
 * Read a tile once it shows a number.
 *
 * @param page  The page.
 * @param label The tile's label.
 * @return The number it shows.
 */
async function readTile(page: Page, label: string): Promise<number> {
	const value = tile(page, label)
	await expect(value).toHaveText(/\d+\s*$/, { timeout: 30_000 })
	return Number(((await value.textContent()) ?? '').trim().match(/(\d+)$/)?.[1])
}

/**
 * Open the voting report and read its three round tiles.
 *
 * @param page The page.
 * @return The rounds held, adopted and tied.
 */
async function readRounds(
	page: Page,
): Promise<{ held: number; adopted: number; tied: number }> {
	await page.goto(`${APP}/reports/voting`)
	return {
		held: await readTile(page, 'Rounds held'),
		adopted: await readTile(page, 'Rounds adopted'),
		tied: await readTile(page, 'Rounds tied'),
	}
}

/**
 * How the votes fell, read from the donut's legend and slices.
 *
 * The chart renders an empty state while no vote exists, which reads as no
 * votes of any value.
 *
 * @param page    The page, on the voting report.
 * @param hasData Whether votes are known to exist, so the legend must appear.
 * @return The count per vote value.
 */
async function readVoteSplit(
	page: Page,
	hasData = false,
): Promise<Record<string, number>> {
	return await readSplit(
		page,
		'How votes fell',
		['for', 'against', 'abstain'],
		hasData,
	)
}

/**
 * The count per slice of one donut on the open report, by its title.
 *
 * @param page    The page, on a report.
 * @param title   The chart's title.
 * @param keys    The slice labels that read as 0 when absent.
 * @param hasData Whether data is known to exist, so the legend must appear.
 * @return The count per slice label.
 */
async function readSplit(
	page: Page,
	title: string,
	keys: string[],
	hasData = false,
): Promise<Record<string, number>> {
	const widget = page
		.locator('.cn-widget-wrapper')
		.filter({ has: page.getByText(title, { exact: true }) })
		.first()
	const ready = hasData
		? widget.locator('.apexcharts-legend-text')
		: widget.locator(
				'.apexcharts-legend-text, [data-testid="cn-chart-widget-empty"]',
			)
	await expect(ready.first()).toBeVisible({ timeout: 60_000 })
	const labels = await widget.locator('.apexcharts-legend-text').allInnerTexts()
	const values = await widget
		.locator('[data\\:value]')
		.evaluateAll((els) => els.map((e) => Number(e.getAttribute('data:value'))))
	const split: Record<string, number> = Object.fromEntries(
		keys.map((key) => [key, 0]),
	)
	labels.forEach((label, i) => {
		split[label.trim()] = values[i] ?? 0
	})
	return split
}

// @e2e reports::the-griffier-opens-the-voting-report-from-the-footer
test('Reports in the navigation footer leads to the Voting card, which opens the voting report', async ({
	page,
}) => {
	await page.goto(`${APP}/`)
	const reports = page.getByRole('link', { name: 'Reports', exact: true })
	// The footer's Advanced group starts collapsed outside its own pages.
	if ((await reports.isVisible()) === false) {
		await page.getByText('Advanced', { exact: true }).click()
	}
	await reports.click()
	await expect(page).toHaveURL(/\/reports$/, { timeout: 30_000 })

	await page.getByText('Voting', { exact: true }).first().click()
	await expect(page).toHaveURL(/\/reports\/voting$/, { timeout: 30_000 })
	await expect(page.getByText('Rounds held', { exact: true }).first()).toBeVisible(
		{ timeout: 30_000 },
	)
})

// @e2e reports::rounds-and-votes-are-counted
test('three closed rounds move the round tiles by 3, 2 and 1, and eleven votes split by for, against and abstain', async ({
	page,
}) => {
	test.setTimeout(240_000)
	const before = await readRounds(page)
	const votesBefore = await readVoteSplit(page)

	for (const [n, result] of [
		[1, 'adopted'],
		[2, 'adopted'],
		[3, 'tied'],
	] as const) {
		await createObject(page, ledger, 'voting-round', {
			title: `${tag}-${n}`,
			votingMethod: 'show-of-hands',
			isSecret: false,
			result,
			closedAt: new Date().toISOString(),
		})
	}

	await expect
		.poll(async () => await readRounds(page), { timeout: 60_000 })
		.toEqual({
			held: before.held + 3,
			adopted: before.adopted + 2,
			tied: before.tied + 1,
		})

	const cast = { for: 6, against: 3, abstain: 2 }
	for (const [value, count] of Object.entries(cast)) {
		for (let i = 0; i < count; i++) {
			await createObject(page, ledger, 'vote', {
				value,
				castAt: new Date().toISOString(),
			})
		}
	}

	await expect
		.poll(
			async () => {
				await page.goto(`${APP}/reports/voting`)
				return await readVoteSplit(page, true)
			},
			{ timeout: 120_000 },
		)
		.toEqual({
			for: votesBefore.for + cast.for,
			against: votesBefore.against + cast.against,
			abstain: votesBefore.abstain + cast.abstain,
		})
})

// @e2e reports::absences-are-counted-across-meetings
test('one absence recorded at each of two meetings raises Recorded absences by two and the Attendance chart splits by status', async ({
	page,
}) => {
	test.setTimeout(240_000)
	const keys = ['present', 'absent', 'excused', 'proxy']
	const read = async (hasData: boolean) => {
		await page.goto(`${APP}/reports/meetings`)
		return {
			absences: await readTile(page, 'Recorded absences'),
			split: await readSplit(page, 'Attendance', keys, hasData),
		}
	}
	const before = await read(false)

	const recorded = { present: 2, absent: 2, excused: 1, proxy: 0 }
	for (const n of [1, 2]) {
		const meeting = await createObject(page, ledger, 'meeting', {
			title: `${tag}-meeting-${n}`,
			scheduledDate: new Date().toISOString(),
		})
		const meetingId = meeting.id ?? meeting['@self']?.id
		const statuses =
			n === 1 ? ['present', 'absent', 'excused'] : ['present', 'absent']
		for (const status of statuses) {
			await createObject(page, ledger, 'meeting-attendance', {
				meeting: meetingId,
				participant: randomUUID(),
				status,
			})
		}
	}

	await expect
		.poll(async () => await read(true), { timeout: 120_000 })
		.toEqual({
			absences: before.absences + recorded.absent,
			split: Object.fromEntries(
				keys.map((key) => [
					key,
					before.split[key] + recorded[key as keyof typeof recorded],
				]),
			),
		})
})
