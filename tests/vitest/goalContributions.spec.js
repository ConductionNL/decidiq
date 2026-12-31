/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The reads behind a goal page: what points at a goal, its sub-goals and the
 * goal itself. A failed read leaves its list empty and never fails the page.
 *
 * @spec openspec/specs/organisation-goals/spec.md
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

import {
	fetchContributions,
	fetchGoal,
	fetchObjects,
	fetchSubgoals,
	READ_LIMIT,
} from '../../src/services/goalContributions.js'
import { CONTRIBUTION_KINDS } from '../../src/utils/goalPage.js'

beforeEach(() => {
	axios.get.mockReset()
})

describe('fetchObjects', () => {
	it('asks one schema for the objects matching a filter, with the page size as _limit', async () => {
		axios.get.mockResolvedValue({ data: { results: [{ id: 'a' }] } })

		const objects = await fetchObjects('decidiq', 'action-item', { goal: 'g-1' })

		expect(objects).toEqual([{ id: 'a' }])
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/decidiq/action-item',
			{ params: { goal: 'g-1', _limit: READ_LIMIT } },
		)
	})

	it('reads a bare array, and an empty list for any other shape', async () => {
		axios.get.mockResolvedValueOnce({ data: [{ id: 'b' }] })
		expect(await fetchObjects('decidiq', 'goal', {})).toEqual([{ id: 'b' }])

		axios.get.mockResolvedValueOnce({ data: { total: 0 } })
		expect(await fetchObjects('decidiq', 'goal', {})).toEqual([])
	})
})

describe('fetchContributions', () => {
	it('reads every kind that names the goal and sorts the answers by kind', async () => {
		axios.get.mockImplementation(async (url) => ({
			data: { results: [{ id: url }] },
		}))

		const byKind = await fetchContributions('g-1')

		expect(Object.keys(byKind)).toEqual(CONTRIBUTION_KINDS.map((k) => k.kind))
		expect(axios.get).toHaveBeenCalledTimes(CONTRIBUTION_KINDS.length)
		for (const kind of CONTRIBUTION_KINDS) {
			expect(byKind[kind.kind]).toEqual([
				{ id: `/apps/openregister/api/objects/decidiq/${kind.schema}` },
			])
		}
		for (const [, options] of axios.get.mock.calls) {
			expect(options.params.goal).toBe('g-1')
		}
	})

	it('leaves a kind whose read fails empty and keeps the others', async () => {
		axios.get.mockImplementation(async (url) => {
			if (url.endsWith('/governance-commitment')) {
				throw new Error('boom')
			}
			return { data: [{ id: 'x' }] }
		})

		const byKind = await fetchContributions('g-1', 'other')

		expect(byKind.commitment).toEqual([])
		expect(byKind['action-item']).toEqual([{ id: 'x' }])
		expect(axios.get.mock.calls[0][0]).toContain('/other/')
	})
})

describe('fetchSubgoals', () => {
	it('reads the goals whose parentGoal is the goal', async () => {
		axios.get.mockResolvedValue({ data: { results: [{ id: 'child' }] } })

		expect(await fetchSubgoals('g-1')).toEqual([{ id: 'child' }])
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/decidiq/goal',
			{ params: { parentGoal: 'g-1', _limit: READ_LIMIT } },
		)
	})

	it('is empty when the read fails', async () => {
		axios.get.mockRejectedValue(new Error('offline'))

		expect(await fetchSubgoals('g-1')).toEqual([])
	})
})

describe('fetchGoal', () => {
	it('reads one goal by its id', async () => {
		axios.get.mockResolvedValue({ data: { id: 'g 1', title: 'Houses' } })

		expect(await fetchGoal('g 1')).toEqual({ id: 'g 1', title: 'Houses' })
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/decidiq/goal/g%201',
		)
	})

	it('is null when the answer is not an object or the read fails', async () => {
		axios.get.mockResolvedValueOnce({ data: 'nope' })
		expect(await fetchGoal('g-1')).toBeNull()

		axios.get.mockResolvedValueOnce({ data: null })
		expect(await fetchGoal('g-1')).toBeNull()

		axios.get.mockRejectedValueOnce(new Error('404'))
		expect(await fetchGoal('g-1')).toBeNull()
	})
})
