/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The warning dialog explains how to fix (document-accessibility-check,
 * REQ-004): a document with the findings `not-tagged` and `no-language` shows,
 * for each, a human-readable explanation and a concrete instruction at the
 * source, in the reader's words rather than the scanner's code.
 *
 * @spec openspec/specs/document-accessibility-check/spec.md#scenario-warning-dialog-explains-how-to-fix
 */

import { describe, expect, it } from 'vitest'
import { findingRows } from '../../src/utils/documentAccessibility.js'

describe('the warning for a document with two findings', () => {
	const rows = findingRows({
		findings: [
			{ code: 'not-tagged', severity: 'error', evidence: 'no StructTreeRoot' },
			{ code: 'no-language', severity: 'warning', evidence: '' },
		],
	})

	it('has one row per finding, in the order the scan reported them', () => {
		expect(rows.map((row) => row.code)).toEqual(['not-tagged', 'no-language'])
	})

	it('explains each finding and says what to do at the source, not just its code', () => {
		const [tagged, language] = rows.map((row) => row.guidance)

		expect(tagged).toContain('screen readers cannot follow')
		expect(tagged).toContain('Export it again from the source document')
		expect(language).toContain('does not state its language')
		expect(language).toContain(
			'Set the document language in the source document',
		)
		for (const guidance of [tagged, language]) {
			expect(guidance).not.toMatch(/^(not-tagged|no-language)$/)
		}
	})
})
