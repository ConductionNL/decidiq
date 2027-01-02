/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * A body member added with their Nextcloud account: the person holding the
 * account is reused, a person found by email is linked to it, and a new
 * person is created with it (one-place-for-body-members, REQ-PMB-014).
 */

import { describe, expect, it, vi } from 'vitest'

// The store module pulls in @nextcloud/vue, which Vitest cannot resolve here;
// only the pure person helpers are under test (as in memberRelations.spec.js).
vi.mock('../../src/store/store.js', () => ({
	useObjectStore: () => ({}),
	useSettingsStore: () => ({}),
}))

import {
	linkAccount,
	otherAccountHolder,
	resolveOrCreatePerson,
} from '../../src/components/tabs/useRelationStore.js'

describe('resolveOrCreatePerson with a Nextcloud account', () => {
	it('reuses the person who holds the account, before any email match', async () => {
		const fetchCollection = vi
			.fn()
			.mockResolvedValue([{ id: 'p1', nextcloudUserId: 'roos' }])
		const saveObject = vi.fn()

		const person = await resolveOrCreatePerson(
			{ fetchCollection, saveObject },
			{ name: 'Roos', email: 'roos@example.org', nextcloudUserId: 'roos' },
		)

		expect(fetchCollection).toHaveBeenCalledTimes(1)
		expect(fetchCollection).toHaveBeenCalledWith('person', {
			nextcloudUserId: 'roos',
			_limit: 1,
		})
		expect(saveObject).not.toHaveBeenCalled()
		expect(person).toEqual({ id: 'p1', nextcloudUserId: 'roos' })
	})

	it('links a person found by email who has no account yet', async () => {
		const fetchCollection = vi
			.fn()
			.mockResolvedValueOnce([])
			.mockResolvedValueOnce([
				{ id: 'p2', name: 'Jan', email: 'jan@example.org' },
			])
		const saveObject = vi
			.fn()
			.mockImplementation(async (slug, payload) => payload)

		const person = await resolveOrCreatePerson(
			{ fetchCollection, saveObject },
			{ name: 'Jan', email: 'jan@example.org', nextcloudUserId: 'jan' },
		)

		expect(saveObject).toHaveBeenCalledWith('person', {
			id: 'p2',
			name: 'Jan',
			email: 'jan@example.org',
			nextcloudUserId: 'jan',
		})
		expect(person.nextcloudUserId).toBe('jan')
	})

	it('refuses a person found by email who holds a different account', async () => {
		const fetchCollection = vi
			.fn()
			.mockResolvedValueOnce([])
			.mockResolvedValueOnce([
				{
					id: 'p8',
					name: 'Anna',
					email: 'anna@example.org',
					nextcloudUserId: 'anna.old',
				},
			])
		const saveObject = vi.fn()

		await expect(
			resolveOrCreatePerson(
				{ fetchCollection, saveObject },
				{ name: 'Anna', email: 'anna@example.org', nextcloudUserId: 'anna' },
			),
		).rejects.toThrow('Anna already has the account anna.old.')
		expect(saveObject).not.toHaveBeenCalled()
	})

	it('reuses a person found by email who holds the same account', async () => {
		const anna = {
			id: 'p9',
			name: 'Anna',
			email: 'anna@example.org',
			nextcloudUserId: 'anna',
		}
		const fetchCollection = vi
			.fn()
			.mockResolvedValueOnce([])
			.mockResolvedValueOnce([anna])
		const saveObject = vi.fn()

		const person = await resolveOrCreatePerson(
			{ fetchCollection, saveObject },
			{ name: 'Anna', email: 'anna@example.org', nextcloudUserId: 'anna' },
		)

		expect(person).toBe(anna)
		expect(saveObject).not.toHaveBeenCalled()
	})

	it('still reuses a person found by email with an account when none was picked', async () => {
		const anna = {
			id: 'p10',
			email: 'anna@example.org',
			nextcloudUserId: 'anna.old',
		}
		const fetchCollection = vi.fn().mockResolvedValue([anna])

		const person = await resolveOrCreatePerson(
			{ fetchCollection, saveObject: vi.fn() },
			{ name: 'Anna', email: 'anna@example.org' },
		)

		expect(person).toBe(anna)
	})

	it('creates a new person with the account when nobody matches', async () => {
		const fetchCollection = vi.fn().mockResolvedValue([])
		const saveObject = vi.fn().mockResolvedValue({ id: 'p3' })

		await resolveOrCreatePerson(
			{ fetchCollection, saveObject },
			{ name: 'Ada', email: 'ada@example.org', nextcloudUserId: 'ada' },
		)

		expect(saveObject).toHaveBeenCalledWith('person', {
			name: 'Ada',
			email: 'ada@example.org',
			nextcloudUserId: 'ada',
		})
	})
})

describe('linkAccount', () => {
	it('never moves a person who already has an account', async () => {
		const saveObject = vi.fn()
		const person = { id: 'p4', nextcloudUserId: 'old' }

		expect(await linkAccount({ saveObject }, { person, account: 'new' })).toBe(
			person,
		)
		expect(
			await linkAccount({ saveObject }, { person: null, account: 'new' }),
		).toBeNull()
		expect(
			await linkAccount({ saveObject }, { person: { id: 'p5' }, account: '' }),
		).toEqual({
			id: 'p5',
		})
		expect(saveObject).not.toHaveBeenCalled()
	})
})

describe('otherAccountHolder', () => {
	it('names another person who already holds the account', async () => {
		const other = { id: 'p7', name: 'Roos', nextcloudUserId: 'roos' }
		const fetchCollection = vi.fn().mockResolvedValue([other])

		expect(
			await otherAccountHolder(
				{ fetchCollection },
				{ person: { id: 'p6' }, account: 'roos' },
			),
		).toBe(other)
		expect(fetchCollection).toHaveBeenCalledWith('person', {
			nextcloudUserId: 'roos',
			_limit: 1,
		})
	})

	it('is null when nobody or the person itself holds the account', async () => {
		const self = { id: 'p6', nextcloudUserId: 'roos' }

		expect(
			await otherAccountHolder(
				{ fetchCollection: vi.fn().mockResolvedValue([]) },
				{ person: { id: 'p6' }, account: 'roos' },
			),
		).toBeNull()
		expect(
			await otherAccountHolder(
				{ fetchCollection: vi.fn().mockResolvedValue([self]) },
				{ person: { id: 'p6' }, account: 'roos' },
			),
		).toBeNull()
		expect(
			await otherAccountHolder(
				{ fetchCollection: vi.fn() },
				{ person: { id: 'p6' }, account: '' },
			),
		).toBeNull()
	})
})
