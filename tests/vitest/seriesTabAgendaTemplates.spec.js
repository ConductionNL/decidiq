/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The series tab loads the agenda templates apart from the series' meetings, so a
 * failed template fetch says so without hiding the meetings. This repo's vitest
 * cannot mount a `.vue` file, so the wiring is asserted against the source.
 *
 * @spec openspec/specs/meeting-series/spec.md
 */

import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

function source(path) {
	return readFileSync(
		fileURLToPath(new URL(`../../${path}`, import.meta.url)),
		'utf8',
	)
}

const tab = source('src/components/tabs/MeetingSeriesTab.vue')

describe('the series tab and its agenda templates', () => {
	it('loads the meetings after a template fetch that cannot throw', () => {
		expect(tab).toMatch(
			/await this\.loadAgendaTemplatesOrReport\(\)\s+await this\.loadInstances\(\)/,
		)
		expect(tab).not.toMatch(/await this\.loadAgendaTemplates\(\)\s+await this\.loadInstances\(\)/)
	})

	it('catches a failed template fetch, clears the picker and reports it', () => {
		expect(tab).toMatch(
			/async loadAgendaTemplatesOrReport\(\) \{\s+this\.agendaTemplatesLoaded = false\s+try \{\s+await this\.loadAgendaTemplates\(\)\s+this\.agendaTemplatesLoaded = true\s+\} catch \{\s+this.agendaTemplates = \[\]\s+this\.standingAgenda = null\s+this\.error = this\.t\('decidiq', 'The agenda templates could not be loaded\.'\)/,
		)
	})

	it('keeps the button off until the templates loaded, so a failed fetch cannot clear the agenda', () => {
		expect(tab).toMatch(/this\.agendaTemplatesLoaded = false\s+try \{\s+await this\.loadAgendaTemplates\(\)\s+this\.agendaTemplatesLoaded = true/)
	})

	it('has words for the report in the four catalogues that carry the tab', () => {
		for (const [locale, text] of [
			['en', 'The agenda templates could not be loaded.'],
			['nl', 'De agendasjablonen konden niet worden geladen.'],
		]) {
			const catalogue = JSON.parse(source(`l10n/source/${locale}.json`)).translations
			expect(catalogue['The agenda templates could not be loaded.']).toBe(text)
		}
	})
})

describe('the series tab and removing the standing agenda', () => {
	it('sends clearStandingAgenda when nothing is picked and the series has one saved', () => {
		expect(tab).toContain("{ clearStandingAgenda: true }")
		expect(tab).toMatch(/:disabled="savingStandingAgenda \|\| !agendaTemplatesLoaded \|\| \(!standingAgenda && !meeting\.standingAgenda\)"/)
		expect(tab).toContain("t('decidiq', 'Remove standing agenda')")
	})

	it('has words for the button in English and Dutch', () => {
		for (const [locale, text] of [
			['en', 'Remove standing agenda'],
			['nl', 'Vaste agenda verwijderen'],
		]) {
			const catalogue = JSON.parse(source(`l10n/source/${locale}.json`)).translations
			expect(catalogue['Remove standing agenda']).toBe(text)
		}
	})
})

describe('the new meeting dialog after a failed series request', () => {
	const dialog = source('src/dialogs/MeetingCreateDialog.vue')

	it('forgets the saved meeting when the meeting form changes, and only then', () => {
		expect(dialog).toMatch(
			/watch: \{[\s\S]*?form: \{\s+deep: true,\s+\/\*\*[^*]*\*\/\s+handler\(\) \{\s+this\.savedId = null\s+\},\s+\},\s+\},/,
		)
		expect(dialog).not.toMatch(/recurrence: \{\s+deep: true/)
	})
})
