// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A disputed round shows the recount's warning banner with the counts that
// moved (vote-review-and-recount, REQ-VRR-002).
//
// @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-002-discrepancy-sets-votinground-result-to-disputed-and-creates-a-comparison-note

import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { isDisputed, recountRows } from '../../src/utils/recountNote.js'

const here = dirname(fileURLToPath(import.meta.url))

describe('isDisputed', () => {
	it('is true only for a round whose result is disputed', () => {
		expect(isDisputed({ result: 'disputed' })).toBe(true)
		expect(isDisputed({ result: 'adopted' })).toBe(false)
		expect(isDisputed(null)).toBe(false)
	})
})

describe('recountRows', () => {
	it('lists the counts the recount moved, with both values', () => {
		const note = JSON.stringify({
			title: 'Hertelverzoek',
			originalFor: 16,
			recountFor: 17,
			originalAgainst: 16,
			recountAgainst: 15,
			originalAbstain: 0,
			recountAbstain: 0,
		})

		expect(recountRows(note)).toEqual([
			{ key: 'For', original: 16, recount: 17 },
			{ key: 'Against', original: 16, recount: 15 },
		])
	})

	it('gives no rows for a missing, malformed or count-less note', () => {
		expect(recountRows(undefined)).toEqual([])
		expect(recountRows('not json')).toEqual([])
		expect(recountRows('{"title":"Hertelverzoek","message":"geen afwijking"}')).toEqual([])
	})
})

describe('the voting round panel', () => {
	it('mounts the banner for a disputed round', () => {
		const panel = readFileSync(resolve(here, '../../src/components/VotingRoundPanel.vue'), 'utf8')

		expect(panel).toContain('<VotingRecountBanner v-if="isDisputed(currentRound)" :round="currentRound" />')
		expect(panel).toContain('VotingRecountBanner,')
	})
})
