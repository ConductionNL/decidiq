/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A faction or committee workspace is a Nextcloud Collective, bound to the
 * governance body through the integration registry. The app declares that
 * binding in a register fragment and keeps no workspace schema of its own.
 *
 * @spec openspec/specs/faction-workspace-via-collectives-leaf/spec.md
 */

import { readdirSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => readFileSync(resolve(root, file), 'utf8')

describe('the collectives leaf is declared, not built into the app', () => {
	const fragment = JSON.parse(
		read(
			'lib/Settings/register.d/41-migrate-workspaces-to-collectives-leaf.json',
		),
	)
	const [leaf] = fragment['x-openregister'].consumes.integrations

	it('binds the collectives leaf to governance bodies through the registry', () => {
		expect(leaf.leaf).toBe('collectives')
		expect(leaf.via).toBe('openregister-integration-registry')
		expect(leaf.boundSchemas).toEqual(['governance-body'])
	})

	it('says the tab is hidden without Collectives and bodies stay usable', () => {
		expect(leaf.gracefulDegradation).toMatch(/hides the collectives tab/)
		expect(leaf.gracefulDegradation).toMatch(/fully usable without a workspace/)
	})
})

describe('the app keeps no workspace schema of its own', () => {
	it('names no CollaborationWorkspace schema in the register or its fragments', () => {
		const dir = resolve(root, 'lib/Settings/register.d')
		const files = readdirSync(dir).filter((name) => name.endsWith('.json'))
		const sources = [
			read('lib/Settings/decidesk_register.json'),
			...files.map((name) => read(`lib/Settings/register.d/${name}`)),
		]

		expect(files.length).toBeGreaterThan(10)
		for (const source of sources) {
			expect(source).not.toMatch(/"slug"\s*:\s*"(collaboration-)?workspace"/i)
			expect(source).not.toMatch(/"CollaborationWorkspace"\s*:/)
		}
	})

	it('has no workspace service or controller left', () => {
		const services = readdirSync(resolve(root, 'lib/Service'))
		const controllers = readdirSync(resolve(root, 'lib/Controller'))

		expect(services.filter((name) => /^Workspace/.test(name))).toEqual([])
		expect(controllers.filter((name) => /^Workspace/.test(name))).toEqual([])
	})
})
