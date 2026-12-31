// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The current stage of a decision's route, as the route tab derives it.
 *
 * `Decision.currentStage` is not materialised (x-decidesk-currentStage-note
 * in lib/Settings/decidesk_register.json: OpenRegister's evaluator has no
 * relation operator), so the first unresolved stage is derived where the
 * route is read: routeFromFlowRun, which DecisionRouteTab calls for every
 * route sent as a flow.
 *
 * @spec openspec/specs/decision-route/spec.md#requirement-declarative-route-progress-and-currentstage
 */
import { describe, expect, it } from 'vitest'
import { routeFromFlowRun } from '../../src/utils/routeFromFlowRun.js'

const route = {
	id: 'route-begroting',
	steps: [
		{
			order: 1,
			stageType: 'preparatory',
			actorType: 'body',
			actor: 'college',
			label: 'College',
		},
		{
			order: 2,
			stageType: 'advisory',
			actorType: 'body',
			actor: 'auditcommissie',
			label: 'Auditcommissie',
		},
		{
			order: 3,
			stageType: 'decisive',
			actorType: 'body',
			actor: 'gemeenteraad',
			label: 'Gemeenteraad',
		},
	],
}

function task(node, state, created) {
	return {
		uuid: `t-${node}-${created}`,
		state,
		metadata: { flowNode: node },
		created,
		completedAt: state === 'active' ? undefined : created,
		outcome: state === 'completed' ? 'adopted' : undefined,
	}
}

describe('decision-route: currentStage', () => {
	it('scenario: currentStage points at the first unresolved stage (1 and 2 decided, 3 active)', () => {
		const { stages, current, decided } = routeFromFlowRun(route, [
			task('step-1-1', 'completed', '2026-10-01T09:00:00Z'),
			task('step-2-1', 'completed', '2026-10-02T09:00:00Z'),
			task('step-3-1', 'active', '2026-10-03T09:00:00Z'),
		])

		expect(stages.map((s) => s.status)).toEqual(['decided', 'decided', 'active'])
		expect(current).toBe('step-3-1')
		expect(stages[2]).toMatchObject({
			id: 'step-3-1',
			sequence: 3,
			label: 'Gemeenteraad',
		})
		expect(decided).toBe(2)
	})

	it('scenario: routeComplete when all stages are resolved; currentStage is null', () => {
		const { stages, current, decided } = routeFromFlowRun(route, [
			task('step-1-1', 'completed', '2026-10-01T09:00:00Z'),
			task('step-2-1', 'terminated', '2026-10-02T09:00:00Z'),
			task('step-3-1', 'completed', '2026-10-03T09:00:00Z'),
		])

		expect(stages.every((s) => s.status === 'decided')).toBe(true)
		expect(current).toBeNull()
		expect(decided).toBe(3)
	})
})
