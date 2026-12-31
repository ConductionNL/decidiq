/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the decisions leaf reports to a "linked" card: a count and a row per
 * decision linking to it in decidiq.
 *
 * @spec openspec/specs/leaves-linked-card/spec.md#requirement-the-decision-leaves-report-a-summary-to-the-linked-card
 */

import * as path from 'path'
import { describe, expect, it, vi } from 'vitest'
import { loadSfcScript } from './helpers/sfcScript.js'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text) => text,
	translatePlural: (_app, singular) => singular,
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url) => url,
	generateOcsUrl: (url) => url,
}))

import { hostDecisionsMixin } from '../../src/integrations/hostDecisions.js'
import { leafSummary } from '../../src/integrations/leafReport.js'

const widget = loadSfcScript(
	path.resolve(__dirname, '../../src/integrations/CnDecisionsWidget.vue'),
	{
		'@conduction/nextcloud-vue': {},
		'@nextcloud/l10n': { translate: (_app, text) => text },
		'@nextcloud/vue': {},
		'vue-material-design-icons/Gavel.vue': { default: {} },
		'vue-material-design-icons/OpenInNew.vue': { default: {} },
		'vue-material-design-icons/Plus.vue': { default: {} },
		'./decisionLink.js': {},
		'./hostDecisions.js': { hostDecisionsMixin },
		'./hostProposalCreate.js': { hostProposalMixin: {} },
		'./hostWording.js': {},
		'./leafReport.js': { leafReportMixin: {} },
	},
)

/**
 * A decisions leaf instance holding the given decisions.
 *
 * @param {Array<object>} decisions The linked decisions.
 * @return {object} The instance stand-in.
 */
function leafWith(decisions) {
	const vm = { decisions, emptyLabel: 'No decisions' }
	for (const [name, fn] of Object.entries(hostDecisionsMixin.methods)) {
		vm[name] = fn.bind(vm)
	}
	for (const [name, fn] of Object.entries(hostDecisionsMixin.computed)) {
		Object.defineProperty(vm, name, { get: () => fn.call(vm) })
	}
	return vm
}

describe('leaves-linked-card: the decisions leaf summary', () => {
	it('scenario: a case with two decisions (count 2 and a row per decision linking to it in decidiq)', () => {
		const vm = leafWith([
			{ id: 'd-1', title: 'Woo-besluit' },
			{ id: 'd-2', title: 'Verordening' },
		])

		const report = widget.computed.leafReport.call(vm)
		const summary = leafSummary({ ...report, loading: false, error: '' })

		expect(summary.count).toBe(2)
		expect(summary.rows).toEqual([
			{
				label: 'Woo-besluit',
				href: '/apps/decidiq/decisions/d-1',
				icon: 'Gavel',
			},
			{
				label: 'Verordening',
				href: '/apps/decidiq/decisions/d-2',
				icon: 'Gavel',
			},
		])
	})
})
