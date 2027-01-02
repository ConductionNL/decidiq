/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The body configuration page reads the record's rights, so a member who may
 * not change it (the server refuses that with 403) is not offered Edit or the
 * inline editors.
 *
 * @spec openspec/specs/generic-body-configuration/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

describe('body configuration detail page', () => {
	const fragment = JSON.parse(
		fs.readFileSync(path.join(ROOT, 'src', 'manifest.d', 'vve-alv-pack.json'), 'utf8'),
	)
	const page = fragment.pages.find((p) => p.id === 'BodyConfigurationDetail')

	it('is declared on the body governance configuration schema', () => {
		expect(page).toBeDefined()
		expect(page.config.schema).toBe('body-governance-configuration')
	})

	it('reads the record rights so Edit is off while the member may not update it', () => {
		expect(page.config.permissions).toBe(true)
	})
})
