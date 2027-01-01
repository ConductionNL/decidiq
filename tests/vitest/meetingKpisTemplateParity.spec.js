/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Parity of the shipped report template `meeting-kpis` with the dashboard
 * KPI helpers it replaces. The template's section filters are applied to one
 * fixture by a small evaluator of the filter operators the template uses
 * (empty, gte, lt, in, with `$param` bound), and each count is compared with
 * the old helper's count on the same fixture. A live render through
 * OpenRegister's engine remains the final comparison.
 *
 * @spec openspec/changes/meeting-kpis-on-engine/specs/dashboard/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { isReviewOverdue, OPEN_STATES } from '../../src/utils/integrityCompliance.js'
import {
	activeDecisionCount,
	isOpenVotingRound,
	overdueActions,
	pendingVotingRounds,
	upcomingMeetings,
} from '../../src/views/dashboard/widgets/widgetLogic.js'

const register = JSON.parse(readFileSync(resolve(__dirname, '../../lib/Settings/decidesk_register.json'), 'utf8'))
const template = (register.components.objects || []).find((object) => object.slug === 'meeting-kpis')

const isEmpty = (value) => value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)

/**
 * Replace every `{ $param: name }` marker with its bound value.
 *
 * @param {*} value A filter value.
 * @param {object} params The bound parameters.
 * @return {*} The value with its markers replaced.
 */
function bind(value, params) {
	if (value && typeof value === 'object' && !Array.isArray(value)) {
		if ('$param' in value) {
			return params[value.$param]
		}
		return Object.fromEntries(Object.entries(value).map(([key, inner]) => [key, bind(inner, params)]))
	}
	return value
}

/**
 * Whether one field value passes one filter, for the operators the template uses.
 *
 * @param {*} actual The object's value.
 * @param {*} filter A plain value or an operator object.
 * @return {boolean} Whether it passes.
 */
function passes(actual, filter) {
	if (filter === null || typeof filter !== 'object' || Array.isArray(filter)) {
		return actual === filter
	}
	return Object.entries(filter).every(([operator, expected]) => {
		switch (operator) {
		case 'empty':
			return isEmpty(actual) === expected
		case 'in':
			return !isEmpty(actual) && expected.includes(actual)
		case 'gte':
			return !isEmpty(actual) && Date.parse(actual) >= Date.parse(expected)
		case 'lt':
			return !isEmpty(actual) && Date.parse(actual) < Date.parse(expected)
		default:
			throw new Error('operator not covered by this evaluator: ' + operator)
		}
	})
}

/**
 * The count one template section gives over the fixture.
 *
 * @param {string} key The section key.
 * @param {object} fixture Objects per schema slug.
 * @param {object} params The bound parameters.
 * @return {number} The count.
 */
function sectionCount(key, fixture, params) {
	const section = template.sections.find((candidate) => candidate.key === key)
	const filters = bind(section.filters || {}, params)
	return (fixture[section.schema] || []).filter((object) =>
		Object.entries(filters).every(([field, filter]) => passes(object[field], filter)),
	).length
}

const today = '2026-12-29T00:00:00Z'
const now = Date.parse(today)

const fixture = {
	decision: [
		{ id: 'd1', outcome: null },
		{ id: 'd2', outcome: '' },
		{ id: 'd3' },
		{ id: 'd4', outcome: 'adopted' },
		{ id: 'd5', outcome: 'rejected' },
	],
	meeting: [
		{ id: 'm1', scheduledDate: '2026-12-30T10:00:00Z' },
		{ id: 'm2', scheduledDate: '2027-01-15T19:30:00Z' },
		{ id: 'm3', scheduledDate: '2026-12-01T10:00:00Z' },
		{ id: 'm4', scheduledDate: null },
		{ id: 'm5', scheduledDate: today },
	],
	'action-item': [
		{ id: 'a1', taskStatus: 'open', dueDate: '2026-12-01' },
		{ id: 'a2', taskStatus: 'in-progress', dueDate: '2026-11-15' },
		{ id: 'a3', taskStatus: 'overdue', dueDate: '2026-10-01' },
		{ id: 'a4', taskStatus: 'completed', dueDate: '2026-10-01' },
		{ id: 'a5', taskStatus: 'open', dueDate: '2027-02-01' },
		{ id: 'a6', taskStatus: 'open', dueDate: null },
	],
}

