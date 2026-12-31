/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shape the store migration left behind (decidesk-store-migration): one
 * object store under the id `decidiq-objects`, no calls to the retired
 * `objectStore.fetchObjects`, and `useSettingsStore` still importable from
 * `store.js` as the very binding of `modules/settings.js`. These are source
 * facts, so the spec reads the source tree.
 *
 * @spec openspec/specs/decidesk-store-migration/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const SRC = path.resolve(__dirname, '../../src')

/**
 * Every .js and .vue file under a directory.
 *
 * @param {string} dir The directory to walk.
 * @return {Array<string>} Absolute file paths.
 */
function sourceFiles(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return sourceFiles(full)
		}
		return /\.(js|vue)$/.test(entry.name) ? [full] : []
	})
}

const files = sourceFiles(SRC)
const STORE = fs.readFileSync(path.join(SRC, 'store', 'store.js'), 'utf8')

describe('the store after the migration', () => {
	it('reads a real source tree', () => {
		expect(files.length).toBeGreaterThan(100)
	})

	it('creates one object store, under the id decidiq-objects, and none under object', () => {
		const ids = files.flatMap((file) =>
			[
				...fs
					.readFileSync(file, 'utf8')
					.matchAll(
						/(?:createObjectStore|defineStore)\(\s*['"]([^'"]+)['"]/g,
					),
			].map((match) => match[1]),
		)
		expect(ids.filter((id) => id === 'decidiq-objects')).toHaveLength(1)
		expect(ids).not.toContain('object')
		expect(STORE).toMatch(
			/export const useObjectStore = createObjectStore\('decidiq-objects'/,
		)
	})

	it('has no call to objectStore.fetchObjects anywhere under src/', () => {
		const callers = files.filter((file) =>
			fs.readFileSync(file, 'utf8').includes('objectStore.fetchObjects'),
		)
		expect(callers).toEqual([])
	})

	it('re-exports the settings store from store.js as the binding of modules/settings.js', () => {
		expect(STORE).toMatch(
			/import \{ useSettingsStore \} from '\.\/modules\/settings\.js'/,
		)
		expect(STORE).toMatch(/export \{ useSettingsStore \}/)
		expect(
			fs.readFileSync(
				path.join(SRC, 'store', 'modules', 'settings.js'),
				'utf8',
			),
		).toMatch(/export const useSettingsStore\b/)
	})
})
