/**
 * The admin page splits into the tabs of board DcBeheerSysteem (hydra
 * admin-settings-tabs): General, Meetings and voting, People and rights,
 * Publication, Documents and Accessibility. The version card comes first,
 * every section the page had sits in the panel of its tab, each child sits
 * in a settings section, and the ORI connection links to its tab.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */

import { readFileSync } from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { ADMIN_TAB_IDS, adminTabs } from '../../src/views/settings/adminTabs.js'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => readFileSync(path.join(ROOT, file), 'utf8')
const ADMIN_ROOT = read('src/views/settings/AdminRoot.vue')
const TEMPLATE = ADMIN_ROOT.slice(0, ADMIN_ROOT.indexOf('</CnAdminSettingsShell>'))
const SETTINGS = read('src/views/settings/Settings.vue')

const t = (app, text) => `${app}:${text}`

/**
 * The template inside the `tab-<id>` slot, or the default slot for General.
 *
 * @param {string} id - a tab id
 * @return {string} the panel's template
 */
function panel(id) {
	if (id === 'general') {
		return TEMPLATE.slice(
			TEMPLATE.indexOf('@reimported'),
			TEMPLATE.indexOf('<template #tab-'),
		)
	}
	const open = `<template #tab-${id}>`
	const start = TEMPLATE.indexOf(open)
	expect(start, `slot tab-${id}`).toBeGreaterThan(-1)
	return TEMPLATE.slice(
		start + open.length,
		TEMPLATE.indexOf('\n\t\t</template>', start),
	)
}

/**
 * The components a panel renders, in order (a `Settings` part as `Settings:<part>`).
 *
 * @param {string} source - a panel's template
 * @return {string[]} the component names
 */
function components(source) {
	return [...source.matchAll(/<([A-Z][A-Za-z]+)(?![A-Za-z])([^>]*)>/g)]
		.map(([, name, attrs]) =>
			name === 'Settings'
				? `Settings:${attrs.match(/part="([a-z]+)"/)[1]}`
				: name,
		)
		.filter((name) => name !== 'CnSettingsSection')
}

describe('the decidiq admin tabs', () => {
	it('draws General, Meetings and voting, People and rights, Publication, Documents and Accessibility', () => {
		expect(adminTabs(t)).toEqual([
			{ id: 'general', label: 'decidiq:General' },
			{ id: 'meetings', label: 'decidiq:Meetings and voting' },
			{ id: 'people', label: 'decidiq:People and rights' },
			{ id: 'publication', label: 'decidiq:Publication' },
			{ id: 'documents', label: 'decidiq:Documents' },
			{ id: 'accessibility', label: 'decidiq:Accessibility' },
		])
		expect(adminTabs(t).map((tab) => tab.id)).toEqual([...ADMIN_TAB_IDS])
	})

	it('draws the strip underlined in the board look, version card first, only the open tab mounted, the tab in the fragment', () => {
		const shell = TEMPLATE.slice(
			TEMPLATE.indexOf('<CnAdminSettingsShell'),
			TEMPLATE.indexOf('@reimported'),
		)
		expect(shell).toContain('look="board"')
		expect(shell).toContain(':tabs="adminTabs"')
		expect(shell).toContain('tabsVariant="underline"')
		expect(shell).toMatch(/\blazyTabs\b/)
		expect(shell).toMatch(/\btabInFragment\b/)
		expect(shell).not.toContain('versionCardPosition')
	})

	it('puts every part of the page in the panel of its tab', () => {
		expect(components(panel('general'))).toEqual([
			'Settings:general',
			'MenuStructureTab',
			'DecisionTypeSettings',
		])
		expect(components(panel('meetings'))).toEqual([
			'Settings:meetings',
			'VotingGroupsSettings',
			'MotionForwardingSettings',
			'OfficePaperSettings',
		])
		expect(components(panel('people'))).toEqual([
			'MemberProvisioningSettings',
			'RoleRightsSettings',
		])
		expect(components(panel('publication'))).toEqual([
			'PublicationSettings',
			'Settings:publication',
			'FullExportSettings',
		])
		expect(components(panel('documents'))).toEqual([
			'ConfidentialPapersSettings',
			'DocumentScanSettings',
			'CaseSystemSettings',
		])
		expect(components(panel('accessibility'))).toEqual(['AccessibilitySettings'])
	})

	it('has no slot for a tab the strip does not draw', () => {
		const slots = [...TEMPLATE.matchAll(/<template #tab-([a-z-]+)>/g)].map(
			(match) => match[1],
		)
		expect(slots).toEqual(ADMIN_TAB_IDS.slice(1))
	})

	it('wraps each child of a tab in a named settings section', () => {
		const wrapped = [
			...TEMPLATE.matchAll(
				/<CnSettingsSection\s+:name="t\('decidiq', '([^']+)'\)">\s*<([A-Za-z]+)/g,
			),
		].map((m) => m[2])
		expect(wrapped).toHaveLength(12)
		expect(wrapped).not.toContain('Settings')
		expect(wrapped).not.toContain('MenuStructureTab')
	})
})

describe('the sections of Settings.vue per tab', () => {
	/**
	 * The `part` a section of Settings.vue is drawn on.
	 *
	 * @param {string} name - the section's name
	 * @return {string} the part
	 */
	function partOf(name) {
		const at = SETTINGS.indexOf(`:name="t('decidiq', '${name}')"`)
		expect(at, name).toBeGreaterThan(-1)
		const before = SETTINGS.slice(0, at)
		return before
			.slice(before.lastIndexOf('<CnSettingsSection'))
			.match(/v-if="part === '([a-z]+)'"/)[1]
	}

	it('draws the organisation and its defaults on General, email voting on Meetings, the ORI endpoint and participation on Publication', () => {
		expect(partOf('Organisation')).toBe('general')
		expect(partOf('Organization')).toBe('general')
		expect(partOf('Email voting')).toBe('meetings')
		expect(partOf('ORI endpoint')).toBe('publication')
		expect(partOf('Citizen participation defaults')).toBe('publication')
		expect(SETTINGS).toContain('<ProcessTemplates v-if="part === \'general\'"')
	})

	it('links the ORI connection to the Publication tab', () => {
		const connections = JSON.parse(read('lib/Settings/connections.json'))
		const ori = connections.connections.find(
			(connection) => connection.key === 'ori',
		)
		expect(ori.settingsUrl).toBe('/settings/admin/decidiq#publication')
	})
})
