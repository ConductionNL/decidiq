/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * No two index pages carry the same title, so two surfaces under one menu group
 * (public engagement and governance consultation under Decisions) read apart.
 *
 * @spec openspec/specs/every-index-route-resolves/spec.md#scenario-two-consultation-surfaces-under-one-group
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

/** The base manifest first, then its fragments in filename order. */
function manifestFiles() {
	const dir = path.join(ROOT, 'src', 'manifest.d')
	const fragments = fs
		.readdirSync(dir)
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => path.join(dir, name))
	return [path.join(ROOT, 'src', 'manifest.json'), ...fragments]
}

/** The index pages by id, a later declaration replacing an earlier one as the merge does. */
function indexPages() {
	const pages = new Map()
	for (const file of manifestFiles()) {
		for (const page of JSON.parse(fs.readFileSync(file, 'utf8')).pages ?? []) {
			if (page?.id) pages.set(page.id, page)
		}
	}
	return [...pages.values()].filter((page) => page.type === 'index')
}

describe('index page titles', () => {
	it('is not vacuous: the app declares index pages to check', () => {
		expect(indexPages().length).toBeGreaterThan(5)
	})

	it('no two index pages carry the same title', () => {
		const byTitle = new Map()
		for (const page of indexPages()) {
			byTitle.set(page.title, [...(byTitle.get(page.title) ?? []), page.id])
		}
		const clashes = [...byTitle.entries()]
			.filter(([, ids]) => ids.length > 1)
			.map(([title, ids]) => `"${title}": ${ids.join(', ')}`)
		expect(
			clashes,
			`Index pages sharing a title:\n  ${clashes.join('\n  ')}`,
		).toEqual([])
	})
})
