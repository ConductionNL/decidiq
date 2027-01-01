/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The members tab counts the members whose person has no Nextcloud account,
 * so it can say they do not count in written rounds until the account is
 * linked (one-place-for-body-members, REQ-PMB-014).
 */

import * as path from 'path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('../../src/store/store.js', () => ({
	useObjectStore: () => ({}),
	useSettingsStore: () => ({}),
}))
import { loadSfcScript } from './helpers/sfcScript.js'

globalThis.t = (_app, text) => text

const FILE = path.resolve(
	__dirname,
	'../../src/components/tabs/GovernanceBodyMembersTab.vue',
)

const ICONS = [
	'AccountEdit',
	'AccountGroup',
	'AccountKeyOutline',
	'AccountMultiplePlus',
	'AccountSwitch',
	'CalendarRange',
	'CardAccountDetailsOutline',
	'FileDelimited',
	'LinkOff',
	'Plus',
]

/**
 * The members tab component, with its imports stubbed.
 *
 * @return {object} The component options.
 */
function component() {
	const modules = {
		'@conduction/nextcloud-vue': {
			CnDataTable: {},
			CnDeleteDialog: {},
			CnNoteCard: {},
			CnRowActions: {},
		},
		'@nextcloud/vue': {
			NcActionButton: {},
			NcActions: {},
			NcButton: {},
			NcCheckboxRadioSwitch: {},
		},
		'../../dialogs/MemberTurnoverDialog.vue': { default: {} },
		'../../modals/ContactDetailsDialog.vue': { default: {} },
		'../../modals/MemberAccountDialog.vue': { default: {} },
		'../../modals/MemberAddDialog.vue': { default: {} },
		'../../modals/MemberCsvImportDialog.vue': { default: {} },
		'../../modals/MemberGroupImportDialog.vue': { default: {} },
		'../../modals/MemberRoleDialog.vue': { default: {} },
		'../../modals/MemberTermDialog.vue': { default: {} },
		'../../utils/bodyMembership.js': {},
		'../../utils/memberProfile.js': { profilePath: (id) => `/p/${id}` },
		'../../utils/saveOrThrow.js': {},
		'./useRelationStore.js': {},
	}
	for (const icon of ICONS) {
		modules[`vue-material-design-icons/${icon}.vue`] = { default: {} }
	}
	return loadSfcScript(FILE, modules)
}

describe('members without an account', () => {
	it('counts members whose person has no Nextcloud account', () => {
		const rows = [
			{ id: 'm-1', person: 'p-1', nextcloudUserId: 'remco' },
			{ id: 'm-2', person: 'p-2', nextcloudUserId: '' },
			{ id: 'm-3', person: 'p-3' },
		]

		expect(component().computed.membersWithoutAccount.call({ rows })).toBe(2)
	})

	it('does not count a row without a person, which cannot be linked', () => {
		const rows = [
			{ id: 'm-1', person: 'p-1', nextcloudUserId: 'remco' },
			{ id: 'm-2', person: '', nextcloudUserId: '' },
		]

		expect(component().computed.membersWithoutAccount.call({ rows })).toBe(0)
	})
})
