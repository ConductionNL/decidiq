// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// An agenda item added on the meeting's Agenda tab names the meeting's body,
// so the create rule can admit the body's chair and secretary.
//
// @spec openspec/changes/one-place-for-body-members/specs/governance-bodies/spec.md#requirement-req-gbd-014-a-bodys-roles-and-its-electorate-come-from-its-memberships

import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { withMeetingBody } from '../../src/utils/agendaCopy.js'

const here = dirname(fileURLToPath(import.meta.url))

describe('withMeetingBody', () => {
	it('adds the meeting body as a bare uuid or from an expanded reference', () => {
		const item = { title: 'Begroting', meeting: 'm-1' }
		expect(withMeetingBody(item, { governanceBody: 'b-1' })).toEqual({
			title: 'Begroting',
			meeting: 'm-1',
			governanceBody: 'b-1',
		})
		expect(withMeetingBody(item, { governanceBody: { id: 'b-2' } }).governanceBody).toBe('b-2')
	})

	it('replaces a body the form sent with the meeting body', () => {
		const item = { title: 'Begroting', governanceBody: 'b-9' }
		expect(withMeetingBody(item, { governanceBody: 'b-1' }).governanceBody).toBe('b-1')
	})

	it('leaves the item alone when the meeting names no body or is not loaded', () => {
		const item = { title: 'Begroting' }
		expect(withMeetingBody(item, {})).toEqual(item)
		expect(withMeetingBody(item, null)).toEqual(item)
	})

	it('is used for every agenda item the Agenda tab creates', () => {
		const source = readFileSync(
			resolve(here, '../../src/components/tabs/MeetingAgendaTab.vue'),
			'utf8',
		)
		expect(source.match(/withMeetingBody\(/g)).toHaveLength(1)
		expect(source.match(/this\.saveAgendaItem\(/g)).toHaveLength(2)
		expect(source.match(/saveOrThrow\(store, 'agenda-item'/g)).toBeNull()
	})
})
