/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The report dashboard widgets decidiq puts in the shared registry.
 *
 * @spec openspec/specs/document-accessibility-check/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

const registerDashboardWidget = vi.fn()
vi.mock('@conduction/nextcloud-vue', () => ({ registerDashboardWidget }))

import { registerReportWidgets } from '../../src/components/widgets/registerReportWidgets.js'

describe('registerReportWidgets', () => {
	it('registers the accessibility report export on the app dashboard only', async () => {
		await registerReportWidgets()

		expect(registerDashboardWidget).toHaveBeenCalledTimes(1)
		const [type, definition] = registerDashboardWidget.mock.calls[0]
		expect(type).toBe('accessibility-report-export')
		expect(definition.surfaces).toEqual(['app-dashboard'])
		expect(definition.displayName).toBe('Accessibility report export')
		expect(definition.form).toBeNull()
		expect(definition.renderer).toBeDefined()
	})
})
