// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * governance-body-crud, "Create a governance body": the form the add button
 * opens is built from the governance-body schema, which carries every field
 * the spec names, with name, bodyType and domain required and the body type
 * limited to its declared values.
 *
 * @spec openspec/specs/governance-body-crud/spec.md#requirement-create-a-governance-body
 */
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => JSON.parse(readFileSync(resolve(root, file), 'utf8'))

const register = read('lib/Settings/decidesk_register.json')
const manifest = read('src/manifest.json')
const schema = register.components.schemas.GovernanceBody
const page = manifest.pages.find((p) => p.id === 'GovernanceBodies')

describe('governance body create form (governance-body-crud)', () => {
	it('has a field for every property the create dialog names', () => {
		for (const field of [
			'name',
			'bodyType',
			'domain',
			'votingDefault',
			'quorumRule',
			'termStart',
			'termEnd',
		]) {
			expect(schema.properties, field).toHaveProperty(field)
		}
	})

	it('requires name, bodyType and domain', () => {
		expect(schema.required).toEqual(['name', 'bodyType', 'domain'])
	})

	it('lets only a declared body type through', () => {
		expect(schema.properties.bodyType.type).toBe('string')
		expect(schema.properties.bodyType.enum.length).toBeGreaterThan(0)
		expect(schema.properties.bodyType.enum).toContain('legislative')
	})

	it('keeps term dates as date-times so they come back as dates', () => {
		expect(schema.properties.termStart.format).toBe('date-time')
		expect(schema.properties.termEnd.format).toBe('date-time')
	})

	it('offers the add button on the list that opens this schema', () => {
		expect(page.config.schema).toBe('governance-body')
		expect(page.config.headerButtons.some((b) => b.action === 'add')).toBe(true)
	})
})
