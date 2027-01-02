/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The body page's governance configuration tab: it shows the body's
 * agendaSubmission and writtenRoundOpeners with their defaults, opens the
 * body's configuration, and sets one up with the defaults when the body has
 * none (generic-body-configuration).
 *
 * @spec openspec/changes/members-add-agenda-items/specs/generic-body-configuration/spec.md
 */

import fs from 'fs'
import * as path from 'path'
import { describe, expect, it, vi } from 'vitest'
import * as bodyConfiguration from '../../src/utils/bodyGovernanceConfiguration.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

const ROOT = path.resolve(__dirname, '../..')

/**
 * The tab over a store that answers with the given configurations.
 *
 * @param {Array<object>} configurations What the store holds.
 * @return {{vm: object, saved: Array<object>, reads: Array<object>}} The instance and its log.
 */
function tab(configurations) {
	const saved = []
	const reads = []
	const store = {
		async fetchCollection(schema, params) {
			reads.push({ schema, params })
			return configurations
		},
		async saveObject(schema, data) {
			saved.push({ schema, data })
			return { id: 'config-new', ...data }
		},
	}
	const component = loadSfcScript(
		path.join(ROOT, 'src/components/tabs/GovernanceBodyConfigurationTab.vue'),
		{
			'@conduction/nextcloud-vue': { CnNoteCard: {} },
			'@nextcloud/vue': { NcButton: {} },
			'../../utils/bodyGovernanceConfiguration.js': bodyConfiguration,
			'../../utils/saveOrThrow.js': {
				saveOrThrow: async (s, type, data) => s.saveObject(type, data),
			},
			'./useRelationStore.js': { ensureRelationType: () => store },
		},
	)
	const vm = instanceOf(component, { objectId: 'body-1' })
	for (const [name, fn] of Object.entries(component.computed)) {
		Object.defineProperty(vm, name, { get: fn.bind(vm) })
	}
	vm.$router = { push: vi.fn() }
	return { vm, saved, reads }
}

describe('generic-body-configuration: the body page shows and opens its configuration', () => {
	it('reads the body\'s configuration and names its settings', async () => {
		const { vm, reads } = tab([
			{
				id: 'config-1',
				governanceBody: { id: 'body-1' },
				agendaSubmission: 'direct',
				writtenRoundOpeners: 'members',
			},
		])
		await vm.load()

		expect(reads[0]).toEqual({
			schema: 'body-governance-configuration',
			params: { governanceBody: 'body-1', _limit: 10 },
		})
		expect(vm.configuration.id).toBe('config-1')
		expect(vm.agendaSubmissionLabel).toBe(
			'A member\'s item goes straight onto the agenda',
		)
		expect(vm.writtenRoundOpenersLabel).toBe('Every member')

		vm.openConfiguration(vm.configuration.id)
		expect(vm.$router.push).toHaveBeenCalledWith({
			name: 'BodyConfigurationDetail',
			params: { id: 'config-1' },
		})
	})

	it('shows the defaults for a body without a configuration and sets one up', async () => {
		const { vm, saved } = tab([
			{ id: 'config-9', governanceBody: 'another-body' },
		])
		await vm.load()

		expect(vm.configuration).toBeNull()
		expect(vm.agendaSubmissionLabel).toBe(
			'The chair accepts a member\'s item before it joins the agenda',
		)
		expect(vm.writtenRoundOpenersLabel).toBe(
			'The chair, vice-chair or secretary',
		)

		await vm.createConfiguration()
		expect(saved).toEqual([
			{
				schema: 'body-governance-configuration',
				data: {
					governanceBody: 'body-1',
					agendaSubmission: 'proposal',
					writtenRoundOpeners: 'presiding',
				},
			},
		])
		expect(vm.$router.push).toHaveBeenCalledWith({
			name: 'BodyConfigurationDetail',
			params: { id: 'config-new' },
		})
	})

	it('puts the tab on the body page in both structures', () => {
		const manifest = JSON.parse(
			fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
		)
		const page = manifest.pages.find((p) => p.id === 'GovernanceBodyDetail')
		expect(page.config.widgets.map((w) => w.id)).toContain('body-configuration')
		expect(page.config.layout.map((l) => l.widgetId)).toContain(
			'body-configuration',
		)

		const simple = JSON.parse(
			fs.readFileSync(path.join(ROOT, 'src/menu-layout.simple.json'), 'utf8'),
		)
		const overlay = simple.pages.find((p) => p.id === 'GovernanceBodyDetail')
		expect(overlay.configPatch.widgets['body-configuration'].type).toBe(
			'GovernanceBodyConfigurationTab',
		)
		const tabs = overlay.configAppend.widgets.find(
			(w) => w.id === 'body-panels',
		).content.tabs
		expect(tabs.map((t) => t.widgetId)).toContain('body-configuration')
	})
})
