// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The state machine summary and the accessibility sample pick their word form
 * by count: one state, one transition and one page read in the singular in
 * every locale, instead of '1 states, 1 transitions' and '1 pages'.
 *
 * @spec openspec/specs/process-configuration/spec.md
 */
import { readdirSync, readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const require = createRequire(import.meta.url)
const {
	browserKnows,
	pluralFormFor,
	pluralKey,
} = require('../../scripts/l10n-plural-rules.js')

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (path) => readFileSync(resolve(root, path), 'utf8')
/**
 * A source file with its layout folded away: runs of whitespace become one
 * space, and a call's opening and closing brackets lose the line breaks and
 * trailing comma a formatter puts around wrapped arguments. What a test reads
 * is then the call, however the file is wrapped.
 *
 * @param {string} path - The file, relative to the app root
 * @return {string}
 */
function code(path) {
	return read(path)
		.replace(/\s+/g, ' ')
		.replace(/\(\s+/g, '(')
		.replace(/,?\s+\)/g, ')')
}
const locales = readdirSync(resolve(root, 'l10n/source'))
	.filter((f) => f.endsWith('.json') && !f.startsWith('.'))
	.map((f) => f.slice(0, -5))
const catalogue = (loc) => JSON.parse(read(`l10n/source/${loc}.json`)).translations

/**
 * The form index the browser picks for a count, from the locale's own rule.
 *
 * @param {string} loc - locale code
 * @param {number} count - the count
 * @return {number} form index
 */
function formIndex(loc, count) {
	const expr = pluralFormFor(loc).match(/plural=(.*);/)[1]
	return Number(new Function('n', `return (${expr})`)(count))
}

/**
 * What n() renders for a count: the plural entry when the browser knows the
 * language, else the bare singular/plural fallback.
 *
 * @param {string} loc - locale code
 * @param {string} singular - English singular source
 * @param {string} plural - English plural source
 * @param {number} count - the count
 * @return {string} the template before placeholders are filled
 */
function render(loc, singular, plural, count) {
	const cat = catalogue(loc)
	if (browserKnows(loc)) {
		return cat[pluralKey(singular, plural)][formIndex(loc, count)]
	}
	return cat[count === 1 ? singular : plural]
}

const PAIRS = [
	['{count} state', '{count} states'],
	['{count} transition', '{count} transitions'],
	['{count} page, {date}', '{count} pages, {date}'],
]

describe('count nouns: states, transitions and sample pages', () => {
	it('the summary and the sample go through n() with both forms', () => {
		const editor = code('src/components/processTemplates/StateMachineEditor.vue')
		expect(editor).toContain("this.t('decidiq', '{states}, {transitions}'")
		expect(editor).toContain(
			"this.n('decidiq', '{count} state', '{count} states', this.stateNames.length",
		)
		expect(editor).toContain(
			"this.n('decidiq', '{count} transition', '{count} transitions', transitions.length",
		)
		expect(editor).not.toContain('{states} states, {transitions} transitions')

		const settings = code('src/views/settings/AccessibilitySettings.vue')
		expect(settings).toContain(
			"n('decidiq', '{count} page, {date}', '{count} pages, {date}', view.sampleSize",
		)
	})

	it('every locale has an entry for each pair and for the joining template', () => {
		const missing = []
		for (const loc of locales) {
			const cat = catalogue(loc)
			if (!cat['{states}, {transitions}']) missing.push(`${loc} join`)
			for (const [singular, plural] of PAIRS) {
				for (const count of [0, 1, 2, 5, 11, 21]) {
					const form = render(loc, singular, plural, count)
					if (!form || !form.includes('{count}'))
						missing.push(`${loc} ${singular} n=${count}`)
				}
			}
		}
		expect(missing).toEqual([])
	})

	it('reads one in the singular and more in the plural', () => {
		expect(render('en', ...PAIRS[0], 1)).toBe('{count} state')
		expect(render('en', ...PAIRS[0], 3)).toBe('{count} states')
		expect(render('en', ...PAIRS[1], 1)).toBe('{count} transition')
		expect(render('en', ...PAIRS[2], 1)).toBe('{count} page, {date}')
		expect(render('en', ...PAIRS[2], 0)).toBe('{count} pages, {date}')
		expect(render('nl', ...PAIRS[2], 1)).toBe('{count} pagina, {date}')
		expect(render('nl', ...PAIRS[2], 4)).toBe('{count} pagina’s, {date}')
		expect(render('de', ...PAIRS[1], 1)).toBe('{count} Übergang')
		expect(render('pl', ...PAIRS[0], 1)).toBe('{count} stan')
		expect(render('pl', ...PAIRS[0], 3)).toBe('{count} stany')
		expect(render('pl', ...PAIRS[0], 5)).toBe('{count} stanów')
		expect(render('rm', ...PAIRS[1], 1)).toBe('{count} transiziun')
		expect(render('rm', ...PAIRS[1], 2)).toBe('{count} transiziuns')
	})
})
