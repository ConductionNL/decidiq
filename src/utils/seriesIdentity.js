// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A meeting series is its series id together with its governance body, as
// lib/Service/SeriesIdentity.php decides on the server. Older series were
// named by title and year only, so two bodies can share one id.
//
// @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series

/**
 * The id of a governance body reference, whether it is a uuid or an object.
 *
 * @param {string|object|null|undefined} ref The reference
 * @return {string} The id, or ''
 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series
 */
export function bodyIdOf(ref) {
	if (!ref) return ''
	if (typeof ref === 'string') return ref
	return String(ref.id || ref.uuid || '')
}

/**
 * The meetings of the same series as `meeting`: the same series id, and the
 * same body unless either names none.
 *
 * @param {Array<object>|null} rows The meetings read for the series id
 * @param {object} meeting The meeting whose series is shown
 * @return {Array<object>} The meetings of its series
 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-001-create-a-recurring-meeting-series
 */
export function seriesMembers(rows, meeting) {
	const series = meeting?.series || ''
	const body = bodyIdOf(meeting?.governanceBody)
	return (rows || []).filter((row) => {
		if (!series || row?.series !== series) return false
		const own = bodyIdOf(row.governanceBody)
		return !body || !own || own === body
	})
}
