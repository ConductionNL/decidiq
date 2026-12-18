/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The words a status badge shows for an agenda item's type and a meeting's
 * lifecycle. CnStatusBadge renders only its `label`, so these are what the
 * live meeting header and the agenda lines read.
 *
 * @spec openspec/specs/agenda-builder/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	itemTypeLabel,
	meetingLifecycleLabel,
} from '../../src/utils/statusLabels.js'

describe('itemTypeLabel', () => {
	it('names each agenda item type', () => {
		expect(itemTypeLabel('informational')).toBe('Informational')
		expect(itemTypeLabel('discussion')).toBe('Discussion')
		expect(itemTypeLabel('decision')).toBe('Decision')
	})

	it('shows an unknown value as itself and nothing as empty', () => {
		expect(itemTypeLabel('ceremonial')).toBe('ceremonial')
		expect(itemTypeLabel(undefined)).toBe('')
	})
})

describe('meetingLifecycleLabel', () => {
	it('names each meeting state', () => {
		expect(meetingLifecycleLabel('draft')).toBe('Draft')
		expect(meetingLifecycleLabel('scheduled')).toBe('Scheduled')
		expect(meetingLifecycleLabel('opened')).toBe('Opened')
		expect(meetingLifecycleLabel('paused')).toBe('Paused')
		expect(meetingLifecycleLabel('adjourned')).toBe('Adjourned')
		expect(meetingLifecycleLabel('closed')).toBe('Closed')
		expect(meetingLifecycleLabel('cancelled')).toBe('Cancelled')
	})

	it('shows an unknown state as itself', () => {
		expect(meetingLifecycleLabel('suspended')).toBe('suspended')
	})
})
