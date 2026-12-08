/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: organisation goals in the browser, on this run's own seed
 * (openspec/specs/organisation-goals). goal-page.spec.ts reads the
 * municipality example goal; this spec needs no example set.
 *
 * What a person does and sees:
 * - adds a minimal department goal through the Add Goal form, without an
 *   owner, and it starts as Draft (REQ-001, REQ-002);
 * - moves a goal's status in the edit form: a step back to draft is refused,
 *   active to achieved is taken, and an achieved goal has no way out (REQ-003);
 * - reads the progress card as counts of what points at the goal, and sees it
 *   move when a commitment is settled or an action item moves to another goal
 *   (REQ-004, REQ-013);
 * - sees a department goal under its org-wide parent, and a third level not
 *   counted at the top (REQ-005);
 * - finds the goal named on the commitment, action item, planned agenda item
 *   and decision that serve it, and links a decision through the decision
 *   form, where an achieved goal is not offered (REQ-006 to REQ-010). The
 *   goal shows as its title, not yet as a link: the shared data widget renders
 *   no reference as a link, so REQ-008 and REQ-010's link steps stay uncovered;
 * - sees an empty contributions list on a goal nothing points at (REQ-011);
 * - finds Goals in the Tasks & Commitments group of the menu (REQ-009).
 *
 * @spec openspec/specs/organisation-goals/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	BASE,
	cleanupAll,
	createObject,
	getObject,
	listObjects,
	newLedger,
	objId,
	writeHeaders,
} from './workflows/governance-fixture.ts'

const ledger = newLedger()
const tag = `e2e-${ledger.runId}`
const APP = `${BASE}/index.php/apps/decidiq`
const OR = `${BASE}/index.php/apps/openregister/api/objects/decidiq`
const ACTION_API = `${APP}/api/action-items`

const ids: Record<string, string> = {}
const actionUids: string[] = []

const ORG_GOAL = `${tag} Mobiliteitsvisie 2030`
const DEPT_GOAL = `${tag} Verlichte fietsroutes 2027`
const QUARTER_GOAL = `${tag} Schoolroutes Q1`
const OTHER_GOAL = `${tag} Minder parkeerdruk`
const DONE_GOAL = `${tag} Afgerond doel`
const EMPTY_GOAL = `${tag} Doel zonder bijdragen`
const NEW_GOAL = `${tag} Wachttijden balie omlaag`

test.describe.configure({ mode: 'serial' })

/**
 * Create an action item through the app's own API: action items are CalDAV
 * tasks, and OpenRegister refuses a write to their projection.
 *
 * @param page   The signed-in page.
 * @param title  The task title.
 * @param extra  Further fields (goal, taskStatus).
 * @return The projected object's id and the task uid.
 */
async function seedActionItem(
	page: Page,
	title: string,
	extra: Record<string, unknown>,
): Promise<{ id: string; uid: string }> {
	const resp = await page.request.post(ACTION_API, {
		headers: await writeHeaders(page),
		data: { title, assignee: 'admin', taskStatus: 'open', ...extra },
	})
	expect(resp.status(), await resp.text()).toBeLessThan(300)
	const item = (await resp.json()).actionItem
	actionUids.push(String(item.uid))
	return { id: String(item.objectUuid), uid: String(item.uid) }
}

/**
 * A goal seeded for this run.
 *
 * @param page  The signed-in page.
 * @param key   The key in `ids`.
 * @param data  The goal's own fields.
 */
async function seedGoal(
	page: Page,
	key: string,
	data: Record<string, unknown>,
): Promise<void> {
	const goal = await createObject(page, ledger, 'goal', {
		description: 'Seeded by the organisation goals e2e test.',
		horizon: 'annual',
		body: ids.dept,
		deadline: '2027-12-31',
		...data,
	})
	ids[key] = objId(goal)
}

/**
 * Pick an option of a form combobox by typing part of its label.
 *
 * @param page The page.
 * @param box  The combobox.
 * @param text Text the option contains.
 */
async function choose(page: Page, box: Locator, text: string): Promise<void> {
	await box.click()
	await page.keyboard.type(text)
	await page
		.getByRole('option', { name: new RegExp(text) })
		.first()
		.click()
}

/**
 * Open a goal page and wait for its progress card.
 *
 * @param page The page.
 * @param id   The goal's id.
 */
