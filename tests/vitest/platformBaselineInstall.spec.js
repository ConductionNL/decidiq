/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-PLB-004: decidiq installs on a self-hosted Nextcloud within the
 * versions `appinfo/info.xml` declares, with OpenRegister as its only
 * required app. The manifest names that one dependency, and info.xml gives
 * the Nextcloud and PHP floors the app store checks before it enables the app.
 *
 * @spec openspec/specs/platform-baseline/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const info = fs.readFileSync(path.join(ROOT, 'appinfo', 'info.xml'), 'utf8')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)

/** @param {string} tag The element name. @return {string[]} The min-version and max-version of its first element. */
function versions(tag) {
	const element = info.match(new RegExp(`<${tag}\\s[^>]*>`))[0]
	return [
		element.match(/min-version="([^"]+)"/)?.[1],
		element.match(/max-version="([^"]+)"/)?.[1],
	]
}

describe('REQ-PLB-004: decidiq runs on any self-hosted Nextcloud with OpenRegister', () => {
	it('requires OpenRegister and no other app', () => {
		expect(manifest.dependencies).toEqual(['openregister'])
	})

	it('declares the Nextcloud versions it installs on', () => {
		const [min, max] = versions('nextcloud')

		expect(Number(min)).toBeGreaterThanOrEqual(32)
		expect(Number(max)).toBeGreaterThanOrEqual(Number(min))
	})

	it('declares the PHP floor the app store checks', () => {
		const [min] = versions('php')

		expect(Number(min)).toBeGreaterThanOrEqual(8.4)
	})

	it('is an app of its own id, licensed EUPL-1.2', () => {
		expect(info).toMatch(/<id>decidiq<\/id>/)
		expect(info).toMatch(/<licence>EUPL-1\.2<\/licence>/)
	})
})
