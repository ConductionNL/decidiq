// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A series is its id and its body, and the earlier-meeting picker names the
// date and the body of each meeting.
//
// @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series
// @spec openspec/specs/agenda-builder/spec.md#requirement-req-atc-002-copy-items-or-a-whole-agenda-from-an-earlier-meeting

import { describe, expect, it } from 'vitest'
import { meetingCopyLabel } from '../../src/utils/agendaCopy.js'
import { bodyIdOf, seriesMembers } from '../../src/utils/seriesIdentity.js'

describe('seriesMembers', () => {
	const rows = [
		{ id: 'a1', series: 'mt-overleg-2027', governanceBody: 'body-a' },
		{ id: 'a2', series: 'mt-overleg-2027', governanceBody: { id: 'body-a' } },
		{ id: 'b1', series: 'mt-overleg-2027', governanceBody: 'body-b', lifecycle: 'opened' },
		{ id: 'x', series: 'mt-overleg-2027' },
		{ id: 'o', series: 'other', governanceBody: 'body-a' },
	]

	it('keeps another body\'s meetings with the same series id out', () => {
		const ids = seriesMembers(rows, { series: 'mt-overleg-2027', governanceBody: 'body-a' }).map((m) => m.id)
		expect(ids).toEqual(['a1', 'a2', 'x'])
	})

	it('matches on the series id alone when the meeting names no body', () => {
		const ids = seriesMembers(rows, { series: 'mt-overleg-2027' }).map((m) => m.id)
		expect(ids).toEqual(['a1', 'a2', 'b1', 'x'])
	})

	it('answers nothing for a meeting outside a series', () => {
		expect(seriesMembers(rows, {})).toEqual([])
		expect(seriesMembers(null, { series: 's' })).toEqual([])
		expect(bodyIdOf(null)).toBe('')
	})
})

describe('meetingCopyLabel', () => {
	const day = (iso) => new Date(iso).toLocaleDateString()

	it('names the title, the date and the body, so same-titled meetings differ', () => {
		const names = { 'body-a': 'MT', 'body-b': 'Directie' }
		const first = meetingCopyLabel({ title: 'MT-overleg', scheduledDate: '2027-01-04T10:00:00Z', governanceBody: 'body-a' }, names)
		const second = meetingCopyLabel({ title: 'MT-overleg', scheduledDate: '2027-01-11T10:00:00Z', governanceBody: 'body-b' }, names)

		expect(first).toBe(`MT-overleg · ${day('2027-01-04T10:00:00Z')} · MT`)
		expect(second).toBe(`MT-overleg · ${day('2027-01-11T10:00:00Z')} · Directie`)
		expect(first).not.toBe(second)
	})

	it('uses an expanded body\'s name and leaves out what is missing', () => {
		expect(meetingCopyLabel({ title: 'MT-overleg', governanceBody: { id: 'b', name: 'MT' } })).toBe('MT-overleg · MT')
		expect(meetingCopyLabel({ id: 'm-1', scheduledDate: 'not a date' })).toBe('m-1')
	})
})
