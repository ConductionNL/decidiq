/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "Remove from body" on the governance body members tab ends the person's
 * Membership: it saves the same Membership again with `endDate` set to now
 * (Popolo departure semantics), keeping its start date, role, faction and
 * party, and neither deletes it nor touches a Participant row
 * (admin-settings, "Members tab lists active memberships, not Participant rows").
 *
 * @spec openspec/specs/admin-settings/spec.md#scenario-members-tab-lists-active-memberships-not-participant-rows
 */

import * as path from 'path'
import { describe, expect, it, vi } from 'vitest'
import { buildMembershipPayload } from '../../src/components/tabs/useRelationStore.js'
import * as bodyMembership from '../../src/utils/bodyMembership.js'
import * as saveOrThrowModule from '../../src/utils/saveOrThrow.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

// The store pulls in @nextcloud/vue, which plain vitest cannot resolve; only
// the pure membership helpers are used.
vi.mock('../../src/store/store.js', () => ({
	useObjectStore: () => ({}),
	useSettingsStore: () => ({}),
}))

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
 * Remove a member through the tab's confirmRemove(), over a recording store.
 *
 * @param {object} target The membership row being removed.
 * @param {boolean} [fails] Whether the save is refused.
 * @return {Promise<{saves: object[], results: object[], refreshed: number}>} What was saved and answered.
 */
async function remove(target, fails = false) {
	const saves = []
	const store = () => ({
		async saveObject(type, data) {
			saves.push({ type, data })
			return fails ? null : { id: data.id }
		},
		getError: () => ({ message: 'refused' }),
	})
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
		'../../utils/bodyMembership.js': bodyMembership,
		'../../utils/memberProfile.js': { profilePath: (id) => `/p/${id}` },
		'../../utils/saveOrThrow.js': saveOrThrowModule,
		'./useRelationStore.js': {
			buildMembershipPayload,
			ensureRelationType: store,
		},
	}
	for (const icon of ICONS) {
		modules[`vue-material-design-icons/${icon}.vue`] = { default: {} }
	}
	const vm = instanceOf(loadSfcScript(FILE, modules), { objectId: 'body-1' })
	const results = []
	let refreshed = 0
	vm.$refs = { removeDialog: { setResult: (result) => results.push(result) } }
	vm.refresh = () => {
		refreshed++
	}
	vm.removeTarget = target
	await vm.confirmRemove()
	return { saves, results, refreshed }
}

const MEMBERSHIP = {
	id: 'm-1',
	person: 'p-anna',
	governanceBody: 'body-1',
	role: 'chair',
	party: 'Groen',
	votingWeight: 2,
	startDate: '2024-01-01',
	faction: 'f-1',
}

describe('Remove from body on the members tab', () => {
	it('saves the same membership again with an end date, and keeps what it said', async () => {
		const before = Date.now()
		const { saves, results, refreshed } = await remove(MEMBERSHIP)

		expect(saves).toHaveLength(1)
		expect(saves[0].type).toBe('membership')
		const { endDate, ...kept } = saves[0].data
		expect(kept).toEqual({
			id: 'm-1',
			person: 'p-anna',
			governanceBody: 'body-1',
			role: 'chair',
			party: 'Groen',
			votingWeight: 2,
			startDate: '2024-01-01',
			faction: 'f-1',
		})
		expect(Date.parse(endDate)).toBeGreaterThanOrEqual(before)
		expect(Date.parse(endDate)).toBeLessThanOrEqual(Date.now())
		expect(results).toEqual([{ success: true }])
		expect(refreshed).toBe(1)
	})

	it('says why when the save is refused, and does not refresh', async () => {
		const { results, refreshed } = await remove(MEMBERSHIP, true)

		expect(results).toEqual([{ error: 'refused' }])
		expect(refreshed).toBe(0)
	})
})
