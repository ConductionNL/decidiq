// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The member turnover summary gives each count its own word form: '1
 * onboarding created.' instead of '1 onboardings and 1 offboardings
 * created'.
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-009-raadswisseling-batch-orchestration-from-a-completed-member-import
 */
import { readdirSync, readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { turnoverSummary } from '../../src/utils/rosterTurnover.js'

const require = createRequire(import.meta.url)
const {
	browserKnows,
	pluralFormFor,
	pluralKey,
} = require('../../scripts/l10n-plural-rules.js')

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (path) => readFileSync(resolve(root, path), 'utf8')
const locales = readdirSync(resolve(root, 'l10n/source'))
	.filter((f) => f.endsWith('.json') && !f.startsWith('.'))
	.map((f) => f.slice(0, -5))
const catalogue = (loc) => JSON.parse(read(`l10n/source/${loc}.json`)).translations

/**
 * What n() renders for a count in a locale, before placeholders are filled.
 *
 * @param {string} loc - locale code
 * @param {string} singular - English singular source
 * @param {string} plural - English plural source
 * @param {number} count - the count
 * @return {string} the chosen form
 */
function render(loc, singular, plural, count) {
	const cat = catalogue(loc)
	if (!browserKnows(loc)) {
		return cat[count === 1 ? singular : plural]
	}
	const expr = pluralFormFor(loc).match(/plural=(.*);/)[1]
	const index = Number(new Function('n', `return (${expr})`)(count))
	return cat[pluralKey(singular, plural)][index]
}

const PAIRS = [
	['{count} onboarding created.', '{count} onboardings created.'],
	['{count} offboarding created.', '{count} offboardings created.'],
	[
		'{count} suggestion no longer applied.',
		'{count} suggestions no longer applied.',
	],
]

describe('count nouns: the member turnover summary', () => {
	it('reads one in the singular and more in the plural', () => {
		expect(
			turnoverSummary({ onboardings: 1, offboardings: 1, rejected: 1 }),
		).toBe(
			'1 onboarding created. 1 offboarding created. 1 suggestion no longer applied.',
		)
		expect(
			turnoverSummary({ onboardings: 2, offboardings: 1, rejected: 0 }),
		).toBe(
			'2 onboardings created. 1 offboarding created. 0 suggestions no longer applied.',
		)
	})

	it('the dialog no longer builds the three-count sentence itself', () => {
		const dialog = read('src/dialogs/MemberTurnoverDialog.vue')
		expect(dialog).toContain('turnoverSummary({')
		expect(dialog).not.toContain('{onboardings} onboardings and')
	})

	it('every locale renders a form with the count for each count', () => {
		const missing = []
		for (const loc of locales) {
			for (const [singular, plural] of PAIRS) {
				for (const count of [0, 1, 2, 5, 11, 21]) {
					const form = render(loc, singular, plural, count)
					if (!form || !form.includes('{count}')) {
						missing.push(`${loc} ${singular} n=${count}`)
					}
				}
			}
		}
		expect(missing).toEqual([])
	})

	it('picks the right Dutch and German forms', () => {
		expect(render('nl', ...PAIRS[0], 1)).toBe(
			'{count} instroomtraject aangemaakt.',
		)
		expect(render('nl', ...PAIRS[1], 3)).toBe(
			'{count} uitstroomtrajecten aangemaakt.',
		)
		expect(render('de', ...PAIRS[2], 1)).toBe(
			'{count} Vorschlag nicht mehr angewendet.',
		)
		expect(render('rm', ...PAIRS[0], 2)).toBe('{count} integraziuns creadas.')
	})
})
