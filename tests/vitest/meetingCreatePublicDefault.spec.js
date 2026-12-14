/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A meeting made with the Meetings list's New dialog takes the public flag
 * of its meeting type or governance body (MeetingDefaultsListener). The form
 * dialog seeds an untouched checkbox as false, and an entered value wins, so
 * the dialog must leave isPublic out. This repo's vitest cannot mount a
 * `.vue` file, so the page config is asserted against the manifest.
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md
 */

import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(
		fileURLToPath(new URL('../../src/manifest.json', import.meta.url)),
		'utf8',
	),
)
const meetings = manifest.pages.find((page) => page.id === 'Meetings')

describe('Meetings list New dialog', () => {
	it('is the meeting index page', () => {
		expect(meetings.type).toBe('index')
		expect(meetings.config.schema).toBe('meeting')
	})

	it('leaves isPublic out, so the type and body defaults apply', () => {
		expect(meetings.config.excludeFields).toContain('isPublic')
	})

	it('still leaves the lifecycle out', () => {
		expect(meetings.config.excludeFields).toContain('lifecycle')
	})
})
