/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the governance body page lists the body's meetings, newest
 * first, and a meeting row opens that meeting (governance-bodies REQ-GBD-002).
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-gbd-002-governance-body-meetings-section
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => o.id ?? o['@self']?.id

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e governance-bodies::req-gbd-002-s1-meetings-listed-on-body-detail-page
// @e2e governance-bodies::req-gbd-002-s2-navigate-to-meeting-from-body
// @e2e governance-body-crud::related-meetings-shown-in-detail
test('the body page lists its meetings and a row opens the meeting', async ({
	page,
}) => {
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-raad`,
		bodyType: 'legislative',
		domain: 'municipality',
	})
	const other = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-commissie`,
		bodyType: 'advisory-body',
		domain: 'municipality',
	})
	const april = await createObject(page, ledger, 'meeting', {
		title: `${tag} Vergadering april`,
		scheduledDate: '2097-04-14T19:30:00Z',
		governanceBody: idOf(body),
	})
	await createObject(page, ledger, 'meeting', {
		title: `${tag} Vergadering maart`,
		scheduledDate: '2097-03-10T19:30:00Z',
		governanceBody: idOf(body),
	})
	await createObject(page, ledger, 'meeting', {
		title: `${tag} Andere commissie`,
		scheduledDate: '2097-05-01T19:30:00Z',
		governanceBody: idOf(other),
	})

	await page.goto(`${BASE}/index.php/apps/decidiq/governance-bodies/${idOf(body)}`)

	await page.getByRole('tab', { name: 'Meetings' }).click({ timeout: 60_000 })
	const section = page.getByRole('tabpanel', { name: 'Meetings' })
	await expect(section).toContainText(`${tag} Vergadering april`, {
		timeout: 60_000,
	})
	const rows = section.getByRole('row').filter({ hasText: tag })
	await expect(rows).toHaveCount(2)
	await expect(rows.nth(0)).toContainText(`${tag} Vergadering april`)
	await expect(rows.nth(1)).toContainText(`${tag} Vergadering maart`)
	await expect(section).not.toContainText(`${tag} Andere commissie`)

	await rows.nth(0).click()
	await expect(page).toHaveURL(new RegExp(`/meetings/${idOf(april)}(\\?|$)`), {
		timeout: 30_000,
	})
})
