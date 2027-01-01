/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One settings surface for every decision template, and none for a schema the
 * register has retired: the shipped pages read the unified `decision-template`
 * schema, and no page or menu entry of the base manifest or a fragment names
 * a schema a register file declares `x-openregister.active: false`.
 *
 * @spec openspec/specs/retire-vve-template-surfaces/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

/** @param {string} dir A directory under the repository root. @return {string[]} Its JSON files, sorted. */
function jsonIn(dir) {
	const full = path.join(ROOT, dir)
	return fs
		.readdirSync(full)
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => path.join(full, name))
}

const read = (file) => JSON.parse(fs.readFileSync(file, 'utf8'))

/** The base manifest and every fragment, as main.js merges them. */
const manifests = [
	path.join(ROOT, 'src', 'manifest.json'),
	...jsonIn('src/manifest.d'),
].map(read)
const pages = manifests.flatMap((one) => one.pages ?? [])
const menu = manifests.flatMap((one) => one.menu ?? [])

/** PascalCase schema key to its kebab-case slug. */
function slugOf(key) {
	return key
		.replace(/([a-z0-9])([A-Z])/g, '$1-$2')
		.replace(/([A-Z])([A-Z][a-z])/g, '$1-$2')
		.toLowerCase()
}

/** The slugs of every schema a register file declares inactive. */
const retired = new Set(
	[...jsonIn('lib/Settings'), ...jsonIn('lib/Settings/register.d')]
		.flatMap((file) => Object.entries(read(file).components?.schemas ?? {}))
		.filter(([, schema]) => schema?.['x-openregister']?.active === false)
		.map(([key]) => slugOf(key)),
)

describe('Decision templates are reachable', () => {
	const index = pages.find((one) => one.id === 'DecisionTemplates')
	const detail = pages.find((one) => one.id === 'DecisionTemplateDetail')

	it('lists every template of every context, with the context and the built-in flag shown', () => {
		expect(index.type).toBe('index')
		expect(index.config.schema).toBe('decision-template')
		expect(index.config.filter).toBeUndefined()
		expect(index.config.columns.map((column) => column.key)).toEqual(
			expect.arrayContaining(['context', 'builtIn']),
		)
	})

	it('opens one template on a detail page over the same schema', () => {
		expect(index.config.actions.find((action) => action.primary).route).toBe(
			'DecisionTemplateDetail',
		)
		expect(detail.route).toBe('/decision-templates/:id')
		expect(detail.config.schema).toBe('decision-template')
		expect(
			detail.config.widgets.find((one) => one.type === 'data'),
		).toBeDefined()
	})

	it('offers the index from the settings menu', () => {
		expect(menu.find((one) => one.id === 'DecisionTemplates').route).toBe(
			'DecisionTemplates',
		)
	})
})

describe('A superseded schema keeps no settings surface', () => {
	it('knows the two superseded template schemas as retired', () => {
		expect(retired.has('vve-decision-template')).toBe(true)
		expect(retired.has('modelreglement-preset')).toBe(true)
	})

	it('ships no page over a retired schema', () => {
		const offending = pages
			.filter((one) => retired.has(one.config?.schema))
			.map((one) => `${one.id}:${one.config.schema}`)

		expect(offending).toEqual([])
	})

	it('ships no menu entry that opens a page over a retired schema', () => {
		const routes = new Map(pages.map((one) => [one.id, one.config?.schema]))
		const offending = menu
			.filter((one) => retired.has(routes.get(one.route)))
			.map((one) => one.id)

		expect(offending).toEqual([])
	})
})
