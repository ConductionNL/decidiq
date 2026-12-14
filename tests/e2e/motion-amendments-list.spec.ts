/*
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The amendments of a motion on its detail page: three amendments in three
 * lifecycle states are listed with title, proposer and a status badge, and
 * the section header counts them. A second motion with no amendments proves
 * the list is scoped to the motion that is open.
 *
 * Everything seeded carries this run's tag and is deleted in afterAll.
 *
 * @spec openspec/specs/amendment-workflow/spec.md
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import { widgetOn } from './support/sign-in.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => String(o.id ?? o['@self']?.id)

test.describe.configure({ mode: 'serial' })
test.setTimeout(180_000)

const ids: Record<string, string> = {}
const amendments = [
	{ key: 'a', lifecycle: 'proposed', proposer: 'Mw. Jansen' },
	{ key: 'b', lifecycle: 'deliberating', proposer: 'Dhr. Bakker' },
	{ key: 'c', lifecycle: 'draft', proposer: 'Mw. De Wit' },
]

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	ids.motion = idOf(
		await createObject(page, ledger, 'decision', {
			decisionType: 'motion',
			title: `${tag} Motie groen dak`,
			lifecycle: 'deliberating',
			proposer: 'Mw. Jansen',
		}),
	)
	ids.empty = idOf(
		await createObject(page, ledger, 'decision', {
			decisionType: 'motion',
			title: `${tag} Motie zonder amendementen`,
			lifecycle: 'deliberating',
			proposer: 'Mw. Jansen',
		}),
	)
	for (const a of amendments) {
		await createObject(page, ledger, 'decision', {
			decisionType: 'amendment',
			title: `${tag} Amendement ${a.key}`,
			lifecycle: a.lifecycle,
			proposer: a.proposer,
			amends: ids.motion,
		})
	}
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e amendment-workflow::user-views-amendments-on-a-motion
test('the motion page lists its three amendments with title, proposer and status, and counts them', async ({
	page,
}) => {
	await page.goto(`${BASE}/index.php/apps/decidiq/motions/${ids.motion}`)
	const widget = await widgetOn(page, 'motion-amendments')
	const tab = widget.getByTestId('motion-amendments-tab')
	await expect(tab).toBeVisible({ timeout: 30_000 })

	// THEN the section header counts three amendments.
	await expect(tab.locator('.decidiq-tab__count')).toHaveText('(3)')

	// AND each amendment is listed with its title, proposer and lifecycle.
	for (const a of amendments) {
		const row = tab.getByRole('row').filter({ hasText: `${tag} Amendement ${a.key}` })
		await expect(row).toHaveCount(1)
		await expect(row).toContainText(a.proposer)
		await expect(row).toContainText(a.lifecycle)
	}
})

// @e2e amendment-workflow::user-views-amendments-on-a-motion
test('a motion without amendments shows an empty list and a count of zero', async ({
	page,
}) => {
	await page.goto(`${BASE}/index.php/apps/decidiq/motions/${ids.empty}`)
	const widget = await widgetOn(page, 'motion-amendments')
	const tab = widget.getByTestId('motion-amendments-tab')
	await expect(tab.locator('.decidiq-tab__count')).toHaveText('(0)', {
		timeout: 30_000,
	})
	await expect(tab).toContainText('No amendments')
	await expect(tab).not.toContainText(`${tag} Amendement`)
})
