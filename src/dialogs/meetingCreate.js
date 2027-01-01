/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the New meeting dialog sends: the meeting itself, and, when the
 * "Recurrence" panel is filled in, the series request that follows it.
 * Plain functions so a spec can import them (no .vue in vitest).
 *
 * @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001
 */

/** Meeting types the schema allows, as stored. */
export const MEETING_TYPES = [
	'regular',
	'extraordinary',
	'committee',
	'public hearing',
	'general_assembly',
	'informational-session',
]

/** Attendance modes the schema allows, as stored. */
export const MEETING_MODES = ['in-person', 'digital', 'hybrid']

/** How often a series repeats; the pattern has no weekday, the start date sets it. */
export const FREQUENCIES = ['daily', 'weekly', 'monthly']

/**
 * A date-time input value as the ISO string the register stores.
 *
 * @param {string} local A `YYYY-MM-DDTHH:mm` value from a datetime-local input.
 * @return {string} The ISO string, or '' for an empty or invalid value.
 */
export function toIsoDateTime(local) {
	if (!local) return ''
	const date = new Date(local)
	return Number.isNaN(date.getTime()) ? '' : date.toISOString()
}

/**
 * Whether the form has what the schema requires of a meeting.
 *
 * @param {object} form The dialog's form values.
 * @return {boolean} True when title, type and start are filled in.
 */
export function canCreateMeeting(form) {
	return Boolean(
		String(form.title || '').trim()
		&& form.meetingType
		&& toIsoDateTime(form.scheduledDate),
	)
}

/**
 * The optional meeting fields the form filled in.
 *
 * @param {object} form The dialog's form values.
 * @return {object} End date, governance body and location, each only when set.
 */
function optionalMeetingFields(form) {
	const optional = {
		endDate: toIsoDateTime(form.endDate),
		governanceBody: form.governanceBody,
		location: String(form.location || '').trim(),
	}
	return Object.fromEntries(Object.entries(optional).filter(([, value]) => Boolean(value)))
}

/**
 * The meeting object to save.
 *
 * @param {object} form The dialog's form values.
 * @return {object} The meeting, in draft.
 */
export function buildMeetingPayload(form) {
	return {
		title: String(form.title).trim(),
		meetingType: form.meetingType,
		meetingMode: form.meetingMode || 'in-person',
		scheduledDate: toIsoDateTime(form.scheduledDate),
		lifecycle: 'draft',
		...optionalMeetingFields(form),
	}
}

/**
 * The recurrence pattern of a series request.
 *
 * @param {object} recurrence The Recurrence panel values.
 * @return {object} Frequency, interval, until and no exceptions.
 */
function seriesPattern(recurrence) {
	return {
		frequency: recurrence.frequency,
		interval: Math.max(1, Number(recurrence.interval) || 1),
		until: recurrence.until || '',
		exceptions: [],
	}
}

/**
 * The body of `POST /api/meetings/{id}/series`, or null when the meeting does not repeat.
 *
 * @param {object} recurrence The Recurrence panel: frequency, interval, until, standingAgenda.
 * @return {object|null} `{ pattern, standingAgenda }`, or null for a single meeting.
 */
export function buildSeriesRequest(recurrence) {
	if (!recurrence || !FREQUENCIES.includes(recurrence.frequency)) return null
	return { pattern: seriesPattern(recurrence), standingAgenda: recurrence.standingAgenda || '' }
}

/**
 * Save the meeting unless an earlier try already did, then make its series.
 *
 * A series request that fails leaves the meeting saved. Passing that id back as
 * `savedId` makes the retry send only the series, so no second meeting appears.
 *
 * @param {object} steps What to run.
 * @param {string|null} steps.savedId The meeting an earlier try saved, or null.
 * @param {Function} steps.saveMeeting Saves the meeting and resolves its id (or a falsy value).
 * @param {object|null} steps.request The series request, or null for a single meeting.
 * @param {Function} steps.makeSeries Called with the id and request; resolves true when the series was made.
 * @return {Promise<{id: string|null, done: boolean}>} The saved id, and whether everything succeeded.
 * @spec openspec/specs/digital-meetings-and-recurrence/spec.md#req-rms-001
 */
export async function saveMeetingThenSeries({ savedId, saveMeeting, request, makeSeries }) {
	const id = savedId || (await saveMeeting())
	if (!id) return { id: null, done: false }
	if (request && !(await makeSeries(id, request))) return { id, done: false }
	return { id, done: true }
}
