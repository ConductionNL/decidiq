/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The position holders page lists the soonest ending term first.
 *
 * @spec openspec/specs/retire-the-unbuilt-rooster/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const FRAGMENT = path.resolve(
	__dirname,
	'../../src/manifest.d/configurable-types.json',
)

/** The index page that lists position holders. */
function positionHoldsPage() {
	const parsed = JSON.parse(fs.readFileSync(FRAGMENT, 'utf8'))
	return parsed.pages.find(
		(page) => page.id === 'PositionHolds' && page.type === 'index',
	)
}

describe('Position holders page', () => {
	it('lists position-hold objects with the soonest ending term first', () => {
		const page = positionHoldsPage()

		expect(page.config.schema).toBe('position-hold')
		expect(page.config.sortKey).toBe('endDate')
		expect(page.config.sortOrder).toBe('asc')
	})
})
