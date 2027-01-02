/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The ballot distribution of an open round: the two endpoint paths, the
 * reading of the server's counts and the cooldown of the reminder button.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	cooldownSecondsLeft,
	distributionPath,
	fetchDistribution,
	openRoundId,
	participationOf,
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

describe('participationOf', () => {
	it('reads the live counts of an open round', () => {
		expect(
			participationOf({ closedAt: null, eligibleVoters: 30 }, { invited: 30, voted: 18 }),
		).toEqual({ voted: 18, invited: 30, closed: false })
	})

	it('is unknown for an open round whose counts are not read yet', () => {
		expect(participationOf({ closedAt: null }, null)).toBeNull()
	})

	it('reads the stored counts of a closed round', () => {
		const row = {
			closedAt: '2026-12-01T10:00:00Z',
			eligibleVoters: 30,
			votesFor: 20,
			votesAgainst: 7,
			votesAbstain: 3,
		}
		expect(participationOf(row, null)).toEqual({ voted: 30, invited: 30, closed: true })
	})

	it('ignores the live counts once a round is closed', () => {
		const row = { closedAt: '2026-12-01T10:00:00Z', eligibleVoters: 10, votesFor: 4 }
		expect(participationOf(row, { invited: 99, voted: 99 })).toEqual({
			voted: 4,
			invited: 10,
			closed: true,
		})
	})

	it('is unknown for a closed round without a number of eligible voters', () => {
		expect(participationOf({ closedAt: '2026-12-01T10:00:00Z', votesFor: 4 }, null)).toBeNull()
	})

	it('is unknown without a round', () => {
		expect(participationOf(null, null)).toBeNull()
	})
})

describe('openRoundId', () => {
	it('is the id of an open round', () => {
		expect(openRoundId({ id: 'r1', closedAt: null })).toBe('r1')
		expect(openRoundId({ '@self': { id: 'r2' } })).toBe('r2')
	})

	it('is null for a closed round, a round without an id or no round', () => {
		expect(openRoundId({ id: 'r1', closedAt: '2026-12-01T10:00:00Z' })).toBeNull()
		expect(openRoundId({})).toBeNull()
		expect(openRoundId(null)).toBeNull()
	})
})

describe('participationOf with a null number of eligible voters', () => {
	it('is unknown for a closed round whose eligibleVoters is null', () => {
		expect(participationOf({ closedAt: '2026-12-01T10:00:00Z', eligibleVoters: null }, null)).toBeNull()
	})
})

describe('fetchDistribution', () => {
	const generateUrl = (path) => '/index.php' + path

	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it('reads the counts of the round from the distribution endpoint', async () => {
		vi.stubGlobal('OC', { requestToken: 'tok' })
		const fetchMock = vi.fn().mockResolvedValue({
			ok: true,
			json: async () => ({ invited: 30, voted: 18 }),
		})
		vi.stubGlobal('fetch', fetchMock)
		await expect(fetchDistribution(generateUrl, 'r1')).resolves.toEqual({ invited: 30, voted: 18 })
		expect(fetchMock.mock.calls[0][0]).toBe(generateUrl(distributionPath('r1')))
		expect(fetchMock.mock.calls[0][1].headers.requesttoken).toBe('tok')
	})

	it('is null when the answer is not ok', async () => {
		vi.stubGlobal('OC', { requestToken: 'tok' })
		vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false }))
		await expect(fetchDistribution(generateUrl, 'r1')).resolves.toBeNull()
	})

	it('is null when the request fails', async () => {
		vi.stubGlobal('OC', { requestToken: 'tok' })
		vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('offline')))
		await expect(fetchDistribution(generateUrl, 'r1')).resolves.toBeNull()
	})
})
