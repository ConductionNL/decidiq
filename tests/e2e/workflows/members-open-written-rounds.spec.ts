/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e — an ordinary member puts their own decision to the body in
 * writing (change members-open-written-rounds, task 6, REQ-WRS-007).
 *
 * Three ordinary members (role `member`, no chair, vice-chair or secretary) of a
 * body whose `writtenRoundOpeners` setting is `members`. The first member
 * drafts a decision through the API as themself, then opens the written round
 * from the decision page in the browser. All three answer "for" in their own
 * browser contexts, and the decision is adopted.
 *
 * A second body without the setting checks the default: there an ordinary
 * member's open request is refused with 403.
 *
 * Accounts, bodies, persons and memberships are seeded as the admin through the
 * OpenRegister object API and removed again in afterAll.
 *
 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md
 * @e2e members-open-written-rounds/requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else/req-wrs-007-s1-a-member-opens-a-written-round-where-the-body-allows-it
 * @e2e members-open-written-rounds/requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else/req-wrs-007-s2-the-default-stays-with-the-presiding-roles
 * @e2e members-open-written-rounds/requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else/req-wrs-007-s3-creating-a-decision-and-opening-a-round-are-not-answers
 * @e2e members-open-written-rounds/requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else/req-wrs-007-s4-a-draft-decision-is-put-in-writing-in-one-step
 * @e2e members-open-written-rounds/requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else/req-wrs-007-s5-the-page-tells-the-member-what-to-do-during-a-round
 */

import type { Browser, Page } from '@playwright/test'
import type { Actor } from '../support/api-actors.ts'

import { expect, test } from '@playwright/test'
import { randomBytes } from 'node:crypto'
import {
	actorFor,
	adminActor,
	APP_API,
	BASE,
	createObject,
	describe,
	disposeActors,
	listObjects,
	newRunId,
	ObjectLedger,
	readObject,
	removeAccounts,
	replaceObject,
	uuidOf,
} from '../support/api-actors.ts'
import { signInAs } from '../support/sign-in.ts'

test.describe.configure({ mode: 'serial' })

const run = newRunId()
const tag = `e2e-mow-${run}`
const ledger = new ObjectLedger([
	'vote',
	'voting-round',
	'membership',
	'person',
	'decision',
	'body-governance-configuration',
	'governance-body',
])

/** One account of this run. */
interface Account {
	uid: string
	password: string
	name: string
}

const accounts: Account[] = [1, 2, 3].map((i) => ({
	name: `${tag} member ${i}`,
	password: `Dq-${randomBytes(18).toString('hex')}-Pw1!`,
	uid: `mow-${i}-${run}`.slice(0, 60),
}))

let admin: Actor
const ids: Record<string, string> = {}
const pages: Page[] = []

/**
 * Sign in as `account` and open the decision's Route and voting tab, where the
 * written-resolution widget sits. `signInAs` marks the walkthrough, the setup
 * wizard and the support dialog as seen, so no mask intercepts a click.
 *
 * @param browser The browser.
 * @param account The account.
 * @return A page on the decision under test, on its Route and voting tab.
 */
async function decisionPageAs(browser: Browser, account: Account): Promise<Page> {
	const page = await signInAs(browser, account.uid, account.password)
	pages.push(page)
	await page.goto(`${BASE}/index.php/apps/decidiq/decisions/${ids.decision}`, {
		timeout: 60_000,
	})
	await openRouteTab(page)
	return page
}

/**
 * Open the Route and voting tab and wait for the written-resolution widget.
 *
 * @param page The decision page.
 * @return Resolves once the widget shows.
 */
