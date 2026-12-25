/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scenarios of generic-audit-statement on the words: the record is generic,
 * an association still reads "Kascommissie verklaringen", and a Dutch agenda
 * titled "kascontrole" still has its statutory audit-committee item.
 *
 * @spec openspec/specs/generic-audit-statement/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { MODE_LABELS } from '../../src/config/modeLabels.js'
import { missingStatutoryItems } from '../../src/services/agendaRules.js'

const manifestText = readFileSync(
	resolve(__dirname, '../../src/manifest.json'),
	'utf8',
)

describe('generic-audit-statement: the words', () => {
	it('scenario: an association still reads its own word', () => {
		// The meeting's audit-statements tab is titled with the generic word.
		const surface = 'Audit statements'
		expect(manifestText).toMatch(
			/"id": "meeting-audit-statements"[^}]*"title": "Audit statements"/,
		)
		// translateForApp resolves a label through the active mode's map first.
		expect(MODE_LABELS.assoc[surface]).toBe('Kascommissie verklaringen')
		expect(MODE_LABELS.gov?.[surface]).toBeUndefined()
	})

	it('scenario: a Dutch agenda still matches (kascontrole is the audit-committee item)', () => {
		const ids = (items) =>
			missingStatutoryItems('general_assembly', items).map((i) => i.id)

		expect(ids([{ title: 'Opening' }])).toContain('audit-committee-report')
		expect(ids([{ title: 'Verslag kascontrole 2026' }])).not.toContain(
			'audit-committee-report',
		)
	})
})
