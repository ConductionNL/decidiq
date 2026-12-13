/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The upcoming-meetings widget counts a meeting's agenda items from the
 * agenda items themselves: the Meeting schema has no `agendaItems` list, so
 * reading one made every meeting say '0 agenda items' (cov-pw-d4). This
 * repo's vitest cannot mount a `.vue` file, so the wiring is asserted
 * against the source.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { meetingId } from '../../src/views/dashboard/widgets/widgetLogic.js'

const source = readFileSync(
	fileURLToPath(new URL('../../src/views/dashboard/widgets/UpcomingMeetingsListWidget.vue', import.meta.url)),
	'utf8',
)

describe('upcoming meetings agenda count', () => {
	it('reads the meeting id from a row in each shape OpenRegister returns', () => {
		expect(meetingId({ id: 'm-1' })).toBe('m-1')
		expect(meetingId({ uuid: 'm-2' })).toBe('m-2')
		expect(meetingId({ '@self': { id: 'm-3' } })).toBe('m-3')
		expect(meetingId('m-4')).toBe('m-4')
		expect(meetingId(null)).toBe('')
	})

	it('no longer reads the non-existent meeting.agendaItems', () => {
		expect(source).not.toMatch(/meeting\.agendaItems/)
	})

	it('fetches the agenda items per meeting and hides the count until it is known', () => {
		expect(source).toMatch(/fetchCollection\('agenda-item', \{ meeting: id, _limit: 200 \}\)/)
		expect(source).toMatch(/v-if="agendaCount\(meeting\) !== null"/)
	})

	it('the Meeting schema still has no agendaItems property, and AgendaItem points at its meeting', () => {
		const register = JSON.parse(readFileSync(
			fileURLToPath(new URL('../../lib/Settings/decidesk_register.json', import.meta.url)),
			'utf8',
		))
		const schemas = register.components.schemas
		expect(schemas.Meeting.properties.agendaItems).toBeUndefined()
		expect(schemas.AgendaItem.properties.meeting.$ref).toBe('Meeting')
	})
})
