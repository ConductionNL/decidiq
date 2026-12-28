/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The meeting cards and the meeting's Planning widget.
 *
 * A card on the Meetings page names its facts (`cardFields`), and each fact
 * draws through the page column of the same key, so the lifecycle reads as the
 * Status column's colour-coded badge. Planning lists the configured meeting
 * type, and the deprecated meeting-type list only while a meeting names no
 * configured type, so Meeting type never shows twice.
 *
 * @spec openspec/specs/meeting-list-view/spec.md#requirement-req-mlv-001-meeting-list-page
 */

import { evaluateVisibleWhenLocal } from '@conduction/nextcloud-vue/src/utils/visibleWhen.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { widgetsOf } from './helpers/pageWidgets.js'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const register = JSON.parse(
	fs.readFileSync(
		path.resolve(__dirname, '../../lib/Settings/decidesk_register.json'),
		'utf8',
	),
)
const meetingProperties = register.components.schemas.Meeting.properties

const page = (id) => manifest.pages.find((entry) => entry.id === id)

describe('meeting cards', () => {
	const configPage = page('Meetings')
	const config = configPage.config
	it('names the date, body, location and lifecycle as the card facts', () => {
		expect(config.cardFields).toEqual([
			'scheduledDate',
			'governanceBody',
			'location',
			'lifecycle',
		])
	})

	it('names only properties the meeting schema has, since a card drops any other key', () => {
		for (const key of config.cardFields) {
			expect(meetingProperties[key], key).toBeDefined()
		}
	})

	it('draws the lifecycle through the Status column, a colour-coded badge', () => {
		const status = config.columns.find((column) => column.key === 'lifecycle')
		expect(status.widget).toBe('badge')
		expect(Object.keys(status.colorMap)).toEqual(
			expect.arrayContaining(['draft', 'scheduled', 'opened', 'closed']),
		)
	})
})

describe('meeting Planning widget', () => {
	const planning = widgetsOf(page('MeetingDetail')).find(
		(widget) => widget.id === 'meeting-planning',
	)
	const rule = planning.content.overrides.meetingType.visibleWhen

	it('still includes both meeting type fields', () => {
		expect(planning.content.include).toEqual(
			expect.arrayContaining(['type', 'meetingType']),
		)
	})

	it('hides the deprecated meeting type list once a configured type is set', () => {
		expect(
			evaluateVisibleWhenLocal(rule, {
				type: '0b9f5c1e-4c1a-4d3e-9a51-6f2f3b8a1c22',
				meetingType: 'regular',
			}),
		).toBe(false)
	})

	it('shows the deprecated meeting type list while no configured type is set', () => {
		expect(
			evaluateVisibleWhenLocal(rule, { type: null, meetingType: 'regular' }),
		).toBe(true)
		expect(evaluateVisibleWhenLocal(rule, { meetingType: 'regular' })).toBe(true)
	})
})
