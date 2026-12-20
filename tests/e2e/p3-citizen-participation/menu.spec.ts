/*!
 * SPDX-FileCopyrightText: 2026 Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * p3-citizen-participation: engagement has ONE entry in the app navigation.
 *
 * The Consultations hub replaced the separate "Participation" and
 * "Participatory budgets" leaves. Their pages stay routable for deep links,
 * but no menu entry may lead to them any more. The Moderation queue keeps an
 * entry of its own; the canonical menu layout (src/menu-layout.json,
 * ia-six-clusters) parks it in the settings foldout and nests the hub under
 * Decisions, so the test reads the whole navigation, not only the top row.
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from '../base-url.ts'

// @e2e p3-citizen-participation::one-engagement-entry-in-the-menu
test('the navigation has one Public consultations entry, no Participation or Participatory budgets leaves, and its own Moderation queue', async ({
	page,
}) => {
	await page.goto(`${BASE}/index.php/apps/decidiq/consultations`, {
		timeout: 30_000,
	})
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 30_000 })

	// The hub: exactly one entry, and it opens the hub's index.
	const hub = nav.locator('[data-testid="cn-nav-entry-Consultations"]')
	await expect(hub).toHaveCount(1, { timeout: 15_000 })
	await expect(hub.locator('a').first()).toHaveAttribute(
		'href',
		/\/apps\/decidiq\/consultations$/,
	)

	// The retired leaves: no entry by id, and no entry that links to their pages.
	for (const id of ['Participation', 'BudgetRounds', 'ParticipatoryBudgets']) {
		await expect(nav.locator(`[data-testid="cn-nav-entry-${id}"]`)).toHaveCount(
			0,
		)
	}
	await expect(nav.locator('a[href$="/apps/decidiq/participation"]')).toHaveCount(
		0,
	)
	await expect(nav.locator('a[href$="/apps/decidiq/budget-rounds"]')).toHaveCount(
		0,
	)
	await expect(
		nav.getByRole('link', { name: /^(Participation|Participatory budgets)$/ }),
	).toHaveCount(0)

	// The Moderation queue stays its own entry and opens the queue. It sits in
	// the settings foldout, whose entries render once the foldout is open.
	const foldout = nav.locator('[data-testid="cn-nav-settings"]')
	await foldout.getByRole('button').first().click()
	const queue = nav.locator('[data-testid="cn-nav-entry-ModerationQueue"]')
	await expect(queue).toHaveCount(1)
	await expect(queue.locator('a').first()).toHaveAttribute(
		'href',
		/\/apps\/decidiq\/moderation-queue$/,
	)
})