async function openGoal(page: Page, id: string): Promise<void> {
	await page.goto(`${APP}/goals/${id}`)
	await expect(page.getByTestId('goal-progress')).toBeVisible({ timeout: 30_000 })
}

/**
 * The goal page's contributions list, scrolled into view: a widget low on the
 * page mounts its component only once it is seen.
 *
 * @param page The page, on a goal.
 * @return The list.
 */
async function contributions(page: Page): Promise<Locator> {
	const host = page.getByRole('group', { name: 'goal-contributions', exact: true })
	await host.scrollIntoViewIfNeeded()
	const list = page.getByTestId('goal-contributions')
	await expect(list).toBeVisible({ timeout: 20_000 })
	return list
}

test.beforeAll(async ({ browser }) => {
	test.setTimeout(180_000)
	const page = await browser.newPage()
	ids.council = objId(
		await createObject(page, ledger, 'governance-body', {
			name: `${tag} Gemeenteraad`,
			bodyType: 'legislative',
		}),
	)
	ids.dept = objId(
		await createObject(page, ledger, 'governance-body', {
			name: `${tag} Afdeling Mobiliteit`,
			bodyType: 'operational',
		}),
	)
	ids.person = objId(
		await createObject(page, ledger, 'person', { name: `${tag} Sanne Smit` }),
	)
	ids.meeting = objId(
		await createObject(page, ledger, 'meeting', {
			title: `${tag} Raadsvergadering`,
			governanceBody: ids.council,
			scheduledDate: '2027-02-01T19:00:00Z',
		}),
	)

	await seedGoal(page, 'org', {
		title: ORG_GOAL,
		horizon: 'multi-year',
		body: ids.council,
		deadline: '2030-12-31',
		status: 'active',
	})
	await seedGoal(page, 'dept', {
		title: DEPT_GOAL,
		parentGoal: ids.org,
		status: 'active',
	})
	await seedGoal(page, 'quarter', {
		title: QUARTER_GOAL,
		horizon: 'quarterly',
		parentGoal: ids.dept,
		deadline: '2027-03-31',
		status: 'active',
	})
	await seedGoal(page, 'other', { title: OTHER_GOAL, status: 'active' })
	await seedGoal(page, 'done', { title: DONE_GOAL, status: 'achieved' })
	await seedGoal(page, 'empty', { title: EMPTY_GOAL })

	// Two commitments on the department goal: one disposed, one in execution.
	const commitment = {
		madeBy: ids.person,
		meeting: ids.meeting,
		directedTo: ids.council,
		goal: ids.dept,
	}
	ids.disposed = objId(
		await createObject(page, ledger, 'governance-commitment', {
			...commitment,
			text: `${tag} Toezegging verlichting afgedaan`,
			lifecycle: 'disposed',
		}),
	)
	ids.running = objId(
		await createObject(page, ledger, 'governance-commitment', {
			...commitment,
			text: `${tag} Toezegging verlichting loopt`,
			lifecycle: 'in-execution',
		}),
	)

	// Three action items: two completed, one open.
	for (const [n, taskStatus] of [
		[1, 'completed'],
		[2, 'completed'],
		[3, 'open'],
	] as const) {
		const item = await seedActionItem(page, `${tag} Actiepunt ${n}`, {
			goal: ids.dept,
			taskStatus,
		})
		ids[`action${n}`] = item.id
		ids[`actionUid${n}`] = item.uid
	}

	ids.planned = objId(
		await createObject(page, ledger, 'planned-agenda-item', {
			subject: `${tag} Fietsnota`,
			governanceBody: ids.council,
			plannedPeriod: '2027-Q1',
			expectedType: 'decision',
			ownerType: 'college',
			lifecycle: 'planned',
			goal: ids.dept,
		}),
	)
	ids.decision = objId(
		await createObject(page, ledger, 'decision', {
			title: `${tag} Raadsvoorstel verlichting fietspaden`,
			decisionType: 'meeting-outcome',
		}),
	)
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	const headers = await writeHeaders(page)
	for (const uid of actionUids) {
		await page.request
			.delete(`${ACTION_API}/${encodeURIComponent(uid)}`, { headers })
			.catch(() => undefined)
	}
	// The goal made through the form is not in the ledger: find it by title.
	for (const goal of await listObjects(page, 'goal', 500)) {
		if (
			String(goal.title ?? '').startsWith(tag)
			&& !Object.values(ids).includes(objId(goal))
		) {
			await page.request.delete(`${OR}/goal/${objId(goal)}`, { headers })
		}
	}
	await cleanupAll(page, ledger)
	await page.close()
})

