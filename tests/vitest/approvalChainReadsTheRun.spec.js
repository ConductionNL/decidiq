/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The approval chain leaf and the route tab read a route sent as a flow from
 * its run (retire-the-stage-approval-engine 7.1): the run's steps are the rows,
 * stage rows of an earlier route are history, and acting on a run step
 * completes its task.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	completeStepTask,
	grantingOutcome,
	mayActOnBehalf,
	readRoute,
	routeFromSteps,
} from '../../src/integrations/approvalChainLink.js'
import { tasksFromSteps } from '../../src/utils/routeFromFlowRun.js'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		path.replace(/\{(\w+)\}/g, (match, key) => params[key] ?? match),
}))

const STEPS = [
	{
		task: 't0',
		run: 'run-0',
		sequence: 1,
		slot: 1,
		status: 'rejected',
		decidedBy: 'wouter',
		decidedAt: '2026-12-01T10:00:00Z',
	},
	{
		task: 't1',
		run: 'run-1',
		sequence: 1,
		slot: 1,
		status: 'returned',
		decidedBy: 'lisa',
		decidedAt: '2026-12-02T10:00:00Z',
	},
	{
		task: 't2',
		run: 'run-1',
		sequence: 1,
		slot: 1,
		status: 'approved',
		decidedBy: 'lisa',
		decidedAt: '2026-12-03T10:00:00Z',
	},
	{
		task: 't3',
		run: 'run-1',
		sequence: 2,
		slot: 1,
		status: 'active',
		assignedPerson: 'pieter',
	},
]

beforeEach(() => {
	axios.get.mockReset()
	axios.post.mockReset()
})

describe('routeFromSteps', () => {
	it('draws the newest run, its latest task per step, and every outcome as an action', () => {
		const { stages, actions } = routeFromSteps(STEPS)

		expect(stages.map((s) => [s.id, s.status, s.outcome])).toEqual([
			['t2', 'approved', 'approved'],
			['t3', 'active', ''],
		])
		expect(actions.map((a) => [a.step, a.action, a.actor])).toEqual([
			[1, 'rejected', 'wouter'],
			[1, 'returned', 'lisa'],
			[1, 'approved', 'lisa'],
		])
	})

	it('draws nothing without steps', () => {
		expect(routeFromSteps([])).toEqual({ stages: [], actions: [] })
		expect(routeFromSteps(null)).toEqual({ stages: [], actions: [] })
	})
})

describe('readRoute', () => {
	it('reads the run only when there is one, and keeps stage-row actions as history', async () => {
		axios.get.mockImplementation(async (url) => {
			if (url === '/apps/decidiq/api/approval-routes/steps')
				return { data: { steps: STEPS } }
			if (url.endsWith('/approval-action')) {
				return {
					data: {
						results: [
							{
								step: 1,
								action: 'approved',
								actor: 'old',
								recordedAt: '2026-11-01',
							},
						],
					},
				}
			}
			throw new Error(`unexpected ${url}`)
		})

		const route = await readRoute('doc-1', 'document')

		expect(route.engine).toBe('flow')
		expect(route.stages.map((s) => s.id)).toEqual(['t2', 't3'])
		expect(route.actions[0].actor).toBe('old')
		expect(
			axios.get.mock.calls.some(([url]) => url.endsWith('/decision-stage')),
		).toBe(false)
		expect(axios.get.mock.calls[0][1].params).toEqual({
			subject: 'doc-1',
			subjectSchema: 'document',
		})
	})

	it('reads the stage rows of a subject without a run', async () => {
		axios.get.mockImplementation(async (url) => {
			if (url === '/apps/decidiq/api/approval-routes/steps')
				return { data: { steps: [] } }
			if (url.endsWith('/decision-stage'))
				return {
					data: { results: [{ id: 's1', sequence: 1, status: 'active' }] },
				}
			return { data: { results: [] } }
		})

		const route = await readRoute('doc-1', 'document')

		expect(route.engine).toBe('stages')
		expect(route.stages.map((s) => s.id)).toEqual(['s1'])
	})
})

describe('acting on a run step', () => {
	it('completes the step task at OpenRegister with the verb and the reason', async () => {
		axios.post.mockResolvedValueOnce({
			data: { uuid: 't3', state: 'completed' },
		})

		await completeStepTask('t3', 'rejected', 'Bijlage ontbreekt')

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/flow-tasks/t3/complete',
			{ outcome: 'rejected', comment: 'Bijlage ontbreekt' },
		)
	})

	it('offers mandate signing on a run step too, through decidiq', () => {
		const stage = { status: 'active', assignedPerson: 'pieter', task: 't3' }

		expect(mayActOnBehalf(stage, 'lisa', [{ id: 'm1' }])).toBe(true)
		expect(mayActOnBehalf(stage, 'pieter', [{ id: 'm1' }])).toBe(false)
	})
})

describe('tasksFromSteps', () => {
	it('keeps one run and shapes its steps as the tasks routeFromFlowRun reads', () => {
		const tasks = tasksFromSteps(STEPS, 'run-1')

		expect(
			tasks.map((t) => [t.uuid, t.metadata.flowNode, t.state, t.outcome]),
		).toEqual([
			['t1', 'step-1-1', 'completed', 'returned'],
			['t2', 'step-1-1', 'completed', 'approved'],
			['t3', 'step-2-1', 'open', ''],
		])
		expect(
			tasksFromSteps(
				[{ task: 'x', run: 'r', sequence: 1, slot: 1, status: 'cancelled' }],
				'',
			)[0].state,
		).toBe('terminated')
	})
})

describe('the leaf names the host register', () => {
	it('sends it with a held route and with the steps read', async () => {
		const { holdRoute } =
			await import('../../src/integrations/approvalChainLink.js')
		axios.post.mockResolvedValueOnce({ data: { stages: [], run: 'run-9' } })
		axios.get.mockResolvedValueOnce({ data: { steps: [] } })

		await holdRoute({
			subject: 'doc-1',
			subjectSchema: 'document',
			subjectRegister: 'dossiq',
			actors: ['sanne'],
		})
		const { listRouteSteps } =
			await import('../../src/integrations/approvalChainLink.js')
		await listRouteSteps('doc-1', 'document', 'dossiq')

		expect(axios.post.mock.calls[0][1]).toMatchObject({
			subject: 'doc-1',
			subjectSchema: 'document',
			subjectRegister: 'dossiq',
		})
		expect(axios.get.mock.calls[0][1].params).toEqual({
			subject: 'doc-1',
			subjectSchema: 'document',
			subjectRegister: 'dossiq',
		})
	})
})

describe('grantingOutcome', () => {
	it('is the step task own granting verb', () => {
		expect(
			grantingOutcome({ outcomes: ['endorsed', 'rejected', 'returned'] }),
		).toBe('endorsed')
		expect(
			grantingOutcome({ outcomes: ['advised', 'rejected', 'returned'] }),
		).toBe('advised')
		expect(grantingOutcome({})).toBe('approved')
	})
})
