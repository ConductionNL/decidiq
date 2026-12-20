// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The route tab names who decides a flow-run step, by display name.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-007-the-route-tab-reads-the-flow-run
 */
import { describe, expect, it } from 'vitest'
import {
	makerIds,
	routeFromFlowRun,
	withMakerNames,
} from '../../src/utils/routeFromFlowRun.js'

const route = {
	id: 'route-mvz',
	steps: [
		{
			order: 1,
			stageType: 'advisory',
			actorType: 'person',
			actor: 'daan.mulder',
			label: 'Juridisch advies',
		},
		{
			order: 2,
			stageType: 'decisive',
			actorType: 'person',
			actor: 'hans.koster',
			label: 'Vaststelling door het afdelingshoofd',
		},
		{
			order: 3,
			stageType: 'ratifying',
			actorType: 'body',
			actor: 'body-1',
			label: 'Bekrachtiging',
		},
	],
}

describe('withMakerNames', () => {
	const { stages } = routeFromFlowRun(route, [])

	it('asks for the people the person steps name, once each', () => {
		expect(makerIds([...stages, ...stages])).toEqual([
			'daan.mulder',
			'hans.koster',
		])
	})

	it('names each person step by display name, and leaves a body step alone', () => {
		const rows = withMakerNames(stages, {
			'daan.mulder': 'Daan Mulder',
			'hans.koster': 'Hans Koster',
		})
		expect(rows[0].assignedPerson).toEqual({
			id: 'daan.mulder',
			name: 'Daan Mulder',
		})
		expect(rows[1].assignedPerson).toEqual({
			id: 'hans.koster',
			name: 'Hans Koster',
		})
		expect(rows[2].assignedPerson).toBeUndefined()
	})

	it('falls back to the user id when the name could not be read', () => {
		expect(withMakerNames(stages, {})[0].assignedPerson).toEqual({
			id: 'daan.mulder',
			name: 'daan.mulder',
		})
	})
})
