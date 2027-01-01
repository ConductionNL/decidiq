/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The New meeting dialog's payloads: a meeting that is saved first, and the
 * series request that follows when the Recurrence panel is filled in.
 *
 * @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001
 */

import { describe, expect, it, vi } from 'vitest'
import {
	buildMeetingPayload,
	buildSeriesRequest,
	canCreateMeeting,
	saveMeetingThenSeries,
	toIsoDateTime,
} from '../../src/dialogs/meetingCreate.js'
import manifest from '../../src/manifest.json'

const form = {
	title: ' Weekly board ',
	meetingType: 'regular',
	scheduledDate: '2031-03-03T11:00',
	governanceBody: 'body-1',
}

describe('the New meeting dialog', () => {
	it('needs a title, a type and a start before it saves', () => {
		expect(canCreateMeeting(form)).toBe(true)
		expect(canCreateMeeting({ ...form, title: '  ' })).toBe(false)
		expect(canCreateMeeting({ ...form, meetingType: '' })).toBe(false)
		expect(canCreateMeeting({ ...form, scheduledDate: '' })).toBe(false)
	})

	it('saves a draft meeting with trimmed text and an ISO start', () => {
		const meeting = buildMeetingPayload(form)
		expect(meeting).toMatchObject({
			title: 'Weekly board',
			meetingType: 'regular',
			meetingMode: 'in-person',
			lifecycle: 'draft',
			governanceBody: 'body-1',
		})
		expect(meeting.scheduledDate).toBe(toIsoDateTime('2031-03-03T11:00'))
		expect(meeting).not.toHaveProperty('endDate')
		expect(meeting).not.toHaveProperty('location')
	})

	it('makes no series when the meeting does not repeat', () => {
		expect(buildSeriesRequest(null)).toBeNull()
		expect(buildSeriesRequest({ frequency: '' })).toBeNull()
	})

	it('makes a weekly series with the standing agenda it names', () => {
		const request = buildSeriesRequest({
			frequency: 'weekly',
			interval: '2',
			until: '2031-06-30',
			standingAgenda: 'tpl-1',
		})
		expect(request).toEqual({
			pattern: { frequency: 'weekly', interval: 2, until: '2031-06-30', exceptions: [] },
			standingAgenda: 'tpl-1',
		})
	})

	it('never sends an interval below one', () => {
		expect(buildSeriesRequest({ frequency: 'daily', interval: '0' }).pattern.interval).toBe(1)
		expect(buildSeriesRequest({ frequency: 'daily', interval: 'x' }).pattern.interval).toBe(1)
	})

	it('is what the Meetings page Add button opens', () => {
		const page = manifest.pages.find((p) => p.id === 'Meetings')
		expect(page.config.createModal).toBe('MeetingCreateDialog')
	})
})

describe('saving a meeting and its series', () => {
	const request = { pattern: { frequency: 'weekly' }, standingAgenda: '' }

	it('saves the meeting, then makes the series', async () => {
		const saveMeeting = vi.fn().mockResolvedValue('m-1')
		const makeSeries = vi.fn().mockResolvedValue(true)

		const result = await saveMeetingThenSeries({ savedId: null, saveMeeting, request, makeSeries })

		expect(result).toEqual({ id: 'm-1', done: true })
		expect(makeSeries).toHaveBeenCalledWith('m-1', request)
	})

	it('keeps the saved id when the series fails, and a retry does not save a second meeting', async () => {
		const saveMeeting = vi.fn().mockResolvedValue('m-1')
		const makeSeries = vi.fn().mockResolvedValueOnce(false).mockResolvedValueOnce(true)

		const first = await saveMeetingThenSeries({ savedId: null, saveMeeting, request, makeSeries })
		expect(first).toEqual({ id: 'm-1', done: false })

		const retry = await saveMeetingThenSeries({ savedId: first.id, saveMeeting, request, makeSeries })
		expect(retry).toEqual({ id: 'm-1', done: true })
		expect(saveMeeting).toHaveBeenCalledTimes(1)
		expect(makeSeries).toHaveBeenCalledTimes(2)
	})

	it('makes no series for a single meeting and reports a failed save', async () => {
		const makeSeries = vi.fn()

		expect(await saveMeetingThenSeries({ savedId: null, saveMeeting: async () => 'm-2', request: null, makeSeries })).toEqual({ id: 'm-2', done: true })
		expect(await saveMeetingThenSeries({ savedId: null, saveMeeting: async () => undefined, request, makeSeries })).toEqual({ id: null, done: false })
		expect(makeSeries).not.toHaveBeenCalled()
	})
})
