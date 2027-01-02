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
const source = readFileSync(
	resolve(here, '../../src/components/VotingRoundPanel.vue'),
	'utf8',
)

describe('VotingRoundPanel ballot distribution', () => {
	it('reads the invited and voted counts from the distribution endpoint on every poll', () => {
		expect(source).toContain('/voting-rounds/${this.roundId}/distribution')
		expect(source).toMatch(/Promise\.all\(\[[^\]]*this\.loadDistribution\(\)/)
		expect(source).toContain("'Invited: {invited} / Voted: {voted}'")
	})

	it('offers the reminder to the chair or secretary only, and pauses it for 60 seconds', () => {
		expect(source).toMatch(
			/v-if="isChairOrSecretary"\s+data-testid="send-reminder"\s+:disabled="reminderCoolingDown"/,
		)
		expect(source).toContain('/voting-rounds/${this.roundId}/remind')
		expect(source).toMatch(/reminderCoolingDown = false\s*\}, 60000\)/)
	})
})
