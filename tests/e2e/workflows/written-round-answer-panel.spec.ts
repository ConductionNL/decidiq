/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e: a member who is not a Nextcloud admin answers a written round
 * in one step and sees it count (story decidiq#3745).
 *
 * Three ordinary members of a body whose `writtenRoundOpeners` is `members`.
 * The first drafts a decision and opens the written round as themself, so the
 * opener is a plain member. Then:
 *  - the opener sees every member's answer links, another member does not;
 *  - the second member follows their in-app link (what the notification
 *    "A decision is waiting for your answer" carries), lands on the answer
 *    buttons, answers, and the table shows "1 of 3" without a reload;
 *  - the third member presses "Answer the written round" on the Overview and
 *    lands on the answer buttons.
 *
 * Accounts and objects are seeded as the admin and removed in afterAll.
 *
 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md
 * @e2e written-round-answer-links/requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal/req-wrs-008-s1-two-links-per-member-when-the-round-opens
 * @e2e written-round-answer-links/requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal/req-wrs-008-s3-answering-through-the-in-app-link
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
	newRunId,
	ObjectLedger,
	removeAccounts,
	uuidOf,
} from '../support/api-actors.ts'
import { signInAs } from '../support/sign-in.ts'

test.describe.configure({ mode: 'serial' })

const run = newRunId()
const tag = `e2e-wap-${run}`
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
	uid: `wap-${i}-${run}`.slice(0, 60),
}))

let admin: Actor
const ids: Record<string, string> = {}
const pages: Page[] = []

/**
 * Sign in as an account in its own browser context.
 *
 * @param browser The browser.
 * @param account The account.
 * @return The signed-in page.
 */
async function pageAs(browser: Browser, account: Account): Promise<Page> {
	const page = await signInAs(browser, account.uid, account.password)
	pages.push(page)
	return page
}

/**
 * The answer links of the round as one account asks for them.
 *
 * @param playwright The Playwright instance.
 * @param account The account.
 * @return The response status and body.
 */
async function answerLinksAs(playwright: any, account: Account): Promise<{ status: number, body: any }> {
	const actor = await actorFor(playwright, account.uid, account.password)
	const resp = await actor.ctx.get(`${APP_API}/voting-rounds/${ids.round}/answer-links`)
	const body = await resp.json().catch(() => null)
	await disposeActors(actor)
	return { status: resp.status(), body }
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

	ids.body = uuidOf(
		await createObject(admin, ledger, 'governance-body', {
			name: `${tag} management team`,
			bodyType: 'operational',
			domain: 'general',
			active: true,
		}),
	)
	await createObject(admin, ledger, 'body-governance-configuration', {
		governanceBody: ids.body,
		writtenRoundOpeners: 'members',
	})
	const yesterday = new Date(Date.now() - 86_400_000).toISOString()
	for (const account of accounts) {
		await createObject(admin, ledger, 'membership', {
			role: 'member',
			person: ids[`person-${account.uid}`],
			governanceBody: ids.body,
			startDate: yesterday,
			votingWeight: 1,
		})
	}

	// The first member drafts the decision and puts it in writing as themself.
	const opener = await actorFor(playwright, accounts[0].uid, accounts[0].password)
	ids.decision = uuidOf(
		await createObject(opener, ledger, 'decision', {
			title: `${tag} Buy new laptops`,
			text: 'The team buys new laptops.',
			governanceBody: ids.body,
		}),
	)
	const opened = await opener.ctx.post(`${APP_API}/voting-rounds`, {
		data: {
			procedure: 'written',
			decisionId: ids.decision,
			governanceBodyId: ids.body,
			votingDeadline: new Date(Date.now() + 3 * 86_400_000).toISOString(),
		},
	})
	expect(opened.status(), await describe(opened)).toBeLessThan(300)
	ids.round = uuidOf(await opened.json())
	await disposeActors(opener)
})

test.afterAll(async () => {
	for (const page of pages) {
		await page
			.context()
			.close()
			.catch(() => undefined)
	}
	if (ids.round) {
		await admin.ctx
			.delete(`${BASE}/index.php/apps/openregister/api/objects/decidiq/voting-round/${ids.round}`)
			.catch(() => undefined)
	}
	await ledger.cleanup(admin)
	await removeAccounts(
		admin,
		accounts.map((a) => a.uid),
	)
	await disposeActors(admin)
})

test('S1: the plain member who opened the round sees every member\'s links, another member does not', async ({
	playwright,
	browser,
}) => {
	const opener = await answerLinksAs(playwright, accounts[0])
	expect(opener.status, JSON.stringify(opener.body)).toBe(200)
	expect(opener.body.links.map((l: any) => l.userId).sort()).toEqual(accounts.map((a) => a.uid).sort())
	for (const link of opener.body.links) {
		expect(link.inAppLink).toContain(`/decisions/${ids.decision}?answer=1`)
	}
	ids.inAppLink = opener.body.links.find((l: any) => l.userId === accounts[1].uid).inAppLink

	const other = await answerLinksAs(playwright, accounts[1])
	expect(other.status).toBe(403)

	const page = await pageAs(browser, accounts[0])
	await page.goto(`${BASE}/index.php/apps/decidiq/decisions/${ids.decision}#decision-panel-route`, { timeout: 60_000 })
	await expect(page.getByTestId('written-round-links')).toBeVisible({ timeout: 30_000 })
})

test('S3: the in-app link opens the answer buttons and an answer counts without a reload', async ({
	browser,
}) => {
	const page = await pageAs(browser, accounts[1])
	const link = new URL(ids.inAppLink)
	const path = link.pathname.replace(/^.*?\/apps\//, '/index.php/apps/')
	await page.goto(`${BASE}${path}${link.search}`, { timeout: 60_000 })

	// No tab click: the link lands on "Route and voting" with the answer buttons.
	const answers = page.getByTestId('written-resolution-answers')
	await expect(answers).toBeVisible({ timeout: 30_000 })
	await expect(
		page.getByRole('tablist', { name: 'Parts of this decision' }).getByRole('tab', { name: 'Route and voting' }),
	).toHaveAttribute('aria-selected', 'true')
	await expect(page.getByTestId('written-resolution-progress')).toContainText('0 of 3')

	await answers.getByTestId('written-answer-for').click()

	await expect(page.getByTestId('written-resolution-progress')).toContainText('1 of 3', { timeout: 20_000 })
	await expect(page.getByTestId('written-resolution-tab')).toContainText('For')
})

test('the Overview button opens the answer buttons', async ({ browser }) => {
	const page = await pageAs(browser, accounts[2])
	await page.goto(`${BASE}/index.php/apps/decidiq/decisions/${ids.decision}`, { timeout: 60_000 })

	const prompt = page.getByTestId('written-answer-prompt')
	await expect(prompt).toBeVisible({ timeout: 30_000 })
	await prompt.getByTestId('written-answer-prompt-open').click()

	await expect(page.getByTestId('written-resolution-answers')).toBeVisible({ timeout: 30_000 })
	await expect(page.getByTestId('written-resolution-progress')).toContainText('1 of 3')
})
