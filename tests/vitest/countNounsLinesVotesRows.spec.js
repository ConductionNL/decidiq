// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The subtitle notice, the close-round question and the member turnover
 * dialog pick their word form by count: 'made with 1 line', '1 of 5 members
 * has not voted yet' and '1 row without an email was left out'.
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
	[
		'Subtitles made with {count} line in {path}. Check them before you release them.',
		'Subtitles made with {count} lines in {path}. Check them before you release them.',
	],
	[
		'Close voting round? {notVoted} of {total} members has not voted yet.',
		'Close voting round? {notVoted} of {total} members have not voted yet.',
	],
	[
		'{count} row without an email was left out.',
		'{count} rows without an email were left out.',
	],
]

describe('count nouns: subtitle lines, members not voted, rows left out', () => {
	it('the three messages go through n() on their own count', () => {
		const flat = (path) => read(path).replace(/\s+/g, ' ')
		expect(flat('src/components/tabs/MeetingBroadcastTab.vue')).toContain(
			`this.n( 'decidiq', '${PAIRS[0][0]}', '${PAIRS[0][1]}', response.data.cues,`,
		)
		expect(flat('src/components/VotingRoundPanel.vue')).toContain(
			`n( 'decidiq', '${PAIRS[1][0]}', '${PAIRS[1][1]}', participantCount - tallyTotal,`,
		)
		expect(flat('src/dialogs/MemberTurnoverDialog.vue')).toContain(
			`n( 'decidiq', '${PAIRS[2][0]}', '${PAIRS[2][1]}', suggestions.ignored.length,`,
		)
	})

	it('every locale renders a form with every placeholder for each count', () => {
		const missing = []
		for (const loc of locales) {
			for (const [singular, plural] of PAIRS) {
				const placeholders = plural.match(/\{\w+\}/g)
				for (const count of [0, 1, 2, 5, 11, 21]) {
					const form = render(loc, singular, plural, count)
					if (!form || placeholders.some((p) => !form.includes(p))) {
						missing.push(`${loc} ${singular} n=${count}`)
					}
				}
			}
		}
		expect(missing).toEqual([])
	})

	it('reads one in the singular and more in the plural', () => {
		expect(render('en', ...PAIRS[0], 1)).toBe(PAIRS[0][0])
		expect(render('en', ...PAIRS[0], 40)).toBe(PAIRS[0][1])
		expect(render('en', ...PAIRS[1], 1)).toBe(PAIRS[1][0])
		expect(render('en', ...PAIRS[2], 1)).toBe(PAIRS[2][0])
		expect(render('nl', ...PAIRS[1], 1)).toBe(
			'Stemronde sluiten? {notVoted} van {total} leden heeft nog niet gestemd.',
		)
		expect(render('nl', ...PAIRS[2], 2)).toBe(
			'{count} rijen zonder e-mailadres zijn weggelaten.',
		)
		expect(render('de', ...PAIRS[2], 1)).toBe(
			'{count} Zeile ohne E-Mail-Adresse wurde ausgelassen.',
		)
		expect(render('rm', ...PAIRS[2], 1)).toBe(
			'{count} lingia senza adressa dad e-mail è vegnida laschada ora.',
		)
	})
})
