/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the secretariat resolves a sync conflict with NOTUBIZ
 * (change notubiz-ibabs-griffie-koppeling, REQ-NIK-004). The service rules
 * (one open conflict per field, the three resolutions, the second-resolve
 * refusal, the seven-day reminder) are covered by SyncConflictServiceTest
 * and SyncConflictEscalationTest; the panel's choices by
 * syncConflictResolve.spec.js.
 *
 * Needs the municipality profile: the meeting "Commissie Ruimte" bound to
 * NOTUBIZ record nb-4411, with the open conflict on its location (decidiq
 * "Stadhuis Amsterdam, Raadzaal", NOTUBIZ "Stadhuis Amsterdam, Burgerzaal"),
 * and integriq installed so the menu entry shows. Signed in as admin.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import { openRow } from './support/open-row.ts'

test.describe.configure({ mode: 'serial' })

/**
 * Open the open conflict on the meeting's location.
 *
 * @param page The page.
 */
async function openLocationConflict(page) {
	await page.goto(`${BASE}/index.php/apps/decidiq/sync-conflicts`)
	await openRow(page, 'location')
}

// @e2e notubiz-ibabs-griffie-koppeling::simultaneous-meeting-location-edit
test('the open conflict shows both values', async ({ page }) => {
	await openLocationConflict(page)
	const panel = page.getByTestId('sync-conflict-resolve')
	await expect(panel.getByTestId('sync-conflict-local')).toHaveText(
		'Stadhuis Amsterdam, Raadzaal',
	)
	await expect(panel.getByTestId('sync-conflict-external')).toHaveText(
		'Stadhuis Amsterdam, Burgerzaal',
	)
})

// @e2e notubiz-ibabs-griffie-koppeling::merged-resolution-needs-a-value
test('a merge needs a value', async ({ page }) => {
	await openLocationConflict(page)
	const panel = page.getByTestId('sync-conflict-resolve')
	await expect(panel.getByTestId('sync-conflict-merge')).toBeDisabled()
})

// @e2e notubiz-ibabs-griffie-koppeling::manual-conflict-resolution
test('the griffier takes the external value', async ({ page }) => {
	await openLocationConflict(page)
	const panel = page.getByTestId('sync-conflict-resolve')
	await panel
		.getByRole('textbox', { name: 'Why (optional)' })
		.fill('De griffie had de zaal al omgeboekt')
	await panel.getByTestId('sync-conflict-take-external').click()
	await expect(panel.getByTestId('sync-conflict-resolved')).toBeVisible()
	await expect(panel.getByTestId('sync-conflict-take-external')).toHaveCount(0)

	const meeting = await page.request.get(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/meeting/commissie-ruimte-2026-11-03`,
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	expect((await meeting.json()).location).toBe('Stadhuis Amsterdam, Burgerzaal')
})

// @e2e notubiz-ibabs-griffie-koppeling::the-same-conflict-reported-twice
test('a repeated report updates the open conflict', async ({ request }) => {
	const headers = { 'OCS-APIRequest': 'true', 'Content-Type': 'application/json' }
	const lookup = await request.get(
		`${BASE}/index.php/apps/openregister/api/objects/decidiq/external-identifier?externalId=nb-ap-90213`,
		{ headers },
	)
	expect(lookup.ok()).toBeTruthy()
	const binding = (await lookup.json()).results[0]
	const report = {
		externalIdentifier: binding.id,
		field: 'title',
		externalValue: 'Kadernota 2026 (concept)',
	}

	const first = await request.post(
		`${BASE}/index.php/apps/decidiq/api/sync-conflicts`,
		{ headers, data: report },
	)
	expect(first.status()).toBe(201)
	const again = await request.post(
		`${BASE}/index.php/apps/decidiq/api/sync-conflicts`,
		{
			headers,
			data: { ...report, externalValue: 'Kadernota 2026 (definitief)' },
		},
	)
	expect(again.status()).toBe(200)
	const conflict = await again.json()
	expect(conflict.id).toBe((await first.json()).id)
	expect(conflict.externalValue).toBe('Kadernota 2026 (definitief)')
})
