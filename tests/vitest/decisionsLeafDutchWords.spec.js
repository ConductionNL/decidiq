/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A Dutch handler opens a case's Besluiten tab (decisions-leaf, "The decisions
 * leaf reads in the user's language on any host page"): the leaf's button
 * reads "Besluit voorbereiden" and its subtitle "Uit de besluitvorming van
 * decidiq, hier getoond". The leaf asks `t('decidiq', ...)` for both words, and
 * the Dutch catalogue the browser loads (`l10n/nl.js`) answers them; that the
 * catalogue is loaded before the leaf mounts is pinned in lazyLeafMount.spec.js.
 *
 * @spec openspec/specs/decisions-leaf/spec.md#scenario-a-dutch-handler-opens-a-cases-besluiten-tab
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const root = path.join(__dirname, '../..')
const sfc = fs.readFileSync(
	path.join(root, 'src/integrations/CnDecisionsTab.vue'),
	'utf8',
)

/**
 * The Dutch catalogue as the browser registers it: `l10n/nl.js` run against a
 * stand-in for `OC.L10N.register`.
 *
 * @return {Record<string, string|string[]>} The registered translations.
 */
function dutchCatalogue() {
	let registered = null
	const OC = {
		L10N: {
			register: (app, translations) => {
				registered = { app, translations }
			},
		},
	}
	new Function('OC', fs.readFileSync(path.join(root, 'l10n/nl.js'), 'utf8'))(OC)
	expect(registered.app).toBe('decidiq')
	return registered.translations
}

describe('the decisions leaf for a Dutch handler', () => {
	it('asks the catalogue for the button and the subtitle words, and the Dutch catalogue answers them', () => {
		const button = 'Prepare decision'
		const subtitle = 'From decision-making in decidiq, shown here'

		expect(sfc).toContain(`return t('decidiq', '${button}')`)
		expect(sfc).toContain(`return t('decidiq', '${subtitle}')`)

		const nl = dutchCatalogue()
		expect(nl[button]).toBe('Besluit voorbereiden')
		expect(nl[subtitle]).toBe('Uit de besluitvorming van decidiq, hier getoond')
	})
})
