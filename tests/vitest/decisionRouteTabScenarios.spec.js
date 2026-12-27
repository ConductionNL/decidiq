/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The route tab's two display scenarios: a routed decision lists its stages
 * with the current one marked and a progress count, and a stageless decision
 * shows no stages so the template's empty state is the only thing rendered.
 *
 * @spec openspec/specs/decision-route/spec.md
 */

import * as path from 'path'
import { describe, expect, it } from 'vitest'
import {
	makerIds,
	routeFromFlowRun,
	tasksFromSteps,
	withMakerNames,
} from '../../src/utils/routeFromFlowRun.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

const FILE = path.resolve(
	__dirname,
	'../../src/components/tabs/DecisionRouteTab.vue',
)

/**
 * Build the tab over a store that answers one decision and its stages.
 *
 * @param {object} decision The decision.
 * @param {Array} stages The stage rows.
 * @return {object} The tab instance.
 */
function tab(decision, stages) {
	const store = () => ({
		async fetchObject() {
			return decision
		},
		async fetchCollection(schema) {
			return schema === 'decision-stage' ? stages : []
		},
	})
	const component = loadSfcScript(FILE, {
		'@conduction/nextcloud-vue': { CnNoteCard: {}, CnStatusBadge: {} },
		'@nextcloud/vue': { NcButton: {} },
		'./useRelationStore.js': { ensureRelationType: store },
		'@nextcloud/axios': {
			default: {
				async get() {
					return { data: { steps: [] } }
				},
			},
		},
		'@nextcloud/router': { generateUrl: (url) => url },
		'../../utils/routeFromFlowRun.js': {
			makerIds,
			routeFromFlowRun,
			tasksFromSteps,
			withMakerNames,
		},
		'../../integrations/decisionCard.js': {
			async userDisplayNames() {
				return {}
			},
		},
	})
	return { component, vm: instanceOf(component, { objectId: 'd-1' }) }
}

describe('decision-route: the route tab', () => {
	it('scenario: a routed decision lists its stages in sequence, marks the current one and counts the decided', async () => {
		const { component, vm } = tab(
			{ id: 'd-1', lifecycle: 'decided', currentStage: 's3' },
			[
				{ id: 's3', sequence: 3, status: 'active' },
				{ id: 's1', sequence: 1, status: 'decided', outcome: 'adopted' },
				{ id: 's2', sequence: 2, status: 'decided', outcome: 'adopted' },
			],
		)
		await vm.refresh()

		expect(vm.stages.map((s) => s.id)).toEqual(['s1', 's2', 's3'])
		expect(vm.stages.filter((s) => vm.isCurrent(s)).map((s) => s.id)).toEqual([
			's3',
		])
		expect(component.computed.decidedCount.call(vm)).toBe(2)
	})

	it('scenario: a stageless decision has no stages, so the empty state shows and no error occurs', async () => {
		const { component, vm } = tab({ id: 'd-1', lifecycle: 'draft' }, [])
		await vm.refresh()

		expect(vm.stages).toEqual([])
		expect(vm.error).toBeFalsy()
		expect(vm.loading).toBe(false)
	})
})
