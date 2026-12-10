// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Parity of the step-down schedule lines with the server twin
 * lib/Service/StepDown/StepDownSchedule.php: both read the same fixture.
 *
 * @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import {
	exportQuery,
	stepDownLines,
	windowUntil,
} from '../../src/utils/stepDownSchedule.js'

// The store pulls in @nextcloud/vue, which plain vitest cannot resolve.
vi.mock('../../src/store/store.js', () => ({
	useObjectStore: () => ({}),
	useSettingsStore: () => ({}),
}))

const fixture = JSON.parse(
	readFileSync(resolve(__dirname, '../fixtures/step-down-schedule.json'), 'utf8'),
)

describe('step-down schedule parity fixture', () => {
	for (const window of Object.keys(fixture.expected)) {
		it(`gives the fixture's lines for ${window}`, () => {
			const now = new Date(fixture.now)
			const lines = stepDownLines(fixture, {
				until: windowUntil(window, fixture.body, now),
				now,
			})
			expect(
				lines.map(({ id, name, position, termNumber, reappointable }) => ({
					id,
					name,
					position,
					termNumber,
					reappointable,
				})),
			).toEqual(fixture.expected[window])
		})
	}
})

describe('exportQuery', () => {
	it('sends the window and both picked dates as ISO days', () => {
		expect(
			exportQuery('this-term', new Date(2027, 0, 15), new Date(2027, 11, 31)),
		).toEqual({
			params: {
				window: 'this-term',
				publicationDate: '2027-01-15',
				depublicationDate: '2027-12-31',
			},
			valid: true,
		})
	})

	it('leaves an empty depublication date out', () => {
		expect(exportQuery('all', new Date(2027, 0, 15), null).params).toEqual({
			window: 'all',
			publicationDate: '2027-01-15',
		})
	})

	it('refuses a depublication date before the publication date', () => {
		expect(
			exportQuery('all', new Date(2027, 0, 15), new Date(2027, 0, 1)).valid,
		).toBe(false)
	})

	it('refuses a missing publication date', () => {
		expect(exportQuery('all', null, null).valid).toBe(false)
	})
})
