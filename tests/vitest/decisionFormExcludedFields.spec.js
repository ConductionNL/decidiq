/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A member who is not an administrator can add a decision: the form leaves
 * the publication fields to the publish flow, so the create payload carries
 * no `isPublished` and no `publishedAt` (decidiq#3648).
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
 */

import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import {
	AMENDMENT_WRITTEN_FIELDS,
	decisionFormExcludedFields,
	PUBLICATION_FLOW_FIELDS,
} from '../../src/dialogs/decisionFormFields.js'

const dialogSource = readFileSync(
	fileURLToPath(
		new URL('../../src/dialogs/DecisionFormDialog.vue', import.meta.url),
	),
	'utf8',
)

describe('decision form excluded fields', () => {
	it('leaves out isPublished and publishedAt, so a new decision keeps the schema default', () => {
		expect(decisionFormExcludedFields()).toEqual(
			expect.arrayContaining(['isPublished', 'publishedAt']),
		)
		expect(PUBLICATION_FLOW_FIELDS).toEqual(['isPublished', 'publishedAt'])
	})

	it('still leaves out the fields the amendment adoption writes', () => {
		expect(decisionFormExcludedFields()).toEqual(
			expect.arrayContaining(AMENDMENT_WRITTEN_FIELDS),
		)
		expect(AMENDMENT_WRITTEN_FIELDS).toEqual([
			'originalText',
			'amendmentHistory',
		])
	})

	it('offers nothing else to leave out and returns a fresh array each call', () => {
		const first = decisionFormExcludedFields()
		expect(first).toHaveLength(4)
		first.push('title')
		expect(decisionFormExcludedFields()).not.toContain('title')
	})

	it('is what the dialog hands to the form as excludeFields', () => {
		expect(dialogSource).toContain('decisionFormExcludedFields()')
		expect(dialogSource).toContain(':excludeFields="serverWrittenFields"')
	})
})
