/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shows a card the default dashboard layout keeps hidden, the way a reader
 * does: Arrange page, tick the card, Save. The choice is stored for the
 * signed-in user only.
 *
 * @spec openspec/changes/dashboard-matches-board/specs/dashboard/spec.md
 */

import type { Page } from '@playwright/test'

import { expect } from '@playwright/test'

/**
 * Show one hidden dashboard card through the Arrange page panel.
 *
 * @param page The page, on the dashboard.
 * @param widgetId The card's widget id in the manifest layout.
 */
export async function showDashboardCard(
	page: Page,
	widgetId: string,
): Promise<void> {
	// The library draws a button, or an item of the page's actions menu.
	const button = page.getByTestId('cn-dashboard-page-layout-panel-button')
	if ((await button.count()) > 0) {
		await button.click()
	} else {
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByTestId('cn-dashboard-page-layout-panel-item').click()
	}
	const panel = page.getByTestId('cn-dashboard-layout-panel')
	await expect(panel).toBeVisible()
	const check = panel.getByTestId(`cn-dashboard-layout-panel-check-${widgetId}`)
	if (!(await check.isChecked())) {
		await check.check()
	}
	await panel.getByTestId('cn-dashboard-layout-panel-save').click()
	await expect(panel).toBeHidden()
}