// @e2e organisation-goals::menu-placement-is-a-documented-handoff-not-a-file-edit
test('Goals sits in the Tasks & Commitments group of the menu and opens the goals list', async ({
	page,
}) => {
	await page.goto(`${APP}/goals`)
	const nav = page.locator('#app-navigation-vue, .app-navigation').first()
	const group = nav
		.locator('li')
		.filter({
			has: page.getByText('Tasks & Commitments', { exact: true }),
		})
		.first()
	const goals = group.getByRole('link', { name: 'Goals', exact: true })
	await expect(goals).toBeVisible()
	await expect(goals).toHaveAttribute('href', /\/goals$/)
	await expect(page.getByRole('button', { name: 'Add Goal' })).toBeVisible()
})

// @e2e organisation-goals::creating-a-minimal-goal
// @e2e organisation-goals::goal-horizon-spans-every-planning-cadence
// @e2e organisation-goals::department-level-goal
// @e2e organisation-goals::goal-without-a-named-owner-is-still-valid
test('a minimal department goal without an owner is added through the form and starts as draft', async ({
	page,
}) => {
	test.setTimeout(90_000)
	await page.goto(`${APP}/goals`)
	await page.getByRole('button', { name: 'Add Goal' }).click()
	const dialog = page.getByRole('dialog', { name: 'Create Goal' })
	const create = dialog.getByRole('button', { name: 'Create' })

	// The calculated rates are not typed in, and the status starts filled in.
	await expect(dialog.getByText('Commitment settlement rate')).toHaveCount(0)
	await expect(dialog.getByText('Action item completion rate')).toHaveCount(0)
	await expect(dialog.getByText(/-&gt;/)).toHaveCount(0)

	// Without a title, body or deadline the form will not save.
	await expect(create).toBeDisabled()
	await expect(dialog.getByText(/Fill in: .*Title/)).toBeVisible()
	await expect(dialog.getByText(/Fill in: .*Status/)).toHaveCount(0)

	await dialog.getByRole('textbox', { name: 'Title' }).fill(NEW_GOAL)
	await dialog
		.getByRole('textbox', { name: 'Description' })
		.fill('De gemiddelde wachttijd aan de balie gaat onder de tien minuten.')
	await dialog.getByRole('textbox', { name: 'Deadline' }).fill('2027-01-01')

	// Every planning cadence is on offer.
	await dialog.getByRole('combobox', { name: 'Horizon' }).click()
	for (const horizon of ['multi-year', 'annual', 'quarterly']) {
		await expect(
			page.getByRole('option', { name: horizon, exact: true }),
		).toBeVisible()
	}
	await page.getByRole('option', { name: 'annual', exact: true }).click()

	await expect(create).toBeDisabled()
	await choose(
		page,
		dialog.getByRole('combobox', { name: 'Governance body' }),
		`${tag} Afdeling Mobiliteit`,
	)
	await expect(create).toBeEnabled()
	await create.click()
	await expect(dialog).toBeHidden({ timeout: 20_000 })

	// The list shows it, scoped to the department, as draft.
	await page
		.getByPlaceholder(/Search/)
		.first()
		.fill(NEW_GOAL)
	const row = page.locator('tbody tr').filter({ hasText: NEW_GOAL })
	await expect(row).toHaveCount(1)
	await expect(row).toContainText(`${tag} Afdeling Mobiliteit`)
	await expect(row).toContainText('annual')
	await expect(row).toContainText('draft')

	// Its page: no owner, the department as body, Draft is the current step.
	await row.getByRole('link', { name: NEW_GOAL }).click()
	await expect(page).toHaveURL(/\/goals\/[0-9a-f-]{36}(\?|$)/)
	await expect(page.getByTestId('goal-step-draft')).toHaveAttribute(
		'aria-current',
		'step',
	)
	const data = page.getByRole('group', { name: 'goal-data', exact: true })
	await expect(data).toContainText(`${tag} Afdeling Mobiliteit`)
	const saved = (await listObjects(page, 'goal', 500)).find(
		(g) => g.title === NEW_GOAL,
	)
	expect(saved?.status).toBe('draft')
	expect(saved?.owner ?? null).toBeNull()
})

