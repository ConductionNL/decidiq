/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The setup wizard's manifest side (first-time-setup): which steps the
 * wizard walks through, in which order, that none is required, and the app
 * setting that records the finished version. The wizard itself is drawn by
 * the shared library; this pins what decidiq hands it.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'),
)
const setup = manifest.setup

describe('the setup wizard the manifest declares', () => {
	it('walks welcome, example set and a closing step, in that order', () => {
		expect(setup.steps.map((step) => step.id)).toEqual([
			'welcome',
			'example-set',
			'done',
		])
	})

	it('opens on an information step, so step 1 asks for nothing', () => {
		expect(setup.steps[0].type).toBe('info')
		expect(setup.steps[0].configKey).toBeUndefined()
		expect(setup.steps[0].loadAction).toBeUndefined()
	})

	it('requires no step, so the administrator can reach the end without filling in anything', () => {
		for (const step of setup.steps) {
			expect(step.required === true, `${step.id} is required`).toBe(false)
		}
		expect(setup.steps[1].required).toBe(false)
	})

	it('records the finished version in setup_completed_version', () => {
		expect(setup.completionConfigKey).toBe('setup_completed_version')
		expect(Number.isInteger(setup.version)).toBe(true)
		expect(setup.version).toBeGreaterThan(0)
	})
})
