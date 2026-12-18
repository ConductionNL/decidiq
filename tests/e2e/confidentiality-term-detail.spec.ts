/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a confidentiality restriction records the decision that
 * imposed it, its planned end date and when it went to the ratifying body,
 * and its detail page shows all three (REQ-EMB-020).
 *
 * The spec seeds its own records, so it does not depend on an example set:
 * a college, a council, a college decision "Collegebesluit 2026-0912", a
 * council meeting with the agenda item "Raadsvoorstel tarieven
 * grondexploitatie", the restricted paper and a ground that needs
 * ratification. The restriction is imposed on 10 September 2026 by that
 * decision, lifts "Na gunning van de grondexploitatie" by 1 July 2027 and was
 * sent with the agenda item on 24 September 2026.
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-020-a-restriction-records-its-imposing-decision-and-planned-end-date
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'
import {
	cleanupAll,
	createObject,
	newLedger,
	objId,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const APP = `${BASE}/index.php/apps/decidiq`
const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const ids: Record<string, string> = {}
const DECISION_TITLE = `Collegebesluit 2026-0912 ${tag}`
const ITEM_TITLE = `Raadsvoorstel tarieven grondexploitatie ${tag}`
const RESTRICTION = {
	scope: 'document',
	imposedBy: 'executive-board',
	imposedAt: '2026-09-10T10:00:00+02:00',
	ratificationDeadline: '2026-10-15',
	liftingConditions: 'Na gunning van de grondexploitatie',
	liftBy: '2027-07-01',
	sentToBodyAt: '2026-09-24T10:00:00+02:00',
	lifecycle: 'imposed',
}

/**
 * Open the restriction page and bring the status timeline on screen: the
 * detail grid mounts a widget only once it scrolls into view.
 *
 * @param page The signed-in page.
 */
async function openTimeline(page: Page): Promise<void> {
	await page.goto(`${APP}/confidentiality-restrictions/${ids.restriction}`)
	const card = page.getByRole('group', { name: 'geheimhouding-timeline' })
	await card.scrollIntoViewIfNeeded()
	await expect(card.getByTestId('confidentiality-timeline-list')).toBeVisible()
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	const college = await createObject(page, ledger, 'governance-body', {
		name: `${tag} College van B en W`,
		bodyType: 'executive-board',
		domain: 'municipality',
	})
	const council = await createObject(page, ledger, 'governance-body', {
		name: `${tag} Gemeenteraad`,
		bodyType: 'legislative',
		domain: 'municipality',
	})
	ids.college = objId(college)
	ids.council = objId(council)
	const decision = await createObject(page, ledger, 'decision', {
		title: DECISION_TITLE,
		decisionDate: '2026-09-10',
	})
	ids.decision = objId(decision)
	const meeting = await createObject(page, ledger, 'meeting', {
		title: `${tag} Raadsvergadering`,
		scheduledDate: '2026-10-15T19:30:00Z',
		lifecycle: 'scheduled',
		governanceBody: ids.council,
	})
	ids.meeting = objId(meeting)
	const item = await createObject(page, ledger, 'agenda-item', {
		title: ITEM_TITLE,
		meeting: ids.meeting,
	})
	ids.item = objId(item)
	const doc = await createObject(page, ledger, 'digital-document', {
		name: `${tag} Onderbouwing tarieven grondexploitatie.pdf`,
		documentType: 'report',
	})
	ids.doc = objId(doc)
	const ground = await createObject(page, ledger, 'confidentiality-ground', {
		name: `${tag} Financiele belangen van de gemeente`,
		citation: 'Gemeentewet art. 25',
		category: 'municipalities-act',
		requiresRatification: true,
		active: true,
	})
	ids.ground = objId(ground)
	const restriction = await createObject(
		page,
		ledger,
		'confidentiality-restriction',
		{
			...RESTRICTION,
			targetDocument: ids.doc,
			ground: ids.ground,
			imposedByBody: ids.college,
			imposingDecision: ids.decision,
			sentWithAgendaItem: ids.item,
		},
	)
	ids.restriction = objId(restriction)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e embargo-geheimhouding::imposed-by-a-college-decision-with-an-end-date
test('the restriction page links the imposing college decision and reads the conditions with their end date', async ({
	page,
}) => {
	await openTimeline(page)

	const imposed = page.getByTestId('confidentiality-stage-imposed')
	const link = imposed.getByTestId('confidentiality-imposing-decision-link')
	await expect(link).toContainText(DECISION_TITLE)

	const conditions = page.getByTestId('confidentiality-lifting-conditions')
	await expect(conditions).toContainText(
		'Na gunning van de grondexploitatie, by July 1, 2027',
	)

	// Opgelegd links to the decision: following it opens that decision.
	await link.click()
	await expect(page).toHaveURL(new RegExp(`/decisions/${ids.decision}`))
	await expect(page.getByText(DECISION_TITLE).first()).toBeVisible()
})

// @e2e embargo-geheimhouding::sent-to-the-council
test('the timeline shows the day the restricted paper went to the council and with which agenda item', async ({
	page,
}) => {
	await openTimeline(page)

	const sent = page.getByTestId('confidentiality-stage-sent')
	await expect(sent).toContainText('Sent to the body with the proposal')
	await expect(sent).toContainText('September 24, 2026')
	await expect(sent).not.toContainText('Pending')
	await expect(sent.getByTestId('confidentiality-sent-agenda-link')).toContainText(
		ITEM_TITLE,
	)
})

// @e2e embargo-geheimhouding::an-end-date-before-the-start
test('a lift-by date before the imposition is refused with a message naming both dates', async ({
	page,
}) => {
	const before = await page.request.get(
		`${OR}/confidentiality-restriction/${ids.restriction}`,
	)
	expect(before.ok()).toBe(true)

	await page.goto(`${APP}/confidentiality-restrictions/${ids.restriction}`)
	await page
		.getByRole('button', { name: /^Edit$/ })
		.first()
		.click()
	const dialog = page.getByRole('dialog')
	const liftBy = dialog.getByLabel(/Lift by/i).first()
	await liftBy.fill('2026-09-01')
	await dialog.getByRole('button', { name: /^Save$/ }).click()

	// The edit dialog stays open and says why, naming both dates.
	await expect(
		dialog.getByText(
			/lift-by date 2026-09-01 is before the date it was imposed, 2026-09-10/,
		),
	).toBeVisible()

	// Nothing was stored: the record still lifts by 1 July 2027.
	const after = await page.request.get(
		`${OR}/confidentiality-restriction/${ids.restriction}`,
		{ headers: await writeHeaders(page) },
	)
	expect(String((await after.json()).liftBy)).toContain('2027-07-01')
})
