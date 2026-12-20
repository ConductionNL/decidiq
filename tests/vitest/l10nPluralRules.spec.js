// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Plural arrays match the browser's per-language rule, so no count renders a
 * blank string (a two-form Polish array rendered nothing for n=5).
 */
import { readdirSync, readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const require = createRequire(import.meta.url)
const {
	browserKnows,
	isPluralKey,
	npluralsOf,
	pluralFormFor,
} = require('../../scripts/l10n-plural-rules.js')

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const locales = readdirSync(resolve(root, 'l10n/source'))
	.filter((f) => f.endsWith('.json') && !f.startsWith('.'))
	.map((f) => f.slice(0, -5))
function catalogue(loc) {
	return JSON.parse(readFileSync(resolve(root, `l10n/source/${loc}.json`), 'utf8'))
}

describe('l10n-plural-rules', () => {
	it('gives the three- and four-form languages their own rule', () => {
		expect(npluralsOf(pluralFormFor('pl'))).toBe(3)
		expect(npluralsOf(pluralFormFor('ru'))).toBe(3)
		expect(npluralsOf(pluralFormFor('sl'))).toBe(4)
		expect(npluralsOf(pluralFormFor('mt'))).toBe(4)
		expect(npluralsOf(pluralFormFor('tr'))).toBe(1)
		expect(npluralsOf(pluralFormFor('en_US'))).toBe(2)
		expect(browserKnows('rm')).toBe(false)
	})

	it("every committed plural array has exactly its language's number of forms", () => {
		const wrong = []
		for (const loc of locales) {
			const forms = npluralsOf(pluralFormFor(loc))
			for (const [key, value] of Object.entries(catalogue(loc).translations)) {
				if (
					isPluralKey(key)
					&& (!browserKnows(loc) || value.length !== forms)
				) {
					wrong.push(`${loc} ${key}`)
				}
			}
		}
		expect(wrong).toEqual([])
	})

	it("the browser catalogue registers the language's own rule", () => {
		const js = readFileSync(resolve(root, 'l10n/pl.js'), 'utf8')
		expect(js.trimEnd().split('\n').at(-2).trim()).toBe(
			JSON.stringify(pluralFormFor('pl')),
		)
	})
})