// @e2e organisation-goals::guarded-transition
// @e2e organisation-goals::terminal-state-has-no-outgoing-transition
test('an active goal cannot go back to draft, can be achieved, and an achieved goal stays achieved', async ({
	page,
}) => {
	test.setTimeout(120_000)

	/**
	 * Pick a status in the goal's edit form and save.
	 *
	 * @param status The status to pick.
	 * @return The edit dialog.
	 */
	async function setStatus(status: string): Promise<Locator> {
		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog').last()
		await dialog.getByRole('combobox', { name: 'Status' }).click()
		await page.getByRole('option', { name: status, exact: true }).click()
		await dialog.getByRole('button', { name: /^Save/ }).click()
		return dialog
	}

	await openGoal(page, ids.other)
	const refused = await setStatus('draft')
	await expect(refused).toContainText(/transition|draft/i, { timeout: 15_000 })
	await expect(refused).toBeVisible()
	expect((await getObject(page, 'goal', ids.other)).status).toBe('active')
	await page.keyboard.press('Escape')

	await openGoal(page, ids.other)
	const taken = await setStatus('achieved')
	await expect(taken).toBeHidden({ timeout: 15_000 })
	await expect(page.getByTestId('goal-step-achieved')).toContainText('Done')
	expect((await getObject(page, 'goal', ids.other)).status).toBe('achieved')

	// From achieved no way leads anywhere.
	await openGoal(page, ids.other)
	const stuck = await setStatus('active')
	await expect(stuck).toContainText(/transition|active/i, { timeout: 15_000 })
	expect((await getObject(page, 'goal', ids.other)).status).toBe('achieved')
})

// @e2e organisation-goals::progress-reflects-linked-commitments
// @e2e organisation-goals::progress-reflects-linked-action-items
// @e2e organisation-goals::commitment-linked-to-a-goal
// @e2e organisation-goals::action-item-linked-to-a-goal-round-trips
test('the goal page counts its commitments and action items, and each of them names the goal', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await openGoal(page, ids.dept)
	await expect(page.getByTestId('goal-progress-commitments')).toContainText(
		'1 of 2',
	)
	await expect(page.getByTestId('goal-progress-action-items')).toContainText(
		'2 of 3',
	)
	await contributions(page)
	await expect(page.getByTestId('goal-contributions-total')).toHaveText('6')

	// The commitment, the action item and the planned agenda item each name
	// the goal by its title, resolved from the stored reference.
	for (const [route, id] of [
		['commitments', ids.running],
		['action-items', ids.actionUid3],
		['planned-agenda', ids.planned],
	]) {
		await page.goto(`${APP}/${route}/${id}`)
		const main = page.locator('main')
		await expect(
			main.getByText(DEPT_GOAL, { exact: true }).first(),
			route,
		).toBeVisible({ timeout: 30_000 })
		await expect(main.getByText(ids.dept), route).toHaveCount(0)
	}
})

// @e2e organisation-goals::a-finished-goal-is-not-offered
test('a clerk links a decision to a goal in the decision form, where an achieved goal is not offered', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await page.goto(`${APP}/decisions/${ids.decision}`)
	await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
	const dialog = page.getByRole('dialog').last()
	const picker = dialog.getByRole('combobox', { name: /^Goal/ })
	await picker.click()
	await page.keyboard.type(tag)
	await expect(
		page.getByRole('option', { name: new RegExp(DEPT_GOAL) }),
	).toBeVisible({ timeout: 15_000 })
	await expect(
		page.getByRole('option', { name: new RegExp(DONE_GOAL) }),
	).toHaveCount(0)
	await page
		.getByRole('option', { name: new RegExp(DEPT_GOAL) })
		.first()
		.click()
	await dialog.getByRole('button', { name: /^Save/ }).click()
	await expect(dialog).toBeHidden({ timeout: 15_000 })

	expect((await getObject(page, 'decision', ids.decision)).goal).toBe(ids.dept)
	await page.reload()
	await expect(
		page.locator('main').getByText(DEPT_GOAL, { exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })

	// The goal page now lists the decision among what contributes to it.
	await openGoal(page, ids.dept)
	await contributions(page)
	await expect(page.getByTestId('goal-contributions-total')).toHaveText('7')
	await page.getByTestId('goal-contributions-all').click()
	await expect(page.getByTestId('goal-contribution-decision')).toContainText(
		`${tag} Raadsvoorstel verlichting fietspaden`,
	)
})

