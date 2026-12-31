// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The meeting cost line, a body's seats and the member turnover button pick
 * their word form by count: '1 attendee', '1 seat filled', '0 of 1 seat
 * filled' and 'Create 1 onboarding or offboarding' instead of the plural.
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
// Each locale file is read and parsed once: render() asks for it per pair and
// per count, and re-parsing every catalogue each time ran this spec into the
// 5 s test timeout on the CI runner.
const catalogues = new Map()
function catalogue(loc) {
	if (!catalogues.has(loc)) {
		catalogues.set(loc, JSON.parse(read(`l10n/source/${loc}.json`)).translations)
	}
	return catalogues.get(loc)
}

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
	['{count} attendee × {rate}/h', '{count} attendees × {rate}/h'],
	['{filled} seat filled', '{filled} seats filled'],
	['{filled} of {seats} seat filled', '{filled} of {seats} seats filled'],
	[
		'Create {count} onboarding or offboarding',
		'Create {count} onboardings and offboardings',
	],
]

describe('count nouns: attendees, seats and turnover', () => {
	it('the four labels go through n() with both forms', () => {
		expect(code('src/components/liveMeeting/MeetingCostPanel.vue')).toContain(
			"n('decidiq', '{count} attendee × {rate}/h', '{count} attendees × {rate}/h', attendeeCount",
		)
		const tab = code('src/components/tabs/BodyParticipationsTab.vue')
		expect(tab).toContain(
			"n('decidiq', '{filled} seat filled', '{filled} seats filled', row.filled",
		)
		expect(tab).toMatch(
			/n\(\s*'decidiq',\s*'\{filled\} of \{seats\} seat filled',\s*'\{filled\} of \{seats\} seats filled',\s*row\.seats,/,
		)
		expect(code('src/dialogs/MemberTurnoverDialog.vue')).toContain(
			"n('decidiq', 'Create {count} onboarding or offboarding', 'Create {count} onboardings and offboardings', selectedCount",
		)
	})

	it('every locale renders a form for each count', () => {
		const missing = []
		for (const loc of locales) {
			for (const [singular, plural] of PAIRS) {
				for (const count of [0, 1, 2, 5, 11, 21]) {
					const form = render(loc, singular, plural, count)
					if (!form) missing.push(`${loc} ${singular} n=${count}`)
				}
			}
		}
		expect(missing).toEqual([])
	})

	it('reads one in the singular and more in the plural', () => {
		expect(render('en', ...PAIRS[0], 1)).toBe('{count} attendee × {rate}/h')
		expect(render('en', ...PAIRS[0], 2)).toBe('{count} attendees × {rate}/h')
		expect(render('en', ...PAIRS[1], 1)).toBe('{filled} seat filled')
		expect(render('en', ...PAIRS[2], 1)).toBe('{filled} of {seats} seat filled')
		expect(render('en', ...PAIRS[3], 1)).toBe(
			'Create {count} onboarding or offboarding',
		)
		expect(render('nl', ...PAIRS[1], 1)).toBe('{filled} zetel bezet')
		expect(render('nl', ...PAIRS[1], 3)).toBe('{filled} zetels bezet')
		expect(render('ru', ...PAIRS[0], 1)).toBe('{count} участник × {rate}/ч')
		expect(render('ru', ...PAIRS[0], 3)).toBe('{count} участника × {rate}/ч')
		expect(render('ru', ...PAIRS[0], 5)).toBe('{count} участников × {rate}/ч')
		expect(render('rm', ...PAIRS[1], 1)).toBe('{filled} sez occupà')
	})
})
