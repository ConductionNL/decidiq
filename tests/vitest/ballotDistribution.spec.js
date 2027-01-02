/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The ballot distribution of an open round: the two endpoint paths, the
 * reading of the server's counts and the cooldown of the reminder button.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	cooldownSecondsLeft,
	distributionPath,
	readDistribution,
	REMIND_COOLDOWN_SECONDS,
	remindPath,
	showsSecretRoundNotice,
} from '../../src/utils/ballotDistribution.js'

describe('the ballot distribution of an open round', () => {
	it('reads the distribution and the reminder at the round routes', () => {
		expect(distributionPath('r-1')).toBe(
			'/apps/decidiq/api/voting-rounds/r-1/distribution',
		)
		expect(remindPath('r-1')).toBe('/apps/decidiq/api/voting-rounds/r-1/remind')
		expect(distributionPath('a/b')).toBe(
			'/apps/decidiq/api/voting-rounds/a%2Fb/distribution',
		)
	})

	it('keeps only the invited and voted counts of the answer (REQ-RBD-002)', () => {
		expect(
			readDistribution({
				invited: 30,
				voted: 12,
				voter: 'alice',
				votesFor: 9,
			}),
		).toEqual({ invited: 30, voted: 12 })
	})

	it('reads nothing from an answer that is not two whole counts', () => {
		expect(readDistribution(null)).toBeNull()
		expect(readDistribution({})).toBeNull()
		expect(readDistribution({ invited: '30', voted: 12 })).toBeNull()
		expect(readDistribution({ invited: 30, voted: -1 })).toBeNull()
		expect(readDistribution({ invited: 2.5, voted: 1 })).toBeNull()
	})

	it('locks the reminder button for 60 seconds and counts down (REQ-RBD-003)', () => {
		const sentAt = 1_000_000
		const disabledUntil = sentAt + REMIND_COOLDOWN_SECONDS * 1000

		expect(REMIND_COOLDOWN_SECONDS).toBe(60)
		expect(cooldownSecondsLeft(disabledUntil, sentAt)).toBe(60)
		expect(cooldownSecondsLeft(disabledUntil, sentAt + 59_500)).toBe(1)
		expect(cooldownSecondsLeft(disabledUntil, sentAt + 60_000)).toBe(0)
		expect(cooldownSecondsLeft(0, sentAt)).toBe(0)
	})

	it('tells the chair of a secret round that the reminder also reaches members who voted', () => {
		expect(showsSecretRoundNotice(true, true)).toBe(true)
		expect(showsSecretRoundNotice(true, false)).toBe(false)
		expect(showsSecretRoundNotice(false, true)).toBe(false)
		expect(showsSecretRoundNotice(true, undefined)).toBe(false)
	})
})
