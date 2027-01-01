/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Mode-aware navigation labels (app-navigation REQ-NAV-006).
 *
 * The shell words a menu entry through a declarative map keyed by
 * organisatie_modus. These specs pin the map's contract: which modes exist,
 * which entry each one rewords, that a label with no row falls back to itself,
 * and that no mode rewords a generic word a form or column also uses.
 */

import { describe, expect, it } from 'vitest'
import { DEFAULT_MODE, MODE_LABELS } from '../../src/config/modeLabels.js'

// The lookup `translateForApp` in App.vue applies before t('decidiq', ...).
const resolve = (mode, label) => (MODE_LABELS[mode] || {})[label] || label

describe('mode-aware label resolution', () => {
	it('relabels the Bodies entry by mode', () => {
		expect(resolve('corp', 'Bodies')).toBe('Board')
		expect(resolve('ops', 'Bodies')).toBe('Teams')
		expect(resolve('citizen', 'Bodies')).toBe('Organisation')
	})

	it('keeps the canonical Bodies label in the governance and association modes', () => {
		expect(resolve('gov', 'Bodies')).toBe('Bodies')
		expect(resolve('assoc', 'Bodies')).toBe('Bodies')
	})

	it('falls back to the canonical label when the mode has no row for it', () => {
		for (const mode of Object.keys(MODE_LABELS)) {
			expect(resolve(mode, 'Meetings')).toBe('Meetings')
			expect(resolve(mode, 'Action items')).toBe('Action items')
		}
	})

	it('falls back to the canonical label for a mode that does not exist', () => {
		expect(resolve('not-a-mode', 'Bodies')).toBe('Bodies')
		expect(resolve(undefined, 'Decisions')).toBe('Decisions')
	})

	it('defaults to the governance mode, which rewords nothing', () => {
		expect(DEFAULT_MODE).toBe('gov')
		expect(MODE_LABELS[DEFAULT_MODE]).toEqual({})
		expect(resolve(DEFAULT_MODE, 'Decisions')).toBe('Decisions')
	})

	it('declares the five organisation modes and nothing else', () => {
		expect(Object.keys(MODE_LABELS).sort()).toEqual([
			'assoc',
			'citizen',
			'corp',
			'gov',
			'ops',
		])
	})

	it('words Decisions as Resolutions for a company only', () => {
		expect(resolve('corp', 'Decisions')).toBe('Resolutions')
		for (const mode of ['gov', 'assoc', 'ops', 'citizen']) {
			expect(resolve(mode, 'Decisions')).toBe('Decisions')
		}
	})

	it('never keys a row by the generic word Organisation', () => {
		// A form or column also says "Organisation" (an ancillary position, a
		// speaker); keying the map on it would reword that field too.
		for (const mode of Object.keys(MODE_LABELS)) {
			expect(Object.keys(MODE_LABELS[mode])).not.toContain('Organisation')
		}
	})

	it('maps every label to a non-empty string', () => {
		for (const rows of Object.values(MODE_LABELS)) {
			for (const [label, value] of Object.entries(rows)) {
				expect(label.trim()).not.toBe('')
				expect(typeof value).toBe('string')
				expect(value.trim()).not.toBe('')
			}
		}
	})
})
