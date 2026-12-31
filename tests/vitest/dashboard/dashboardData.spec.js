/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for the dashboardData service (src/services/dashboardData.js):
 * the centralised OpenRegister fetch helpers the dashboard widgets call. The
 * shared object store is mocked so we can assert each helper dispatches
 * fetchCollection with the correct logical type and filter params (REQ-006
 * data layer; Task 1).
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const fetchCollection = vi.fn()

vi.mock('../../../src/store/store.js', () => ({
	useObjectStore: () => ({ fetchCollection }),
}))

import {
	getActionItems,
	getAgendaItems,
	getDecisions,
	getGovernanceBodies,
	getMeetings,
	getMinutes,
	getMotions,
	getParticipants,
	getPendingVotingRounds,
	getVotes,
	getVotingRounds,
} from '../../../src/services/dashboardData.js'

beforeEach(() => {
	fetchCollection.mockReset()
	fetchCollection.mockResolvedValue([])
})

describe('dashboardData fetch helpers', () => {
	it('getAgendaItems fetches the agenda-item type with the given params', async () => {
		await getAgendaItems({ meeting: ['m-1', 'm-2'], _limit: 1000 })
		expect(fetchCollection).toHaveBeenCalledWith('agenda-item', {
			meeting: ['m-1', 'm-2'],
			_limit: 1000,
		})
	})

	it('getMeetings fetches the meeting type with the given params', async () => {
		await getMeetings({ lifecycle: 'scheduled' })
		expect(fetchCollection).toHaveBeenCalledWith('meeting', {
			lifecycle: 'scheduled',
		})
	})

	it('getVotingRounds fetches the voting-round type', async () => {
		await getVotingRounds({ lifecycle: 'open' })
		expect(fetchCollection).toHaveBeenCalledWith('voting-round', {
			lifecycle: 'open',
		})
	})

	it('getVotes fetches the vote type', async () => {
		await getVotes({ participant: 'p1' })
		expect(fetchCollection).toHaveBeenCalledWith('vote', { participant: 'p1' })
	})

	it('getActionItems fetches the action-item type', async () => {
		await getActionItems({
			assignee: 'avries',
			taskStatus: ['open', 'in-progress'],
		})
		expect(fetchCollection).toHaveBeenCalledWith('action-item', {
			assignee: 'avries',
			taskStatus: ['open', 'in-progress'],
		})
	})

	it('getMotions fetches the motion type', async () => {
		await getMotions({ lifecycle: ['submitted', 'voting'] })
		expect(fetchCollection).toHaveBeenCalledWith('motion', {
			lifecycle: ['submitted', 'voting'],
		})
	})

	it('getDecisions fetches the decision type', async () => {
		await getDecisions()
		expect(fetchCollection).toHaveBeenCalledWith('decision', {})
	})

	it('getParticipants fetches the participant type', async () => {
		await getParticipants()
		expect(fetchCollection).toHaveBeenCalledWith('participant', {})
	})

	it('getMinutes fetches the minutes type', async () => {
		await getMinutes({ lifecycle: 'review' })
		expect(fetchCollection).toHaveBeenCalledWith('minutes', {
			lifecycle: 'review',
		})
	})

	it('getGovernanceBodies fetches the governance-body type', async () => {
		await getGovernanceBodies()
		expect(fetchCollection).toHaveBeenCalledWith('governance-body', {})
	})

	it('defaults to an empty params object when none is given', async () => {
		await getMeetings()
		expect(fetchCollection).toHaveBeenCalledWith('meeting', {})
	})

	it('resolves to the store result array', async () => {
		fetchCollection.mockResolvedValue([{ id: 'm1' }])
		await expect(getMeetings()).resolves.toEqual([{ id: 'm1' }])
	})
})

describe('dashboardData shares reads in flight', () => {
	it('the KPI card and the list asking the same question send one request', async () => {
		fetchCollection.mockResolvedValue([{ id: 'm1' }])
		const [a, b] = await Promise.all([
			getMeetings({ lifecycle: 'scheduled' }),
			getMeetings({ lifecycle: 'scheduled' }),
		])
		expect(fetchCollection).toHaveBeenCalledTimes(1)
		expect(a).toEqual([{ id: 'm1' }])
		expect(b).toBe(a)
	})

	it('different params are different reads', async () => {
		await Promise.all([getMeetings({ lifecycle: 'scheduled' }), getMeetings()])
		expect(fetchCollection).toHaveBeenCalledTimes(2)
	})

	it('a settled read is not reused: the next call reads afresh', async () => {
		await getDecisions()
		await getDecisions()
		expect(fetchCollection).toHaveBeenCalledTimes(2)
	})

	it('a failed read is not kept', async () => {
		fetchCollection.mockRejectedValueOnce(new Error('boom'))
		await expect(getMotions()).rejects.toThrow('boom')
		fetchCollection.mockResolvedValueOnce([{ id: 'x' }])
		await expect(getMotions()).resolves.toEqual([{ id: 'x' }])
	})
})

describe('getPendingVotingRounds', () => {
	// @spec openspec/specs/dashboard/spec.md#scenario-count-open-voting-rounds-pending-users-vote
	it("reads only the user's participant and only their votes", async () => {
		fetchCollection.mockImplementation((type) =>
			Promise.resolve(
				{
					participant: [{ id: 'p1', nextcloudUserId: 'wouter' }],
					'voting-round': [
						{ id: 'r1', openedAt: '2026-12-01T10:00:00Z' },
						{ id: 'r2', openedAt: '2026-12-01T10:00:00Z' },
						{
							id: 'r3',
							openedAt: '2026-11-01T10:00:00Z',
							closedAt: '2026-11-02T10:00:00Z',
						},
						{ id: 'r4' },
					],
					vote: [{ participant: 'p1', votingRound: 'r1' }],
				}[type],
			),
		)
		const pending = await getPendingVotingRounds('wouter')
		// r1 voted in, r3 closed, r4 never opened.
		expect(pending).toEqual([{ id: 'r2', openedAt: '2026-12-01T10:00:00Z' }])
		expect(fetchCollection).toHaveBeenCalledWith('participant', {
			nextcloudUserId: 'wouter',
		})
		expect(fetchCollection).toHaveBeenCalledWith('voting-round', {})
		expect(fetchCollection).toHaveBeenCalledWith('vote', { participant: 'p1' })
	})

	// @spec openspec/specs/dashboard/spec.md#scenario-user-without-participant-record-sees-zero
	it('a user who is no voting member costs no vote read', async () => {
		fetchCollection.mockImplementation((type) =>
			Promise.resolve(
				type === 'voting-round'
					? [{ id: 'r1', openedAt: '2026-12-01T10:00:00Z' }]
					: [],
			),
		)
		expect(await getPendingVotingRounds('hans')).toEqual([])
		expect(fetchCollection).not.toHaveBeenCalledWith('vote', expect.anything())
	})

	it('two widgets asking at once share every read', async () => {
		fetchCollection.mockImplementation((type) =>
			Promise.resolve(
				{
					participant: [{ id: 'p1', nextcloudUserId: 'wouter' }],
					'voting-round': [{ id: 'r1', openedAt: '2026-12-01T10:00:00Z' }],
					vote: [],
				}[type],
			),
		)
		await Promise.all([
			getPendingVotingRounds('wouter'),
			getPendingVotingRounds('wouter'),
		])
		expect(fetchCollection).toHaveBeenCalledTimes(3)
	})

	it('no signed-in user reads nothing', async () => {
		expect(await getPendingVotingRounds(undefined)).toEqual([])
		expect(fetchCollection).not.toHaveBeenCalled()
	})
})