async function openRouteTab(page: Page): Promise<void> {
	const tabs = page.getByRole('tablist', { name: 'Parts of this decision' })
	await tabs
		.getByRole('tab', { name: 'Route and voting' })
		.click({ timeout: 30_000 })
	await expect(page.getByTestId('written-resolution-tab')).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The decision's written voting round, as the admin.
 *
 * @return The round, or undefined while none exists.
 */
async function writtenRound(): Promise<any> {
	const { results } = await listObjects(admin, 'voting-round', {
		decision: ids.decision,
	})
	return results.find((r: any) => r.procedure === 'written')
}

/**
 * The decision as the admin reads it.
 *
 * @return The stored decision.
 */
async function storedDecision(): Promise<any> {
	return (await readObject(admin, 'decision', ids.decision)).json()
}

/**
 * Seed a body, optionally with `writtenRoundOpeners: members`, and an ordinary
 * membership in it for each given account.
 *
 * @param name The body name.
 * @param members Whether the body lets every member open a written round.
 * @param who The accounts that are members.
 * @return The body id.
 */
async function bodyWith(
	name: string,
	members: boolean,
	who: Account[],
): Promise<string> {
	const body = uuidOf(
		await createObject(admin, ledger, 'governance-body', {
			name,
			bodyType: 'operational',
			domain: 'general',
			active: true,
		}),
	)
	if (members) {
		await createObject(admin, ledger, 'body-governance-configuration', {
			governanceBody: body,
			writtenRoundOpeners: 'members',
		})
	}
	const yesterday = new Date(Date.now() - 86_400_000).toISOString()
	for (const account of who) {
		await createObject(admin, ledger, 'membership', {
			role: 'member',
			person: ids[`person-${account.uid}`],
			governanceBody: body,
			startDate: yesterday,
			votingWeight: 1,
		})
	}
	return body
}

test.beforeAll(async ({ playwright }) => {
	admin = await adminActor(playwright)

	for (const account of accounts) {
		const resp = await admin.ctx.post(
			`${BASE}/ocs/v2.php/cloud/users?format=json`,
			{ data: { password: account.password, userid: account.uid } },
		)
		expect(resp.ok(), await describe(resp)).toBe(true)
		ids[`person-${account.uid}`] = uuidOf(
			await createObject(admin, ledger, 'person', {
				name: account.name,
				nextcloudUserId: account.uid,
			}),
		)
	}

	ids.body = await bodyWith(`${tag} office board`, true, accounts)
	ids.defaultBody = await bodyWith(`${tag} default board`, false, [accounts[1]])

	// The first member drafts the decision as themself, as after a mail came in.
	const opener = await actorFor(playwright, accounts[0].uid, accounts[0].password)
	ids.decision = uuidOf(
		await createObject(opener, ledger, 'decision', {
			title: `${tag} Sign the office lease`,
			text: 'The board signs the lease for the new office.',
			governanceBody: ids.body,
		}),
	)
	await disposeActors(opener)
	expect((await storedDecision()).lifecycle).toBe('draft')
})

test.afterAll(async () => {
	for (const page of pages) {
		await page
			.context()
			.close()
			.catch(() => undefined)
	}
	const round = await writtenRound().catch(() => undefined)
	await ledger.cleanup(admin)
	if (round) {
		await admin.ctx
			.delete(
				`${BASE}/index.php/apps/openregister/api/objects/decidiq/voting-round/${uuidOf(round)}`,
			)
			.catch(() => undefined)
	}
	await removeAccounts(
		admin,
		accounts.map((a) => a.uid),
	)
	await disposeActors(admin)
})

test('S2: in a body without the setting an ordinary member may not open a round', async ({
	playwright,
}) => {
	const decision = uuidOf(
		await createObject(admin, ledger, 'decision', {
			title: `${tag} Repaint the meeting room`,
			text: 'The board repaints the meeting room.',
			governanceBody: ids.defaultBody,
		}),
	)
	const { '@self': _self, ...data } = await (
		await readObject(admin, 'decision', decision)
	).json()
	const saved = await replaceObject(admin, 'decision', decision, {
		...data,
		lifecycle: 'proposed',
	})
	expect(saved.status(), await describe(saved)).toBeLessThan(300)
	const member = await actorFor(playwright, accounts[1].uid, accounts[1].password)
	const resp = await member.ctx.post(`${APP_API}/voting-rounds`, {
		data: {
			procedure: 'written',
			decisionId: decision,
			governanceBodyId: ids.defaultBody,
			votingDeadline: new Date(Date.now() + 3 * 86_400_000).toISOString(),
		},
	})
	expect(resp.status(), await describe(resp)).toBe(403)
	await disposeActors(member)
})

test('S1 and S4: the member opens a written round on their own draft in one step', async ({
	browser,
}) => {
	const page = await decisionPageAs(browser, accounts[0])
	await page.getByTestId('written-resolution-open').click()

	const modal = page.getByTestId('written-resolution-modal')
	await expect(modal).toBeVisible()
	const deadline = new Date(Date.now() + 3 * 86_400_000)
	const local = new Date(
		deadline.getTime() - deadline.getTimezoneOffset() * 60_000,
	)
		.toISOString()
		.slice(0, 16)
	await page.locator('#decidiq-written-deadline').fill(local)
	await page.getByTestId('written-resolution-confirm').click()
	await expect(modal).toBeHidden({ timeout: 20_000 })

	await expect(page.getByTestId('written-resolution-progress')).toContainText(
		'0 of 3',
	)

	const round = await writtenRound()
	expect(round, 'a written round exists for the decision').toBeTruthy()
	expect(round.electorateUserIds.sort()).toEqual(accounts.map((a) => a.uid).sort())
	ids.round = uuidOf(round)

	const decision = await storedDecision()
	expect(decision.lifecycle, 'the draft moved to proposed').toBe('proposed')
	expect(decision.writtenRoundState).toBe('open')
	expect(
		decision.writtenRoundDeadline,
		'the deadline is copied to the decision',
	).toBeTruthy()
	expect(
		decision.proposer,
		'the creator is named as the one who submitted it',
	).toBe(accounts[0].name)
})

test('S3 and S5: the opener has no answer yet and the page says what to do', async ({
	browser,
}) => {
	const page = await decisionPageAs(browser, accounts[0])
	const card = page.getByTestId('cn-detail-page-next-step')
	await expect(card).toContainText('It is being decided in writing', {
		timeout: 20_000,
	})
	await expect(card).toContainText('the round closes on')
	await expect(card).not.toContainText('Bring it to a meeting')
	const item = card
		.getByTestId('cn-next-step-item')
		.filter({ hasText: 'Answer the written round' })
	await expect(item).toBeVisible()
	await expect(item).not.toHaveClass(/cn-next-step-card__item--done/)

	// The opener is in the electorate like everyone else and has not answered.
	const tab = page.getByTestId('written-resolution-tab')
	await expect(tab).toContainText(accounts[0].name)
	await expect(tab).toContainText('No answer')
	await expect(page.getByTestId('written-resolution-answers')).toBeVisible()
})

test('all three members answer for and the decision is adopted', async ({
	browser,
}) => {
	for (const [i, account] of accounts.entries()) {
		const page = await decisionPageAs(browser, account)
		const answers = page.getByTestId('written-resolution-answers')
		await expect(answers).toBeVisible()
		await answers.getByTestId('written-answer-for').click()
		if (i < accounts.length - 1) {
			await expect(
				page.getByTestId('written-resolution-progress'),
			).toContainText(`${i + 1} of 3`)
		}
		if (i === 0) {
			// The opener's own answer is ticked on the next-step card, with its label.
			// The card reads the answer when the page loads, so load it again.
			await page.reload()
			await openRouteTab(page)
			const card = page.getByTestId('cn-detail-page-next-step')
			await expect(card).toContainText('You answered: For', {
				timeout: 20_000,
			})
			const item = card
				.getByTestId('cn-next-step-item')
				.filter({ hasText: 'Answer the written round' })
			await expect(item).toHaveClass(/cn-next-step-card__item--done/)
		}
	}

	// The last answer closes the round; poll until the close is stored.
	await expect
		.poll(async () => (await writtenRound())?.closedAt ?? null, {
			message: 'the round closed on the last answer',
			timeout: 20_000,
		})
		.toBeTruthy()
	const round = await writtenRound()
	expect(round.result).toBe('adopted')

	const decision = await storedDecision()
	expect(decision.lifecycle).toBe('decided')
	expect(decision.writtenRoundState).toBe('closed')
})
