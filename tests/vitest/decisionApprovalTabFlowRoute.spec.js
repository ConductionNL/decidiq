// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The decision's approval tab leaves the ad-hoc chain out while the decision
 * runs a route on the flow engine, whose progress the Route timeline shows.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-007-the-route-tab-reads-the-flow-run
 */
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

const FILE = path.resolve(
	__dirname,
	'../../src/components/tabs/DecisionApprovalTab.vue',
)

function tab(decision) {
	const component = loadSfcScript(FILE, {
		'@nextcloud/vue': { NcButton: {} },
		'../../dialogs/SendForApprovalDialog.vue': { default: {} },
		'../../integrations/CnApprovalChainWidget.vue': { default: {} },
		'../../utils/riskAssessment.js': { riskSummary: () => null },
		'./useRelationStore.js': {
			ensureRelationType: () => ({
				async fetchObject() {
					if (decision instanceof Error) throw decision
					return decision
				},
			}),
		},
	})
	return instanceOf(component, { objectId: 'd-1' })
}

describe('DecisionApprovalTab on a flow route', () => {
	it('knows a decision sent on the flow engine', async () => {
		const vm = tab({ id: 'd-1', approvalEngine: 'flow', approvalRun: 'run-1' })
		await vm.loadRisk()
		expect(vm.onFlowRoute).toBe(true)
	})

	it('keeps the chain for a decision without a flow run', async () => {
		for (const decision of [
			{ id: 'd-1' },
			{ id: 'd-1', approvalEngine: 'flow' },
			new Error('404'),
		]) {
			const vm = tab(decision)
			await vm.loadRisk()
			expect(vm.onFlowRoute).toBe(false)
		}
	})
})
