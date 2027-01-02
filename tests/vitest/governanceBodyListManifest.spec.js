// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * governance-body-crud: the governance bodies list is a schema-driven index
 * page with the columns the spec names, and the lens filters over `bodyType`
 * only use body types the schema declares.
 *
 * @spec openspec/specs/governance-body-crud/spec.md
 */
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => JSON.parse(readFileSync(resolve(root, file), 'utf8'))

const manifest = read('src/manifest.json')
const register = read('lib/Settings/decidesk_register.json')
const page = manifest.pages.find((p) => p.id === 'GovernanceBodies')
const schema = register.components.schemas.GovernanceBody

describe('governance body list (governance-body-crud)', () => {
	it('is the index page at /governance-bodies over the governance-body schema', () => {
		expect(page.route).toBe('/governance-bodies')
		expect(page.type).toBe('index')
		expect(page.config.schema).toBe('governance-body')
	})

	it('shows name, bodyType, domain and termEnd as its columns', () => {
		expect(page.config.columns.map((c) => c.key)).toEqual([
			'name',
			'bodyType',
			'domain',
			'termEnd',
		])
	})

	it('only filters by body types the schema declares', () => {
		const declared = schema.properties.bodyType.enum
		const filtered = page.config.quickFilters.flatMap(
			(q) => q.filter.bodyType ?? [],
		)
		expect(filtered.length).toBeGreaterThan(0)
		for (const type of filtered) {
			expect(declared).toContain(type)
		}
	})

	it('never lists one body type under two lenses', () => {
		const filtered = page.config.quickFilters.flatMap(
			(q) => q.filter.bodyType ?? [],
		)
		expect(new Set(filtered).size).toBe(filtered.length)
	})

	it('keeps name, bodyType and domain required so an incomplete body is not saved', () => {
		expect(schema.required).toEqual(
			expect.arrayContaining(['name', 'bodyType', 'domain']),
		)
	})
})