// @e2e organisation-goals::department-goal-cascades-from-an-org-wide-goal
// @e2e organisation-goals::multi-level-cascade-is-out-of-scope
test('a department goal shows under its org-wide parent, and a third level is not counted at the top', async ({
	page,
}) => {
	await openGoal(page, ids.org)
	const subgoals = page.getByRole('group', { name: 'goal-subgoals', exact: true })
	await subgoals.scrollIntoViewIfNeeded()
	await expect(
		subgoals.getByRole('row').filter({ hasText: DEPT_GOAL }),
	).toHaveCount(1)
	await expect(
		subgoals.getByRole('row').filter({ hasText: QUARTER_GOAL }),
	).toHaveCount(0)
	await expect(page.getByTestId('goal-progress-subgoals')).toContainText('0 of 1')
	await expect(page.getByTestId('goal-parent')).toContainText(
		'This goal has no parent goal.',
	)

	await openGoal(page, ids.dept)
	await expect(page.getByTestId('goal-parent-link')).toContainText(ORG_GOAL)
	await expect(page.getByTestId('goal-parent-summary')).toContainText(
		'1 sub-goal, of which 0 reached',
	)

	await openGoal(page, ids.quarter)
	await expect(page.getByTestId('goal-parent-link')).toContainText(DEPT_GOAL)
})

// @e2e organisation-goals::settling-a-commitment-moves-the-count
test('settling a commitment on its page moves the goal page count without editing the goal', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await openGoal(page, ids.dept)
	await expect(page.getByTestId('goal-progress-commitments')).toContainText(
		'1 of 2',
	)

	await page.goto(`${APP}/commitments/${ids.running}`)
	await page.getByRole('button', { name: 'Record settlement' }).click()
	const dialog = page.getByRole('dialog').last()
	const note = dialog.getByRole('textbox').first()
	if (await note.isVisible().catch(() => false)) {
		await note.fill('Alle fietspaden hebben verlichting.')
	}
	await dialog
		.getByRole('button', { name: /Record|Save|Settle|Confirm/ })
		.last()
		.click()
	await expect(dialog).toBeHidden({ timeout: 15_000 })
	await expect
		.poll(
			async () =>
				(await getObject(page, 'governance-commitment', ids.running))
					.lifecycle,
		)
		.toBe('disposed')

	await openGoal(page, ids.dept)
	await expect(page.getByTestId('goal-progress-commitments')).toContainText(
		'2 of 2',
	)
})

// @e2e organisation-goals::moving-an-action-item-to-another-goal
test('moving an action item to another goal moves it between the two goal pages', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await openGoal(page, ids.other)
	await expect(page.getByTestId('goal-progress-action-items')).toHaveCount(0)

	// The move goes through the app's own action-item endpoint, the write path
	// of a CalDAV task: the action item page's Edit form patches the read-only
	// projection and is refused (queued as a product gap), so the browser part
	// here is what both goal pages show afterwards.
	const moved = await page.request.put(
		`${ACTION_API}/${encodeURIComponent(ids.actionUid3)}`,
		{ headers: await writeHeaders(page), data: { goal: ids.other } },
	)
	expect(moved.status(), await moved.text()).toBeLessThan(300)

	await page.goto(`${APP}/action-items/${ids.actionUid3}`)
	await expect(
		page.locator('main').getByText(OTHER_GOAL, { exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })

	await openGoal(page, ids.dept)
	await expect(page.getByTestId('goal-progress-action-items')).toContainText(
		'2 of 2',
	)
	await openGoal(page, ids.other)
	await expect(page.getByTestId('goal-progress-action-items')).toContainText(
		'0 of 1',
	)
})

// @e2e organisation-goals::a-goal-nothing-points-at
test('a goal nothing points at says so in its contributions list', async ({
	page,
}) => {
	await openGoal(page, ids.empty)
	const list = await contributions(page)
	await expect(page.getByTestId('goal-contributions-empty')).toHaveText(
		'Nothing is linked to this goal yet.',
	)
	await expect(list.locator('tbody tr')).toHaveCount(0)
	await expect(page.getByTestId('goal-progress')).toContainText(
		'Nothing to measure yet.',
	)
})
