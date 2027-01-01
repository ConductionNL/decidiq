/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Link account" dialog of a body member (one-place-for-body-members,
 * REQ-PMB-014): an account another person holds is refused with that
 * person's name, and an account nobody holds is stored and reported as saved.
 * The dialog's methods run over a recording person store, with the real
 * person helpers.
 *
 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
 */

import * as path from 'path'
import { describe, expect, it, vi } from 'vitest'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

// The store module pulls in @nextcloud/vue, which Vitest cannot resolve here;
// only the pure person helpers are used.
vi.mock('../../src/store/store.js', () => ({
	useObjectStore: () => ({}),
	useSettingsStore: () => ({}),
}))

const FILE = path.resolve(__dirname, '../../src/modals/MemberAccountDialog.vue')

/**
 * The dialog for a member whose person has no account, over a person store
 * where `holders` hold accounts.
 *
 * @param {object[]} holders The persons that hold an account.
 * @return {Promise<{vm: object, saved: object[]}>} The dialog instance and the person saves.
 */
async function dialogOver(holders) {
	const relationStore = await import(
		'../../src/components/tabs/useRelationStore.js'
	)
	const saved = []
	const personStore = {
		fetchObject: async (_type, id) => ({ id, name: 'Anna' }),
		fetchCollection: async (_type, filter) =>
			holders.filter((p) => p.nextcloudUserId === filter.nextcloudUserId),
		saveObject: async (_type, payload) => {
			saved.push(payload)
			return payload
		},
	}
	const component = loadSfcScript(FILE, {
		'@conduction/nextcloud-vue': { CnDialog: {} },
		'@nextcloud/vue': { NcButton: {}, NcSelect: {} },
		'../components/tabs/useRelationStore.js': {
			...relationStore,
			ensureRelationType: () => personStore,
		},
		'../components/userSettings/userPreferences.js': {
			searchDelegateUsers: async () => [],
		},
	})
	const vm = instanceOf(component, { member: { person: 'p-1' } })
	vm.$emit = vi.fn()
	vm.t = (_app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_all, key) => vars[key])
	return { vm, saved }
}

describe('the Link account dialog', () => {
	it('refuses an account another person holds and names that person', async () => {
		const { vm, saved } = await dialogOver([
			{ id: 'p-2', name: 'Roos', nextcloudUserId: 'roos' },
		])
		vm.selectedAccount = { id: 'roos' }

		await vm.save()

		expect(vm.error).toBe('This account already belongs to Roos.')
		expect(saved).toEqual([])
		expect(vm.$emit).not.toHaveBeenCalled()
		expect(vm.saving).toBe(false)
	})

	it('stores an account nobody holds and reports the link as saved', async () => {
		const { vm, saved } = await dialogOver([
			{ id: 'p-2', name: 'Roos', nextcloudUserId: 'roos' },
		])
		vm.selectedAccount = { id: 'anna' }

		await vm.save()

		expect(vm.error).toBe('')
		expect(saved).toEqual([{ id: 'p-1', name: 'Anna', nextcloudUserId: 'anna' }])
		expect(vm.$emit).toHaveBeenCalledWith('saved')
		expect(vm.$emit).toHaveBeenCalledWith('close')
	})
})
