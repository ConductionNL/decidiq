/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scenario "Two years of fees" (governance-bodies REQ-DRM-003): the position
 * hold page lists that hold's remuneration records, newest year first.
 *
 * @spec openspec/specs/governance-bodies/spec.md
 */

import { describe, expect, it } from 'vitest'
import fragment from '../../src/manifest.d/configurable-types.json'
import { layoutOf, widgetsOf } from './helpers/pageWidgets.js'

/**
 * The remuneration list of the position hold detail page.
 *
 * @return {{page: object, widget: object}} The page and its widget.
 */
function holdRemuneration() {
	for (const page of fragment.pages) {
		const widget = (widgetsOf(page) ?? []).find(
			(w) => w.id === 'hold-remuneration',
		)
		if (widget) return { page, widget }
	}
	return { page: null, widget: null }
}

describe('governance-bodies: two years of fees', () => {
	it("lists the hold's own remuneration records, newest year first", () => {
		const { page, widget } = holdRemuneration()

		expect(page.type).toBe('detail')
		expect(page.config.schema).toBe('position-hold')
		expect(widget.type).toBe('object-list')
		expect(widget.content.schema).toBe('mandate-remuneration')
		expect(widget.content.filter).toEqual({ positionHold: '@objectId' })
		expect(widget.content.sort).toEqual({ field: 'year', dir: 'desc' })
		expect(widget.content.columns[0].key).toBe('year')
		expect(layoutOf(page).map((cell) => cell.widgetId)).toContain(
			'hold-remuneration',
		)
	})
})