describe('the meeting-kpis template', () => {
	it('ships in the register with a required today parameter', () => {
		expect(template).toBeDefined()
		expect(template['@self']).toEqual({ register: 'report-templates', schema: 'report-templates', slug: 'meeting-kpis' })
		expect(template.parameters).toEqual([{ name: 'today', type: 'date', required: true }])
	})

	it('counts active decisions as the old helper does', () => {
		expect(sectionCount('active-decisions', fixture, { today })).toBe(activeDecisionCount(fixture.decision))
		expect(activeDecisionCount(fixture.decision)).toBe(3)
	})

	it('counts upcoming meetings as the old helper does', () => {
		expect(sectionCount('upcoming-meetings', fixture, { today })).toBe(upcomingMeetings(fixture.meeting, now).length)
		expect(upcomingMeetings(fixture.meeting, now)).toHaveLength(3)
	})

	it('counts overdue actions as the old helper does', () => {
		expect(sectionCount('overdue-actions', fixture, { today })).toBe(overdueActions(fixture['action-item'], now).length)
		expect(overdueActions(fixture['action-item'], now)).toHaveLength(3)
	})

	it('leaves out an action item without a status, the one deliberate difference', () => {
		const withoutStatus = { 'action-item': [{ id: 'a7', dueDate: '2026-12-01' }] }

		expect(overdueActions(withoutStatus['action-item'], now)).toHaveLength(1)
		expect(sectionCount('overdue-actions', withoutStatus, { today })).toBe(0)
	})

	it('counts overdue reviews as the old helper does, by the section\'s condition', () => {
		const section = template.sections.find((candidate) => candidate.key === 'overdue-reviews')
		const cutoffHours = 8760
		expect(section).toMatchObject({ type: 'metric', schema: 'ancillary-position', filters: { lifecycle: { in: OPEN_STATES } } })
		expect(section.condition).toBe(
			'(reviewedAt IS NULL AND declaredAt IS NULL) OR reviewedAt < NOW - ' + cutoffHours + 'h OR (reviewedAt IS NULL AND declaredAt < NOW - ' + cutoffHours + 'h)',
		)

		// The condition above, read as the engine reads it: an empty side compares false.
		const cutoff = now - cutoffHours * 3600 * 1000
		const before = (value) => !isEmpty(value) && Date.parse(value) < cutoff
		const meets = (p) => (isEmpty(p.reviewedAt) && isEmpty(p.declaredAt)) || before(p.reviewedAt) || (isEmpty(p.reviewedAt) && before(p.declaredAt))
		const positions = [
			{ id: 'p1', lifecycle: 'public', reviewedAt: '2025-06-01', declaredAt: '2024-01-01' },
			{ id: 'p2', lifecycle: 'public', reviewedAt: '2026-06-01', declaredAt: '2024-01-01' },
			{ id: 'p3', lifecycle: 'reported', reviewedAt: null, declaredAt: '2025-03-01' },
			{ id: 'p4', lifecycle: 'internal', reviewedAt: null, declaredAt: '2026-09-01' },
			{ id: 'p5', lifecycle: 'internal' },
			{ id: 'p6', lifecycle: 'ended', reviewedAt: '2020-01-01' },
		]
		const counted = positions.filter((p) => passes(p.lifecycle, section.filters.lifecycle) && meets(p)).map((p) => p.id)

		expect(counted).toEqual(positions.filter((p) => isReviewOverdue(p, now)).map((p) => p.id))
		expect(counted).toEqual(['p1', 'p3', 'p5'])
	})
	it('counts the reader\'s pending votes as the old helper does, by the section\'s condition', () => {
		const section = template.sections.find((candidate) => candidate.key === 'pending-votes')
		expect(section).toMatchObject({ type: 'metric', schema: 'voting-round' })
		expect(section.condition).toBe(
			'openedAt IS NOT NULL AND closedAt IS NULL AND NOT EXISTS vote(votingRound = id AND participant.nextcloudUserId = ME)',
		)

		const participants = [
			{ id: 'pa-marleen', nextcloudUserId: 'marleen' },
			{ id: 'pa-ruben', nextcloudUserId: 'ruben' },
		]
		const rounds = [
			{ id: 'r1', openedAt: '2026-12-20T10:00:00Z', closedAt: null },
			{ id: 'r2', openedAt: '2026-12-21T10:00:00Z' },
			{ id: 'r3', openedAt: '2026-12-22T10:00:00Z', closedAt: '2026-12-23T10:00:00Z' },
			{ id: 'r4', openedAt: null },
			{ id: 'r5', openedAt: '2026-12-24T10:00:00Z' },
		]
		const votes = [
			{ id: 'v1', votingRound: 'r1', participant: 'pa-marleen' },
			{ id: 'v2', votingRound: 'r2', participant: 'pa-ruben' },
			{ id: 'v3', votingRound: 'r3', participant: 'pa-marleen' },
		]

		// The condition above, read as the engine reads it for the reader ME.
		const participantOf = (id) => participants.find((p) => p.id === id)
		const counted = (reader) => rounds
			.filter((r) => !isEmpty(r.openedAt) && isEmpty(r.closedAt))
			.filter((r) => !votes.some((v) => v.votingRound === r.id && participantOf(v.participant)?.nextcloudUserId === reader))
			.map((r) => r.id)
		const old = (reader) => {
			const participant = participants.find((p) => p.nextcloudUserId === reader)
			return pendingVotingRounds(rounds.filter(isOpenVotingRound), votes, participant ? participant.id : null).map((r) => r.id)
		}

		expect(counted('marleen')).toEqual(old('marleen'))
		expect(counted('marleen')).toEqual(['r2', 'r5'])
		expect(counted('ruben')).toEqual(old('ruben'))
		expect(counted('ruben')).toEqual(['r1', 'r5'])
	})

	it('counts every open round for a reader without a participant, a deliberate difference', () => {
		const rounds = [{ id: 'r1', openedAt: '2026-12-20T10:00:00Z' }, { id: 'r2', openedAt: '2026-12-21T10:00:00Z' }]

		// The engine: a reader with no participant has voted in no round.
		expect(rounds.filter((r) => !isEmpty(r.openedAt) && isEmpty(r.closedAt))).toHaveLength(2)
		// The widget: no participant record is no voting member, so nothing is pending.
		expect(pendingVotingRounds(rounds.filter(isOpenVotingRound), [], null)).toHaveLength(0)
	})
})
