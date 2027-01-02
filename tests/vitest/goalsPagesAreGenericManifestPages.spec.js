/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Goals index and detail pages are declared in the manifest and use no custom Vue component.
 *
 * @spec openspec/specs/organisation-goals/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const FRAGMENT = path.resolve(
	__dirname,
	'../../src/manifest.d/organisation-goals.json',
)

function page(id) {
	return JSON.parse(fs.readFileSync(FRAGMENT, 'utf8')).pages.find(
		(candidate) => candidate.id === id,
	)
}

describe('Goals pages', () => {
	it('declares an index page at /goals rendered by the generic index type', () => {
		const goals = page('Goals')

		expect(goals.route).toBe('/goals')
		expect(goals.type).toBe('index')
		expect(goals.component).toBeUndefined()
	})

	it('declares a detail page at /goals/:id rendered by the generic detail type', () => {
		const detail = page('GoalDetail')

		expect(detail.route).toBe('/goals/:id')
		expect(detail.type).toBe('detail')
		expect(detail.component).toBeUndefined()
	})
})
