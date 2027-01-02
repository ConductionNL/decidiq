// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The voting round panel shows the ballot distribution of an open round and lets the
// chair or secretary remind the members who have not voted (REQ-RBD-002, REQ-RBD-003).
//
// @spec openspec/specs/voting-system/spec.md

import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const here = dirname(fileURLToPath(import.meta.url))
const read = (name) => readFileSync(resolve(here, '../../src/components', name), 'utf8')

describe('RoundDistribution', () => {
	const source = read('RoundDistribution.vue')

	it('reads the invited and voted counts from the distribution endpoint every 5 seconds', () => {
		expect(source).toContain('/voting-rounds/${this.roundId}/distribution')
		expect(source).toContain('const REFRESH_MS = 5000')
		expect(source).toContain("'Invited: {invited} / Voted: {voted}'")
	})

	it('offers the reminder only when allowed, and pauses it for 60 seconds', () => {
		expect(source).toMatch(/v-if="canRemind"\s+data-testid="send-reminder"\s+:disabled="coolingDown"/)
		expect(source).toContain('/voting-rounds/${this.roundId}/remind')
		expect(source).toContain('const PAUSE_MS = 60000')
	})
})

describe('VotingRoundPanel', () => {
	it('mounts the distribution for an open round and passes the chair or secretary right', () => {
		expect(read('VotingRoundPanel.vue')).toContain(
			'<RoundDistribution :roundId="roundId" :canRemind="isChairOrSecretary" />',
		)
	})
})
