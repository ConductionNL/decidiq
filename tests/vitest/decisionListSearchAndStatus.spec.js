// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * decision-management, "Filter decisions by status" and "Search decisions by
 * title": the decision list is searchable, shows a title column to match
 * against and a lifecycle column to filter on, and the lifecycle values
 * offered are the ones the decision lifecycle declares, `voting` included.
 *
 * @spec openspec/specs/decision-management/spec.md
 */
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => JSON.parse(readFileSync(resolve(root, file), 'utf8'))

const page = read('src/manifest.json').pages.find((p) => p.id === 'Decisions')
const decision = read('lib/Settings/decidesk_register.json').components.schemas
	.Decision
const column = (key) => page.config.columns.find((c) => c.key === key)

describe('decision list search and status filter', () => {
	it('is the index page at /decisions over the decision schema', () => {
		expect(page.route).toBe('/decisions')
		expect(page.type).toBe('index')
		expect(page.config.schema).toBe('decision')
	})

	it('is searchable and shows the title the search matches against', () => {
		expect(page.config.searchPlaceholder.length).toBeGreaterThan(0)
		expect(column('title')).toMatchObject({ widget: 'link' })
		expect(decision.properties.title.type).toBe('string')
	})

	it('shows the lifecycle as a visible badge column to filter on', () => {
		expect(column('lifecycle')).toMatchObject({ widget: 'badge' })
		expect(column('lifecycle').hidden).not.toBe(true)
	})

	it('offers the voting status among the lifecycle values', () => {
		expect(decision.properties.lifecycle.enum).toContain('voting')
	})

	it('offers exactly the states the decision lifecycle declares', () => {
		expect(decision.properties.lifecycle.enum).toEqual(
			decision['x-openregister-lifecycle'].states,
		)
	})
})
