/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Motions left the top navigation and became a filtered view of Decisions
 * (REQ-RMN-001, REQ-RMN-003). These read the shipped manifest and register
 * files, which is where the change lives: no menu entry, one page, and no
 * Motion schema beside Decision.
 *
 * @spec openspec/specs/app-navigation/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const manifest = readJson('src', 'manifest.json')

/**
 * Every entry of a menu, children included.
 *
 * @param {Array<object>} menu A manifest menu.
 * @return {Array<object>} The flat list.
 */
function flat(menu) {
	return (menu || []).flatMap((entry) => [entry, ...flat(entry.children)])
}

/**
 * Every schema name the register files declare.
 *
 * @return {Array<string>} The schema keys, base file and register.d together.
 */
function schemaNames() {
	const dir = path.join(ROOT, 'lib', 'Settings', 'register.d')
	const files = [
		path.join('lib', 'Settings', 'decidesk_register.json'),
		...fs
			.readdirSync(dir)
			.filter((name) => name.endsWith('.json'))
			.map((name) => path.join('lib', 'Settings', 'register.d', name)),
	]
	return files.flatMap((file) =>
		Object.keys(readJson(file).components?.schemas ?? {}),
	)
}

describe('Motions as a filtered view of Decisions', () => {
	it('has no Motions entry in the manifest menu, at any depth', () => {
		const motions = flat(manifest.menu).filter(
			(entry) => entry.id === 'Motions' || entry.route === 'Motions',
		)
		expect(flat(manifest.menu).length).toBeGreaterThan(0)
		expect(motions).toEqual([])
	})

	it('links the Decisions filter to the one existing Motions page', () => {
		const motionsPages = manifest.pages.filter(
			(page) => page.route === '/motions',
		)
		expect(motionsPages.map((page) => page.id)).toEqual(['Motions'])

		const decisions = manifest.pages.find((page) => page.id === 'Decisions')
		const chip = decisions.config.quickFilters.find(
			(filter) => filter.filter?.decisionType === 'motion',
		)
		expect(chip).toBeDefined()
		expect(chip.page).toBe('Motions')
		expect(chip.route).toBe('Motions')
	})

	it('keeps Motions a Decision: no Motion schema, and the page filters the stored decisionType', () => {
		const names = schemaNames()
		expect(names).toContain('Decision')
		expect(names.filter((name) => name.toLowerCase() === 'motion')).toEqual([])

		const page = manifest.pages.find((p) => p.id === 'Motions')
		expect(JSON.stringify(page.config)).toContain('"decisionType":"motion"')
	})
})
