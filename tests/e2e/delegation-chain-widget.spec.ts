/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The ondermandaat chain widget on a delegation's detail page
 * (delegatie-mandaatregister, REQ-DMR chain widget).
 *
 * Seeds a mandate A with two sub-mandates B and D, a third-level C under B,
 * and a standalone mandate E, all effective, then opens their detail pages:
 * C's breadcrumb reads A → B → C, A lists B and D as buttons that open their
 * own pages, and E shows only itself (depth 0, no breadcrumb, no children,
 * the standalone note). Every object is removed afterwards.
 *
 * @e2e openspec/specs/delegatie-mandaatregister/spec.md#third-level-ondermandaat-shows-its-full-ancestor-breadcrumb
 * @e2e openspec/specs/delegatie-mandaatregister/spec.md#a-toedeling-with-sub-mandates-lists-them
 * @e2e openspec/specs/delegatie-mandaatregister/spec.md#a-root-toedeling-with-no-parent-and-no-children-renders-a-minimal-chain
 */
import type { Page } from '@playwright/test'
import type { Actor } from './support/api-actors.ts'

import { expect, test } from '@playwright/test'
import {
	adminActor,
	BASE,
	createObject,
	describe,
	disposeActors,
	newRunId,
	ObjectLedger,
	readObject,
	replaceObject,
	uuidOf,
} from './support/api-actors.ts'

const SCHEMA = 'authority-delegation'
const APP = `${BASE}/index.php/apps/decidiq`

test.describe.configure({ mode: 'serial', timeout: 120_000 })

const tag = `e2e-chain-${newRunId()}`
const ledger = new ObjectLedger([SCHEMA, 'decision', 'governance-body'])
const ids: Record<string, string> = {}
let admin: Actor

/**
 * Create a delegation in draft and move it to effective.
 *
 * @param key Its key in `ids`.
 * @param subject Its subject (prefixed with the run tag).
 * @param parent The key of its parent, if any.
 */
async function effective(
	key: string,
	subject: string,
	parent?: string,
): Promise<void> {
	const created = await createObject(admin, ledger, SCHEMA, {
		type: 'mandate',
		delegatingBody: ids.council,
		decision: ids.decision,
		subject: `${tag} ${subject}`,
		delegateRole: 'town clerk',
		subMandatePermitted: true,
		validFrom: new Date(Date.now() - 30 * 86_400_000).toISOString().slice(0, 10),
		status: 'draft',
		...(parent ? { parentAllocation: ids[parent] } : {}),
	})
	ids[key] = uuidOf(created)
	const read = await readObject(admin, SCHEMA, ids[key])
	const { '@self': _self, ...data } = await read.json()
	const resp = await replaceObject(admin, SCHEMA, ids[key], {
		...data,
		status: 'effective',
	})
	expect(resp.status(), await describe(resp)).toBeLessThan(300)
}

/**
 * Open a delegation's detail page and scroll until the chain widget, which
 * mounts when it comes into view, has rendered its depth line.
 *
 * @param page The page.
 * @param id The delegation.
 */
async function openChain(page: Page, id: string): Promise<void> {
	await page.goto(`${APP}/authority-delegations/${id}`)
	await scrollToChain(page)
}

/**
 * Scroll the open detail page until the chain widget has rendered.
 *
 * @param page The page.
 */
async function scrollToChain(page: Page): Promise<void> {
	await expect(
		page.getByRole('heading', { name: 'Delegation / mandate' }).first(),
	).toBeVisible({ timeout: 30_000 })
	const depth = page.getByTestId('delegation-chain-depth')
	for (let i = 0; i < 30 && (await depth.count()) === 0; i++) {
		await page.mouse.move(700, 400)
		await page.mouse.wheel(0, 600)
		await page.waitForTimeout(500)
	}
	await depth.scrollIntoViewIfNeeded()
}

