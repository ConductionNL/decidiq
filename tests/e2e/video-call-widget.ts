/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reach the Video call widget on a meeting page.
 */

import type { Locator, Page } from '@playwright/test'

import { expect } from '@playwright/test'
import { BASE_URL as BASE } from './base-url.ts'

/**
 * Open a meeting and scroll its page until the Video call widget is mounted.
 *
 * The detail grid mounts a widget only once it scrolls into view, and the
 * Video call widget sits low on the page, so it is absent until then.
 *
 * @param page The page.
 * @param id The meeting id.
 * @return The widget.
 */
export async function openVideoCall(page: Page, id: string): Promise<Locator> {
	await page.goto(`${BASE}/index.php/apps/decidiq/meetings/${id}`)
	await page
		.getByRole('heading', { name: 'Planning' })
		.first()
		.hover({ timeout: 60_000 })
	const widget = page.getByTestId('meeting-video-call')
	await expect(async () => {
		await page.mouse.wheel(0, 600)
		await expect(widget).toBeAttached({ timeout: 1_000 })
	}).toPass({ timeout: 60_000 })
	await widget.scrollIntoViewIfNeeded()
	return widget
}
