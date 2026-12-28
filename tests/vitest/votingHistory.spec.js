// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The helpers of a member's voting history page: endpoints, participation
 * line, donut segments and the 25-row pages.
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
import { describe, expect, it } from 'vitest'
import {
	donutSegments,
	historyUrl,
	PAGE_SIZE,
	pageCount,
	pageOf,
	participationLine,
	statsUrl,
} from '../../src/utils/votingHistory.js'

describe('votingHistory', () => {
	it('names the history and stats endpoints with the body and format', () => {
		expect(historyUrl('p 1', 'gb/1', 'csv')).toBe(
			'/apps/decidiq/api/voting-behaviour/p%201/history?governanceBodyId=gb%2F1&format=csv',
		)
		expect(historyUrl('p1', 'gb1')).toContain('&format=json')
		expect(statsUrl('p1', 'gb1')).toBe(
			'/apps/decidiq/api/voting-behaviour/p1?governanceBodyId=gb1',
		)
	})

	it('writes participation as 38/40 (95%)', () => {
		expect(
			participationLine({
				participated: 38,
				totalRounds: 40,
				participationRate: 95,
			}),
		).toBe('38/40 (95%)')
	})

	it('gives the donut three segments with percentages of the votes cast', () => {
		expect(
			donutSegments({ votesFor: 24, votesAgainst: 10, votesAbstain: 4 }),
		).toEqual([
			{ key: 'for', count: 24, percent: 63 },
			{ key: 'against', count: 10, percent: 26 },
			{ key: 'abstain', count: 4, percent: 11 },
		])
	})

	it('gives every donut segment 0% when no vote was cast', () => {
		const segments = donutSegments({
			votesFor: 0,
			votesAgainst: 0,
			votesAbstain: 0,
		})
		expect(segments.map((s) => s.percent)).toEqual([0, 0, 0])
	})

	it('pages 40 rounds as 25 rows and then 15', () => {
		const rows = Array.from({ length: 40 }, (_, i) => ({ id: i }))
		expect(PAGE_SIZE).toBe(25)
		expect(pageOf(rows, 1)).toHaveLength(25)
		expect(pageOf(rows, 2)).toHaveLength(15)
		expect(pageOf(rows, 2)[0]).toEqual({ id: 25 })
		expect(pageCount(40)).toBe(2)
		expect(pageCount(0)).toBe(1)
	})
})