test.beforeAll(async ({ playwright }) => {
	admin = await adminActor(playwright)
	ids.council = uuidOf(
		await createObject(admin, ledger, 'governance-body', {
			name: `${tag} council`,
			bodyType: 'legislative',
			domain: 'municipality',
		}),
	)
	ids.decision = uuidOf(
		await createObject(admin, ledger, 'decision', {
			title: `${tag} mandate decision`,
			text: 'The board grants the mandates recorded in the register.',
			decisionType: 'motion',
		}),
	)
	await effective('a', 'A subsidies')
	await effective('b', 'B small subsidies', 'a')
	await effective('d', 'D sports subsidies', 'a')
	await effective('c', 'C micro subsidies', 'b')
	await effective('e', 'E standalone permits')
})

test.afterAll(async () => {
	await ledger.cleanup(admin)
	await disposeActors(admin)
})

// @e2e delegatie-mandaatregister::third-level-ondermandaat-shows-its-full-ancestor-breadcrumb
test('a third-level sub-mandate shows the breadcrumb A, B, C in that order', async ({
	page,
}) => {
	await openChain(page, ids.c)
	await expect(page.getByTestId('delegation-chain-depth')).toHaveText(/\b2\b/, {
		timeout: 30_000,
	})
	const breadcrumb = page.getByTestId('delegation-chain-breadcrumb')
	const ancestors = breadcrumb.getByTestId('delegation-chain-ancestor')
	await expect(ancestors).toHaveCount(2)
	await expect(ancestors.nth(0)).toHaveText(`${tag} A subsidies`)
	await expect(ancestors.nth(1)).toHaveText(`${tag} B small subsidies`)
	await expect(breadcrumb.locator('[aria-current="page"]')).toHaveText(
		`${tag} C micro subsidies`,
	)
	// The order on screen is A → B → C.
	const text = (await breadcrumb.innerText()).replace(/\s+/g, ' ')
	expect(text.indexOf('A subsidies')).toBeLessThan(
		text.indexOf('B small subsidies'),
	)
	expect(text.indexOf('B small subsidies')).toBeLessThan(
		text.indexOf('C micro subsidies'),
	)
})

// @e2e delegatie-mandaatregister::a-toedeling-with-sub-mandates-lists-them
test('a mandate with two sub-mandates lists both, and each opens its own page', async ({
	page,
}) => {
	await openChain(page, ids.a)
	const children = page.getByTestId('delegation-chain-children')
	await expect(children).toBeVisible({ timeout: 30_000 })
	const child = children.getByTestId('delegation-chain-child')
	await expect(child).toHaveCount(2)
	await expect(children).toContainText(`${tag} B small subsidies`)
	await expect(children).toContainText(`${tag} D sports subsidies`)
	// C is B's child, not A's.
	await expect(children).not.toContainText(`${tag} C micro subsidies`)
	await child.filter({ hasText: 'D sports subsidies' }).click()
	await expect(page).toHaveURL(new RegExp(`/authority-delegations/${ids.d}`), {
		timeout: 30_000,
	})
	await scrollToChain(page)
	await expect(page.getByTestId('delegation-chain-depth')).toHaveText(/\b1\b/, {
		timeout: 30_000,
	})
})

// @e2e delegatie-mandaatregister::a-root-toedeling-with-no-parent-and-no-children-renders-a-minimal-chain
test('a mandate with no parent and no sub-mandates shows only itself', async ({
	page,
}) => {
	await openChain(page, ids.e)
	await expect(page.getByTestId('delegation-chain-depth')).toHaveText(/\b0\b/, {
		timeout: 30_000,
	})
	await expect(page.getByTestId('delegation-chain-standalone')).toBeVisible()
	await expect(page.getByTestId('delegation-chain-breadcrumb')).toHaveCount(0)
	await expect(page.getByTestId('delegation-chain-children')).toHaveCount(0)
	await expect(page.getByTestId('delegation-chain-error')).toHaveCount(0)
})
