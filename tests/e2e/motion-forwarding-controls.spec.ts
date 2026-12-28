/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a chair forwards a motion from the council to a committee
 * from the motion page, and both motions show the lineage (change of
 * ConductionNL/decidiq#3310). The logged-in admin plays the chair: they have
 * a participant record with the chair role in the motion's body. The 403 for
 * a member and the setting's edge cases are covered by
 * MotionForwardingControllerTest and MotionForwardingRolesTest.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const idOf = (o: Record<string, any>) => o.id ?? o['@self']?.id
const SETTINGS = `${BASE}/index.php/apps/decidiq/api/settings`

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await page.request.put(SETTINGS, {
		headers: await writeHeaders(page),
		data: { motion_forwarding_roles: '["chair","secretary"]' },
	})
	await cleanupAll(page, ledger)
	await page.close()
})

/**
 * A council with a meeting and a motion on it, the admin as its chair, and
 * a committee to forward to.
 *
 * @param page The admin page.
 * @param role The admin's role in the council.
 */
async function seed(page: any, role: string) {
	const council = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-Gemeenteraad-${role}`,
	})
	const committee = await createObject(page, ledger, 'governance-body', {
		name: `${tag}-Commissie Wonen-${role}`,
	})
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag}-raadsvergadering-${role}`,
		meetingType: 'regular',
		scheduledDate: new Date().toISOString(),
		governanceBody: idOf(council),
	})
	await createObject(page, ledger, 'participant', {
		displayName: 'Noor',
		nextcloudUserId: 'admin',
		role,
		governanceBody: idOf(council),
	})
	const motion = await createObject(page, ledger, 'decision', {
		title: `${tag}-Motie Woonvisie-${role}`,
		decisionType: 'motion',
		meeting: idOf(meeting),
	})
	return { council, committee, motion }
}

// @e2e motion-forwarding-controls::admin-restricts-motion-forwarding-to-chair-and-secretary
// @e2e motion-forwarding-controls::chair-successfully-forwards-a-motion
// @e2e motion-forwarding-controls::source-motion-shows-forwarding-information
// @e2e motion-forwarding-controls::forwarded-motion-shows-its-source
test('the chair forwards a motion to a committee and both motions show the lineage', async ({
	page,
}) => {
	const saved = await page.request.put(SETTINGS, {
		headers: await writeHeaders(page),
		data: { motion_forwarding_roles: '["chair","secretary"]' },
	})
	expect(saved.ok()).toBe(true)
	expect((await saved.json()).config.motion_forwarding_roles).toBe(
		'["chair","secretary"]',
	)
	const { council, committee, motion } = await seed(page, 'chair')

	await page.goto(`${BASE}/index.php/apps/decidiq/motions/${idOf(motion)}`)
	const widget = page.getByTestId('motion-forwarding-tab')
	await widget.scrollIntoViewIfNeeded()
	await widget.getByTestId('motion-forwarding-open').click()
	await widget.getByTestId('motion-forwarding-target').click()
	await page.getByRole('option', { name: committee.name }).click()
	await widget
		.getByTestId('motion-forwarding-justification')
		.locator('textarea')
		.fill('Ter behandeling in commissie')
	await widget.getByTestId('motion-forwarding-submit').click()

	const forwardedTo = widget.getByTestId('motion-forwarding-to')
	await expect(forwardedTo).toContainText(committee.name)

	await forwardedTo.getByRole('link', { name: committee.name }).click()
	await expect(page).not.toHaveURL(new RegExp(`/motions/${idOf(motion)}$`))
	const from = page.getByTestId('motion-forwarding-from')
	await from.scrollIntoViewIfNeeded()
	await expect(from).toContainText(council.name)
	await expect(from.getByRole('link', { name: council.name })).toHaveAttribute(
		'href',
		new RegExp(`/motions/${idOf(motion)}$`),
	)
})

// @e2e motion-forwarding-controls::admin-permits-all-members-to-forward-motions
test('a member sees Forward motion only once members are allowed', async ({
	page,
}) => {
	const { motion } = await seed(page, 'member')
	const panel = `${BASE}/index.php/apps/decidiq/api/motions/${idOf(motion)}/forwarding`

	await page.request.put(SETTINGS, {
		headers: await writeHeaders(page),
		data: { motion_forwarding_roles: '["chair","secretary"]' },
	})
	expect((await (await page.request.get(panel)).json()).canForward).toBe(false)

	const saved = await page.request.put(SETTINGS, {
		headers: await writeHeaders(page),
		data: { motion_forwarding_roles: '["chair","secretary","member"]' },
	})
	expect((await saved.json()).config.motion_forwarding_roles).toBe(
		'["chair","secretary","member"]',
	)

	await page.goto(`${BASE}/index.php/apps/decidiq/motions/${idOf(motion)}`)
	const widget = page.getByTestId('motion-forwarding-tab')
	await widget.scrollIntoViewIfNeeded()
	await expect(widget.getByTestId('motion-forwarding-open')).toBeVisible()
})
