/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for the catalog registration of decidiq's detail-page widgets
 * (src/components/widgets/registerDetailWidgets.js): which widget keys are
 * registered and that the timeline and header widgets draw their own title.
 *
 * @spec openspec/changes/archive/2026-08-19-register-detail-optimisation/tasks.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const registered = vi.hoisted(() => [])

vi.mock('@conduction/nextcloud-vue', () => ({
	registerDashboardWidget: (key, definition) => registered.push([key, definition]),
}))
vi.mock(
	'../../src/components/widgets/ConfidentialityStatusTimelineWidget.vue',
	() => ({ default: { name: 'status-timeline' } }),
)
vi.mock('../../src/components/widgets/DelegationChainWidget.vue', () => ({
	default: { name: 'delegation' },
}))
vi.mock('../../src/components/widgets/RegisterVersionTimelineWidget.vue', () => ({
	default: { name: 'versions' },
}))
vi.mock('../../src/components/widgets/DetailSectionsWidget.vue', () => ({
	default: { name: 'sections' },
}))
vi.mock('../../src/components/widgets/ConfidentialityHeaderWidget.vue', () => ({
	default: { name: 'header' },
}))

import { registerDetailWidgets } from '../../src/components/widgets/registerDetailWidgets.js'

describe('registerDetailWidgets', () => {
	beforeEach(() => {
		registered.length = 0
	})

	it('registers the five detail-page widgets under their keys', async () => {
		await registerDetailWidgets()

		expect(registered.map(([key]) => key)).toEqual([
			'detail-sections',
			'version-timeline',
			'delegation-chain',
			'confidentiality-status-timeline',
			'confidentiality-header',
		])
	})

	it('lets the four display widgets draw their own title on the detail page', async () => {
		await registerDetailWidgets()

		const own = Object.fromEntries(registered.slice(1))
		for (const definition of Object.values(own)) {
			expect(definition.ownsTitle).toBe(true)
			expect(definition.surfaces).toEqual(['detail-page'])
			expect(definition.form).toBeNull()
			expect(definition.defaultContent).toEqual({})
		}
		expect(own['version-timeline'].icon).toBe('Timeline')
		expect(own['version-timeline'].renderer).toBeDefined()
		expect(own['delegation-chain'].icon).toBe('Sitemap')
		expect(own['confidentiality-header'].displayName).toBe(
			'Confidentiality steps',
		)
	})

	it('makes the sections widget a container without its own title flag', async () => {
		await registerDetailWidgets()

		const sections = registered[0][1]
		expect(sections.container).toBe(true)
		expect(sections.ownsTitle).toBeUndefined()
	})
})
