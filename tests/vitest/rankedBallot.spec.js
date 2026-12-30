// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

// Screens that list votes show a ranked ballot as its ordered options
// (issue #1419, REQ-RPB-002), and any other vote as before.
// @spec openspec/changes/archive/2026-11-24-voting-ranked-preference-ballot/specs/preferential-ballot/spec.md#requirement-req-rpb-002-screens-that-list-votes-show-a-ranked-ballot-as-its-ranking

import { describe, expect, it } from 'vitest'
import {
	rankedResultBadge,
	rankedResultRows,
	rankingText,
	withRankingText,
} from '../../src/utils/rankedBallot.js'

const round = {
	votingMethod: 'ranked-choice',
	options: [
		{ key: 'renoveren', label: 'Renovate the clubhouse' },
		{ key: 'nieuwbouw', label: 'Build a new clubhouse' },
		{ key: 'huren', label: 'Rent a hall' },
	],
}

describe('rankingText', () => {
	it('reads a ranked ballot as its ordered option labels', () => {
		const vote = {
			value: 'ranked',
			ranking: ['nieuwbouw', 'renoveren', 'huren'],
		}
		expect(rankingText(vote, round)).toBe(
			'1. Build a new clubhouse, 2. Renovate the clubhouse, 3. Rent a hall',
		)
	})

	it('leaves any other vote alone', () => {
		expect(rankingText({ value: 'for' }, round)).toBe('')
		expect(withRankingText([{ value: 'for' }], round)).toEqual([
			{ value: 'for' },
		])
	})

	it('falls back to the key when the round has no label for it', () => {
		expect(rankingText({ value: 'ranked', ranking: ['x'] }, {})).toBe('1. x')
	})
})

describe('ranked results table', () => {
	const closed = {
		result: 'adopted',
		winningOption: 'renoveren',
		rankingResult: [
			{ key: 'huren', label: 'Rent a hall', points: 1, rank: 3 },
			{
				key: 'renoveren',
				label: 'Renovate the clubhouse',
				points: 5,
				rank: 1,
			},
			{ key: 'nieuwbouw', label: 'Build a new clubhouse', points: 3, rank: 2 },
		],
	}

	it('orders the rows by rank, whatever order they are stored in', () => {
		expect(rankedResultRows(closed).map((row) => [row.key, row.points])).toEqual(
			[
				['renoveren', 5],
				['nieuwbouw', 3],
				['huren', 1],
			],
		)
	})

	it('gives only the winner of an adopted round the elected badge', () => {
		const badges = rankedResultRows(closed).map((row) =>
			rankedResultBadge(closed, row),
		)
		expect(badges).toEqual(['elected', '', ''])
	})

	it('gives every option sharing first place the tied badge', () => {
		const tied = {
			result: 'tied',
			winningOption: '',
			rankingResult: [
				{ key: 'renoveren', points: 3, rank: 1 },
				{ key: 'nieuwbouw', points: 3, rank: 1 },
				{ key: 'huren', points: 0, rank: 3 },
			],
		}
		expect(
			rankedResultRows(tied).map((row) => rankedResultBadge(tied, row)),
		).toEqual(['tied', 'tied', ''])
	})

	it('shows points only and no badge when the round has no ranking yet', () => {
		expect(rankedResultRows({})).toEqual([])
		expect(rankedResultBadge({ result: 'invalid' }, { key: 'a', rank: 1 })).toBe(
			'',
		)
	})
})
