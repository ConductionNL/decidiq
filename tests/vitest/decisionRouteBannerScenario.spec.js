/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The route tab's effective-status banner: a decision superseded by a decided
 * decision reports it and names that decision, while its own lifecycle stays.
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
function tab(decision, stages, candidates = []) {
	const store = () => ({
		async fetchObject() {
			return decision
		},
		async fetchCollection(schema) {
			return schema === 'decision-stage'
				? stages
				: schema === 'decision'
					? candidates
					: []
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

describe('decision-route: the effective-status banner', () => {
	it('scenario: a superseded decision names the decision that replaced it and keeps its lifecycle badge', async () => {
		const { vm } = tab(
			{ id: 'd-1', lifecycle: 'decided' },
			[],
			[
				{
					id: 'd-2',
					title: 'New budget',
					lifecycle: 'decided',
					supersedes: ['d-1'],
				},
			],
		)
		await vm.refresh()

		expect(vm.effectiveStatus).toBe('superseded')
		expect(vm.effectingDecision.id).toBe('d-2')
		expect(vm.lifecycle).toBe('decided')
	})

	it('scenario: a decision nobody replaced shows no banner', async () => {
		const { vm } = tab({ id: 'd-1', lifecycle: 'decided' }, [], [])
		await vm.refresh()

		expect(vm.effectingDecision).toBeNull()
	})
})
