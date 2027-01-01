/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Reports page and the voting and meetings reports as the manifest
 * declares them: one footer entry, one card per report in its group, and the
 * counts and charts over the register schemas the reports spec names. The
 * Playwright spec reports-voting-and-attendance checks the numbers on a live
 * instance; this one pins what the manifest asks OpenRegister to count.
 *
 * @spec openspec/specs/reports/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)

/** @param {string} id The page id. @return {object} The page. */
const page = (id) => manifest.pages.find((one) => one.id === id)

/** @param {string} pageId The page id. @param {string} widgetId The widget id. @return {object} The widget. */
function widget(pageId, widgetId) {
	return page(pageId).config.widgets.find((one) => one.id === widgetId)
}

describe('REQ-RPT-001: one Reports page opens every report', () => {
	it('puts Reports in the navigation footer, opening /reports', () => {
		const entry = manifest.menu.find((one) => one.id === 'ReportsMenu')

		expect(entry.label).toBe('Reports')
		expect(entry.section).toBe('settings')
		expect(entry.route).toBe('Reports')
		expect(page('Reports').route).toBe('/reports')
	})

	it('shows the voting card under Decisions and votes and opens /reports/voting', () => {
		const { cards, categories } = page('Reports').config
		const voting = cards.find((one) => one.id === 'VotingReport')

		expect(categories.decisions).toBe('Decisions and votes')
		expect(voting.category).toBe('decisions')
		expect(voting.route).toBe('VotingReport')
		expect(page('VotingReport').route).toBe('/reports/voting')
	})

	it('shows the meetings and engagement cards under Meetings and people', () => {
		const { cards, categories } = page('Reports').config

		expect(categories.meetings).toBe('Meetings and people')
		for (const id of ['MeetingsReport', 'Engagement']) {
			expect(cards.find((one) => one.id === id).category).toBe('meetings')
		}
	})
})

describe('REQ-RPT-002: the voting report counts rounds and votes', () => {
	it('counts rounds held, adopted and tied on the voting-round schema', () => {
		const source = (id) => widget('VotingReport', id).content.source

		expect(source('vote-rounds')).toEqual({
			register: 'decidiq',
			schema: 'voting-round',
			metric: 'count',
		})
		expect(source('vote-adopted').filter).toEqual({ result: 'adopted' })
		expect(source('vote-tied').filter).toEqual({ result: 'tied' })
	})

	it('groups rounds by result and method and votes by value, computed on read', () => {
		const group = (id) => widget('VotingReport', id).content.dataSource

		expect(group('vote-by-result')).toMatchObject({
			schema: 'voting-round',
			aggregate: { groupBy: 'result', metric: 'count' },
		})
		expect(group('vote-by-method')).toMatchObject({
			schema: 'voting-round',
			aggregate: { groupBy: 'votingMethod', metric: 'count' },
		})
		expect(group('vote-by-value')).toMatchObject({
			schema: 'vote',
			aggregate: { groupBy: 'value', metric: 'count' },
		})
	})

	it('lists the eight most recently closed rounds', () => {
		const table = widget('VotingReport', 'vote-recent').content

		expect(table.schema).toBe('voting-round')
		expect(table.limit).toBe(8)
		expect(table.sort).toEqual({ field: 'closedAt', dir: 'desc' })
	})

	it('says "No voting rounds yet" and "Nobody has voted yet" over empty charts', () => {
		expect(widget('VotingReport', 'vote-by-result').content.emptyLabel).toBe(
			'No voting rounds yet',
		)
		expect(widget('VotingReport', 'vote-by-value').content.emptyLabel).toBe(
			'Nobody has voted yet',
		)
	})
})

describe('REQ-RPT-003: the meetings report shows attendance', () => {
	it('counts scheduled and closed meetings and recorded absences', () => {
		const source = (id) => widget('MeetingsReport', id).content.source

		expect(source('meet-scheduled')).toMatchObject({
			schema: 'meeting',
			metric: 'count',
			filter: { lifecycle: 'scheduled' },
		})
		expect(source('meet-closed')).toMatchObject({
			schema: 'meeting',
			metric: 'count',
			filter: { lifecycle: 'closed' },
		})
		expect(source('meet-absent')).toMatchObject({
			schema: 'meeting-attendance',
			metric: 'count',
			filter: { status: 'absent' },
		})
	})

	it('groups meetings by stage and mode and attendance by status', () => {
		const group = (id) => widget('MeetingsReport', id).content.dataSource

		expect(group('meet-by-lifecycle')).toMatchObject({
			schema: 'meeting',
			aggregate: { groupBy: 'lifecycle' },
		})
		expect(group('meet-by-mode')).toMatchObject({
			schema: 'meeting',
			aggregate: { groupBy: 'meetingMode' },
		})
		expect(group('meet-by-attendance')).toMatchObject({
			schema: 'meeting-attendance',
			aggregate: { groupBy: 'status' },
		})
	})

	it('lists the eight most recent meetings', () => {
		const table = widget('MeetingsReport', 'meet-recent').content

		expect(table.limit).toBe(8)
		expect(table.sort).toEqual({ field: 'scheduledDate', dir: 'desc' })
	})
})
