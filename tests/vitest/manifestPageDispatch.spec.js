/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the decidesk-manifest-v1 migration promised about page dispatch,
 * read from the manifest decidiq ships: an index page is rendered by the
 * library from its config alone, the live meeting stays the one bespoke
 * realtime view, and the shipped manifest passes the repo's own validator.
 *
 * @spec openspec/specs/decidesk-manifest-v1/spec.md
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { spawnSync } from 'child_process'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const readJson = (...parts) => JSON.parse(read(...parts))

const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))

const base = readJson('src', 'manifest.json')
const built = buildManifest(base, fragments)

describe('index pages are dispatched by type, not by component', () => {
	it('no index page, in the base manifest or after the fragments, names a component', () => {
		for (const manifest of [base, built]) {
			const indexPages = manifest.pages.filter((page) => page.type === 'index')
			expect(indexPages.length).toBeGreaterThan(0)
			expect(
				indexPages
					.filter((page) => 'component' in page)
					.map((page) => page.id),
			).toEqual([])
		}
	})
})

describe('the live meeting stays its own view', () => {
	it('LiveMeeting is a custom page pointing at LiveMeetingView, which the registry loads', () => {
		const live = built.pages.find((page) => page.id === 'LiveMeeting')
		expect(live?.type).toBe('custom')
		expect(live?.component).toBe('LiveMeetingView')
		expect(read('src', 'registry.js')).toMatch(
			/lazyComponent\(\s*\(\) => import\('\.\/views\/LiveMeeting\.vue'\),\s*'LiveMeetingView',\s*\)/,
		)
	})
})

describe('the shipped manifest validates', () => {
	it('node tests/validate-manifest.js exits 0', () => {
		const run = spawnSync(process.execPath, ['tests/validate-manifest.js'], {
			cwd: ROOT,
			encoding: 'utf8',
		})
		expect(run.status, `${run.stdout}\n${run.stderr}`).toBe(0)
		expect(run.stdout).toContain('PASS')
	})
})
