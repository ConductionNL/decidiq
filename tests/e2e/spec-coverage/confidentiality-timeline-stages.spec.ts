/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: the status timeline on a confidentiality restriction's
 * detail page (REQ-EMB-010, REQ-EMB-012). Each test seeds its own restriction
 * with this run's tag, opens its page and reads the stages the board sees:
 * what is done, what is still pending, what is overdue, and where the links go.
 *
 * Everything is deleted in afterAll.
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	objId,
} from '../workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const ids: Record<string, string> = {}

test.describe.configure({ mode: 'serial' })
test.setTimeout(180_000)

/**
 * Seed one restriction on the shared body and ground.
 *
 * @param page The admin page
 * @param extra The fields that make this restriction different
 * @return The new restriction's id
 */
async function restrictionWith(
	page: Page,
	extra: Record<string, unknown>,
): Promise<string> {
	const restriction = await createObject(
		page,
		ledger,
		'confidentiality-restriction',
		{
			scope: 'document',
			targetDocument: ids.document,
			ground: ids.ground,
			imposedBy: 'body',
			imposedByBody: ids.body,
			imposedAt: new Date().toISOString(),
			lifecycle: 'imposed',
			...extra,
		},
	)
	return objId(restriction)
}

/**
 * Open a restriction's page and wait for its timeline.
 *
 * @param page The page
 * @param id The restriction's id
 */
async function openTimeline(page: Page, id: string): Promise<void> {
	await page.goto(`${BASE}/index.php/apps/decidiq/confidentiality-restrictions/${id}`)
	// Close Nextcloud's first-run dialog, then bring the timeline into view
	// (the detail page draws its widgets as they scroll in).
	await page.keyboard.press('Escape')
	const list = page.getByTestId('confidentiality-timeline-list')
	await expect(list).toBeAttached({ timeout: 60_000 })
	await list.scrollIntoViewIfNeeded()
	await expect(list).toBeVisible()
}

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const body = await createObject(page, ledger, 'governance-body', {
		name: `${tag} Gemeenteraad`,
		bodyType: 'legislative',
		domain: 'municipality',
	})
	ids.body = objId(body)
	const document = await createObject(page, ledger, 'digital-document', {
		name: `${tag} Grondexploitatie-rapport`,
		documentType: 'report',
	})
	ids.document = objId(document)
	const ground = await createObject(page, ledger, 'confidentiality-ground', {
		name: `${tag} Financial interests`,
		citation: 'Gemeentewet art. 87',
		category: 'municipalities-act',
		requiresRatification: true,
		active: true,
	})
	ids.ground = objId(ground)
	const decision = await createObject(page, ledger, 'decision', {
		title: `${tag} Bekrachtigingsbesluit`,
		text: 'De raad bekrachtigt de geheimhouding.',
		decisionDate: '2026-10-15',
		lifecycle: 'decided',
	})
	ids.decision = objId(decision)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e embargo-geheimhouding::imposed-only-record-shows-two-pending-stages
test('a restriction that was only imposed shows ratification and lifting as pending', async ({
	page,
}) => {
	const id = await restrictionWith(page, {})
	await openTimeline(page, id)

	await expect(page.getByTestId('confidentiality-stage-imposed')).not.toContainText(
		'Pending',
	)
	const ratification = page.getByTestId('confidentiality-stage-ratification')
	const lifting = page.getByTestId('confidentiality-stage-dissolution')
	await expect(ratification).toContainText('Pending')
	await expect(lifting).toContainText('Pending')
	// Pending is not a hidden stage and not an overdue one.
	await expect(page.getByTestId('confidentiality-stage-overdue')).toHaveCount(0)
})

// @e2e embargo-geheimhouding::overdue-bekrachtiging-is-visually-distinguished
test('a ratification deadline in the past reads Overdue, one in the future reads Pending', async ({
	page,
}) => {
	const late = await restrictionWith(page, { ratificationDeadline: '2020-01-15' })
	await openTimeline(page, late)
	const overdue = page
		.getByTestId('confidentiality-stage-ratification')
		.getByTestId('confidentiality-stage-overdue')
	await expect(overdue).toBeVisible()
	await expect(overdue).toHaveText('Overdue')
	await expect(
		page.getByTestId('confidentiality-stage-ratification'),
	).not.toContainText('Pending')

	const ahead = await restrictionWith(page, { ratificationDeadline: '2098-01-15' })
	await openTimeline(page, ahead)
	const notDue = page.getByTestId('confidentiality-stage-ratification')
	await expect(notDue).toContainText('Pending')
	await expect(notDue.getByTestId('confidentiality-stage-overdue')).toHaveCount(0)
})

// @e2e embargo-geheimhouding::ratified-record-links-to-its-ratification-decision
test('a ratified restriction shows the ratification date and a link to the decision', async ({
	page,
}) => {
	const id = await restrictionWith(page, {
		ratificationDate: '2026-10-15',
		ratificationDecision: ids.decision,
		ratificationDeadline: '2020-01-15',
	})
	await openTimeline(page, id)

	const stage = page.getByTestId('confidentiality-stage-ratification')
	await expect(stage).not.toContainText('Pending')
	// A ratified record is never overdue, whatever its stored deadline says.
	await expect(stage.getByTestId('confidentiality-stage-overdue')).toHaveCount(0)
	await expect(stage).toContainText('2026')
	const link = stage.getByTestId('confidentiality-ratification-decision-link')
	await expect(link).toBeVisible()
	await link.click()
	await expect(page).toHaveURL(new RegExp(`/decisions/${ids.decision}`))
})

// @e2e embargo-geheimhouding::document-targeted-geheimhouding-links-to-the-document
test('a restriction on a document links to that document', async ({ page }) => {
	const id = await restrictionWith(page, {})
	await openTimeline(page, id)

	const target = page.getByTestId('confidentiality-target')
	await expect(target).toBeVisible()
	await expect(target).toContainText(`${tag} Grondexploitatie-rapport`)
	const link = page.getByTestId('confidentiality-target-link')
	await expect(link).toBeVisible()
	await link.click()
	await expect(page).toHaveURL(new RegExp(`/${ids.document}`))
})
